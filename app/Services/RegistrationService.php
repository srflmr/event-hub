<?php

namespace App\Services;

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use App\Support\IndonesianList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The business rules for event registration, shared by the web and API controllers.
 */
class RegistrationService
{
    /**
     * Register the user for the event, then tell the participant, the organizer and its team.
     *
     * @param  bool  $confirmConflict  the user chose to register despite overlapping events
     *
     * @throws RegistrationRefused
     */
    public function register(User $user, Event $event, bool $confirmConflict = false): Registration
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

        $registration = DB::transaction(function () use ($user, $event, $confirmConflict): Registration {
            // The user lock stops two overlapping events from being registered at
            // the same time without a warning, because an event lock only covers one event. The
            // event lock stops two requests from taking the same last seat.
            // Always lock the user first, so requests cannot deadlock.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedEvent = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

            // The event or the user's registration may have changed while this
            // request waited for the locks, so the first checks may be outdated.
            $this->ensureOpenFor($user, $lockedEvent);

            if ($lockedEvent->registrations()->where('status', 'registered')->count() >= $lockedEvent->quota) {
                throw new RegistrationRefused('full', 'Kuota kegiatan sudah penuh.');
            }

            $conflicts = $confirmConflict ? new Collection : $this->conflictsFor($user, $lockedEvent);

            if ($conflicts->isNotEmpty()) {
                throw new RegistrationRefused('conflict', 'Jadwal kegiatan ini bentrok dengan '.IndonesianList::join($conflicts->pluck('title')).'.');
            }

            $registration = new Registration(['event_id' => $lockedEvent->id, 'user_id' => $user->id]);
            $registration->status = 'registered';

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
        $user->notify(new RegistrationConfirmed($registration->event));
        Notification::send($registration->event->organizerAccounts(), new RegistrationReceived($registration->event, $user));

        return $registration;
    }

    /**
     * Cancel the user's registration for the event.
     *
     * The row is deleted, because the unique index would otherwise block
     * registering again. Nobody is notified.
     *
     * @throws RegistrationRefused
     */
    public function cancel(User $user, Event $event): void
    {
        $registration = $event->registrations()->whereBelongsTo($user)->first();

        if ($registration === null) {
            throw new RegistrationRefused('not_registered', 'Anda belum terdaftar di kegiatan ini.');
        }

        if ($event->cancelled_at !== null) {
            throw $this->eventCancelled();
        }

        if ($event->hasStarted()) {
            throw new RegistrationRefused('started', 'Kegiatan sudah dimulai, jadi pendaftaran tidak bisa dibatalkan.');
        }

        // An ongoing event can be moved to a later date after attendance was recorded,
        // and that attendance must not count for someone who is no longer registered.
        DB::transaction(function () use ($registration): void {
            $registration->findAttendance()?->delete();
            $registration->delete();
        });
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
     * not_approved, cancelled, registered (before the start), attended (while ongoing),
     * reviewed, review_pending, review_open, review_closed,
     * attendance_open (while ongoing), not_attended (after the end), closed,
     * guest, not_participant, unverified, not_eligible, full, conflict, open.
     *
     * @return array{state: string, registration: ?Registration, conflicts: Collection<int, Event>, seatsLeft: int}
     */
    public function actionFor(?User $user, Event $event): array
    {
        $registration = $user === null ? null : $event->registrations()->whereBelongsTo($user)->first();
        $seatsLeft = max(0, $event->quota - $event->registrations()->where('status', 'registered')->count());
        $attendance = $registration?->status === 'registered' ? $registration->findAttendance() : null;
        $conflicts = new Collection;

        $state = match (true) {
            $event->approved_at === null => 'not_approved',
            $event->cancelled_at !== null => 'cancelled',
            $registration?->status === 'registered' && ! $event->hasStarted() => 'registered',
            $attendance !== null && $event->status === 'ongoing' => 'attended',
            $attendance?->review()->exists() => 'reviewed',
            $attendance !== null && $event->reviewPeriodNotStarted() => 'review_pending',
            $attendance !== null && ! $event->reviewPeriodEnded() => 'review_open',
            $attendance !== null => 'review_closed',
            $registration?->status === 'registered' && $event->status === 'ongoing' => 'attendance_open',
            $registration?->status === 'registered' => 'not_attended',
            ! $event->registrationOpen() => 'closed',
            $user === null => 'guest',
            $user->role !== 'participant' => 'not_participant',
            $user->email_verified_at === null => 'unverified',
            ! $user->isEligibleFor($event) => 'not_eligible',
            $seatsLeft === 0 => 'full',
            ($conflicts = $this->conflictsFor($user, $event))->isNotEmpty() => 'conflict',
            default => 'open',
        };

        return [
            'state' => $state,
            'registration' => $registration,
            'conflicts' => $conflicts,
            'seatsLeft' => $seatsLeft,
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

        if ($event->registrations()->whereBelongsTo($user)->exists()) {
            throw $this->alreadyRegistered();
        }

        if (! $event->registrationOpen()) {
            throw new RegistrationRefused('closed', 'Pendaftaran sudah ditutup.');
        }
    }

    private function eventCancelled(): RegistrationRefused
    {
        return new RegistrationRefused('cancelled', 'Kegiatan ini dibatalkan oleh penyelenggara.');
    }

    private function alreadyRegistered(): RegistrationRefused
    {
        return new RegistrationRefused('already_registered', 'Anda sudah terdaftar di kegiatan ini.');
    }
}
