<?php

namespace App\Services;

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use App\Notifications\SeatReceived;
use App\Notifications\WaitlistEmptied;
use App\Support\IndonesianList;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The business rules for event registration, shared by the web and API controllers.
 */
class RegistrationService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Register the user for the event, then tell the participant, the organizer and its team.
     *
     * @param  bool  $confirmConflict  the user chose to register despite overlapping events
     *
     * @throws RegistrationRefused
     */
    public function register(User $user, Event $event, bool $confirmConflict = false): Registration
    {
        return $this->admit($user, $event, $confirmConflict, joinWaitlist: false);
    }

    /**
     * Put the user at the end of the waitlist of a full event. If a seat became
     * free meanwhile, the user is registered right away.
     *
     * @param  bool  $confirmConflict  the user chose to join despite overlapping events
     *
     * @throws RegistrationRefused
     */
    public function joinWaitlist(User $user, Event $event, bool $confirmConflict = false): Registration
    {
        return $this->admit($user, $event, $confirmConflict, joinWaitlist: true);
    }

    /**
     * Cancel the user's registration for the event and give the seat to the waitlist.
     *
     * The row is deleted, because the unique index would otherwise block
     * registering again. The user is not notified.
     *
     * @throws RegistrationRefused
     */
    public function cancel(User $user, Event $event): void
    {
        DB::transaction(function () use ($user, $event): void {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $registration = $event->registrations()->whereBelongsTo($user)->where('status', 'registered')->first();

            if ($registration === null) {
                throw new RegistrationRefused('not_registered', 'Anda belum terdaftar di kegiatan ini.');
            }

            if ($event->cancelled_at !== null) {
                throw $this->eventCancelled();
            }

            if (! $event->registrationCancellable()) {
                throw new RegistrationRefused('too_late', 'Batas pembatalan sudah lewat.');
            }

            $this->giveUpSeat($event, $registration);
        });
    }

    /**
     * Take the user out of the waitlist. This is possible at any time.
     *
     * @throws RegistrationRefused
     */
    public function leaveWaitlist(User $user, Event $event): void
    {
        DB::transaction(function () use ($user, $event): void {
            Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // Nobody gets a seat from the waitlist while this runs, so a registration is never deleted here.
            $left = $event->registrations()->whereBelongsTo($user)->where('status', 'waitlisted')->delete();

            if ($left === 0) {
                throw new RegistrationRefused('not_waitlisted', 'Anda tidak berada di antrean kegiatan ini.');
            }
        });
    }

    /**
     * Cancel every registration the user could still cancel and leave every waitlist.
     *
     * Call this with the user locked, so no registration is added meanwhile.
     *
     * @return array{cancelled_event_ids: list<int>, left_waitlist_event_ids: list<int>}
     */
    public function withdraw(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $withdrawn = ['cancelled_event_ids' => [], 'left_waitlist_event_ids' => []];

            // Always in the same order, so two deactivations cannot wait for each other.
            foreach ($user->registrations()->withdrawable()->orderBy('event_id')->pluck('event_id') as $eventId) {
                $event = Event::whereKey($eventId)->lockForUpdate()->firstOrFail();
                // The user may have got a seat or cancelled before this lock.
                $registration = $event->registrations()->whereBelongsTo($user)->lockForUpdate()->first();

                if ($registration?->status === 'waitlisted') {
                    $registration->delete();
                    $withdrawn['left_waitlist_event_ids'][] = $eventId;
                } elseif ($registration !== null && $event->registrationCancellable()) {
                    $this->giveUpSeat($event, $registration);
                    $withdrawn['cancelled_event_ids'][] = $eventId;
                }
            }

            return $withdrawn;
        });
    }

    /**
     * Let participants join the waitlist. People who are still in it keep their place.
     */
    public function openWaitlist(User $actor, Event $event): void
    {
        DB::transaction(function () use ($actor, $event): void {
            $event = $this->lockForManaging($actor, $event);
            $this->setWaitlistStatus($actor, $event, 'open');
        });
    }

    /**
     * Stop participants from joining the waitlist.
     *
     * @param  string|null  $people  what happens to the people in it: keep or remove. Required when there are any.
     * @return string the new status: closed when people stay in the waitlist, off when nobody is in it
     *
     * @throws ValidationException
     */
    public function stopWaitlist(User $actor, Event $event, ?string $people): string
    {
        return DB::transaction(function () use ($actor, $event, $people): string {
            $event = $this->lockForManaging($actor, $event);
            $occupied = $event->registrations()->where('status', 'waitlisted')->exists();

            if ($occupied && $people === null) {
                throw ValidationException::withMessages(['people' => 'Antrean sudah berisi peserta. Pilih tutup atau kosongkan antrean.']);
            }

            $status = $occupied && $people === 'keep' ? 'closed' : 'off';
            $this->setWaitlistStatus($actor, $event, $status);

            if ($occupied && $people === 'remove') {
                $this->emptyWaitlist($event, deadlinePassed: false);
            }

            return $status;
        });
    }

    /**
     * Empty the waitlists of events whose registration has closed and tell the people in them.
     *
     * A cancelled event is left out, because its cancellation already told them.
     *
     * @return int the number of events
     */
    public function emptyExpiredWaitlists(): int
    {
        $emptied = 0;

        $events = Event::query()
            ->whereNull('cancelled_at')
            ->where('registration_closes_at', '<=', now())
            ->whereHas('registrations', fn (Builder $query) => $query->where('status', 'waitlisted'))
            ->get();

        foreach ($events as $event) {
            DB::transaction(function () use ($event, &$emptied): void {
                $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

                // The deadline may have been moved, or the event cancelled, before this lock.
                if ($event->registrationOpen() || $event->cancelled_at !== null) {
                    return;
                }

                $this->emptyWaitlist($event, deadlinePassed: true);
                $emptied++;
            });
        }

        return $emptied;
    }

    /**
     * Give free seats to the first people in the waitlist and tell them, the organizer and its team.
     *
     * Call this with the event locked, after a seat became free or the quota was raised.
     */
    public function fillSeats(Event $event): void
    {
        if (! $event->registrationOpen()) {
            return;
        }

        // Locking reads also see the seats taken while a longer transaction waited for this event.
        $free = $event->quota - $event->registrations()->where('status', 'registered')->lockForUpdate()->count();

        if ($free <= 0) {
            return;
        }

        foreach ($event->registrations()->waitlisted()->with('user')->limit($free)->lockForUpdate()->get() as $registration) {
            // Lists show and sort by the time someone was registered, not by the time they joined the waitlist.
            $registration->forceFill(['status' => 'registered', 'created_at' => now()])->save();

            $user = $registration->user;
            $conflicts = $this->conflictsFor($user, $event)->pluck('title')->all();

            $this->afterCommit(function () use ($user, $event, $conflicts): void {
                $user->notify(new SeatReceived($event, $conflicts));
                Notification::send($event->organizerAccounts(), new RegistrationReceived($event, $user));
            });
        }
    }

    /**
     * Delete a registration of a locked event and give the seat to the waitlist.
     */
    private function giveUpSeat(Event $event, Registration $registration): void
    {
        // Older events were moved to a later date after attendance was recorded, and
        // that attendance must not count for someone who is no longer registered.
        $registration->findAttendance()?->delete();
        $registration->delete();

        $this->fillSeats($event);
    }

    /**
     * Check every rule, then register the user or put the user in the waitlist.
     *
     * @throws RegistrationRefused
     */
    private function admit(User $user, Event $event, bool $confirmConflict, bool $joinWaitlist): Registration
    {
        $this->ensureOpenFor($user, $event);

        if ($user->role !== 'participant') {
            throw new RegistrationRefused('not_participant', 'Akun penyelenggara dan admin tidak bisa mendaftar kegiatan.');
        }

        if ($user->email_verified_at === null) {
            throw new RegistrationRefused('unverified', 'Verifikasi email Anda dulu untuk mendaftar kegiatan.');
        }

        if (! $user->isEligibleFor($event)) {
            throw new RegistrationRefused('not_eligible', $event->audience_refusal);
        }

        $registration = DB::transaction(function () use ($user, $event, $confirmConflict, $joinWaitlist): Registration {
            // The user lock stops two overlapping events from being registered at
            // the same time without a warning, because an event lock only covers one event. The
            // event lock stops two requests from taking the same last seat.
            // Always lock the user first, so requests cannot deadlock.
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedEvent = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // The event, the account or the user's registration may have changed while
            // this request waited for the locks, so the first checks may be outdated.
            $this->ensureOpenFor($user, $lockedEvent);

            if (! $lockedUser->isEligibleFor($lockedEvent)) {
                throw new RegistrationRefused('not_eligible', $lockedEvent->audience_refusal);
            }

            $full = $lockedEvent->registrations()->where('status', 'registered')->count() >= $lockedEvent->quota;

            if ($full && $lockedEvent->waitlist_status !== 'open') {
                throw new RegistrationRefused('full', 'Kuota kegiatan sudah penuh.');
            }

            if ($full && ! $joinWaitlist) {
                throw new RegistrationRefused('waitlist_available', 'Kuota kegiatan sudah penuh. Anda bisa ikut antrean.');
            }

            $conflicts = $confirmConflict ? new Collection : $this->conflictsFor($user, $lockedEvent);

            if ($conflicts->isNotEmpty()) {
                throw new RegistrationRefused('conflict', 'Jadwal kegiatan ini bentrok dengan '.IndonesianList::join($conflicts->pluck('title')).'.');
            }

            $registration = new Registration(['event_id' => $lockedEvent->id, 'user_id' => $user->id]);
            $registration->status = $full ? 'waitlisted' : 'registered';

            try {
                $registration->save();
            } catch (UniqueConstraintViolationException) {
                // The unique index still stops a duplicate row written by code
                // that does not take the locks above.
                throw $this->alreadyRegistered();
            }

            return $registration->setRelation('event', $lockedEvent);
        });

        // Sent after the commit, so a rolled back registration notifies nobody.
        if ($registration->status === 'registered') {
            $user->notify(new RegistrationConfirmed($registration->event));
            Notification::send($registration->event->organizerAccounts(), new RegistrationReceived($registration->event, $user));
        }

        return $registration;
    }

    /**
     * Get the other events of the user that overlap the event, earliest first.
     *
     * Waitlisted events count too, because a seat there may still open up.
     * Back-to-back events do not overlap.
     *
     * @return Collection<int, Event>
     */
    public function conflictsFor(User $user, Event $event): Collection
    {
        return Event::query()
            ->whereKeyNot($event->id)
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', $event->ends_at)
            ->where('ends_at', '>', $event->starts_at)
            ->whereHas('registrations', fn (Builder $query) => $query
                ->whereBelongsTo($user)
                ->whereIn('status', ['registered', 'waitlisted']))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Get the registration state the event detail page shows to the visitor.
     *
     * The first match wins, in the same order as the checks in register():
     * not_approved, cancelled, registered (before the start), waitlisted (until
     * registration closes), attended (while ongoing),
     * reviewed, review_open, review_closed,
     * attendance_open (while ongoing), not_attended (after the end), closed,
     * guest, not_participant, unverified, not_eligible, full, waitlist, conflict, open.
     * The state waitlist can have conflicts too.
     *
     * @return array{state: string, registration: ?Registration, conflicts: Collection<int, Event>, seatsLeft: int, lateSubmission: ?LateAttendanceSubmission, review: ?Review, walkIn: bool, waitlistNumber: ?int}
     */
    public function actionFor(?User $user, Event $event): array
    {
        $registration = $user === null ? null : $event->registrations()->whereBelongsTo($user)->first();
        $seatsLeft = max(0, $event->quota - $event->registrations()->where('status', 'registered')->count());
        $attendance = $user === null ? null : $event->attendances()->whereBelongsTo($user)->first();
        $conflicts = new Collection;

        $state = match (true) {
            $event->approved_at === null => 'not_approved',
            $event->cancelled_at !== null => 'cancelled',
            $attendance !== null && $event->status !== 'finished' => 'attended',
            $registration?->status === 'registered' && ! $event->hasStarted() => 'registered',
            $registration?->status === 'waitlisted' && $event->registrationOpen() => 'waitlisted',
            $attendance?->review !== null => 'reviewed',
            $attendance !== null && ! $event->reviewPeriodEnded() => 'review_open',
            $attendance !== null => 'review_closed',
            $registration?->status === 'registered' && $event->status === 'ongoing' => 'attendance_open',
            $registration?->status === 'registered' => 'not_attended',
            ! $event->registrationOpen() => 'closed',
            $user === null => 'guest',
            $user->role !== 'participant' => 'not_participant',
            $user->email_verified_at === null => 'unverified',
            ! $user->isEligibleFor($event) => 'not_eligible',
            $seatsLeft === 0 && $event->waitlist_status !== 'open' => 'full',
            ($conflicts = $this->conflictsFor($user, $event))->isNotEmpty() && $seatsLeft > 0 => 'conflict',
            $seatsLeft === 0 => 'waitlist',
            default => 'open',
        };

        return [
            'state' => $state,
            'registration' => $registration,
            'conflicts' => $conflicts,
            'seatsLeft' => $seatsLeft,
            'lateSubmission' => $state === 'not_attended' ? $registration->lateAttendanceSubmission : null,
            'review' => $state === 'reviewed' ? $attendance->review : null,
            'walkIn' => $attendance !== null && $registration?->status !== 'registered',
            'waitlistNumber' => match ($state) {
                'waitlisted' => $registration->waitlistNumber(),
                'waitlist' => $event->registrations()->where('status', 'waitlisted')->count() + 1,
                default => null,
            },
        ];
    }

    /**
     * Refuse when the event is cancelled, already has the user or is closed.
     *
     * @throws RegistrationRefused
     */
    private function ensureOpenFor(User $user, Event $event): void
    {
        if ($event->cancelled_at !== null) {
            throw $this->eventCancelled();
        }

        $status = $event->registrations()->whereBelongsTo($user)->value('status');

        if ($status !== null) {
            throw $status === 'waitlisted'
                ? new RegistrationRefused('already_waitlisted', 'Anda sudah berada di antrean kegiatan ini.')
                : $this->alreadyRegistered();
        }

        // Someone a manager recorded without a registration is already present and needs no seat.
        if ($event->attendances()->whereBelongsTo($user)->exists()) {
            throw new RegistrationRefused('already_attended', 'Kehadiran Anda di kegiatan ini sudah tercatat.');
        }

        if (! $event->registrationOpen()) {
            throw new RegistrationRefused('closed', 'Pendaftaran sudah ditutup.');
        }
    }

    private function eventCancelled(): RegistrationRefused
    {
        return new RegistrationRefused('cancelled', 'Kegiatan ini dibatalkan oleh penyelenggara.');
    }

    /**
     * Get a fresh event that nobody else can change, if the actor may set its waitlist.
     */
    private function lockForManaging(User $actor, Event $event): Event
    {
        $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
        Gate::forUser($actor)->authorize('manageWaitlist', $event);

        return $event;
    }

    private function setWaitlistStatus(User $actor, Event $event, string $status): void
    {
        $event->update(['waitlist_status' => $status]);
        $this->audit->recordChanges($actor, 'event.updated', $event);
    }

    /**
     * Take everyone out of the waitlist of a locked event and tell them.
     */
    private function emptyWaitlist(Event $event, bool $deadlinePassed): void
    {
        $waitlisted = $event->registrations()->where('status', 'waitlisted');
        $userIds = $waitlisted->pluck('user_id');
        $waitlisted->delete();

        $this->afterCommit(fn () => User::query()
            ->whereKey($userIds)
            ->chunkById(200, fn ($users) => Notification::send($users, new WaitlistEmptied($event, $deadlinePassed))));
    }

    /**
     * Run a side effect after the outer commit. When it fails, the saved change stays and the error is reported.
     */
    private function afterCommit(Closure $callback): void
    {
        DB::afterCommit(fn () => rescue($callback));
    }

    private function alreadyRegistered(): RegistrationRefused
    {
        return new RegistrationRefused('already_registered', 'Anda sudah terdaftar di kegiatan ini.');
    }
}
