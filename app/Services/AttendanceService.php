<?php

namespace App\Services;

use App\Exceptions\AttendanceRefused;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\LateAttendanceDecided;
use App\Notifications\LateAttendanceSubmitted;
use App\Notifications\ReviewDeleted;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

/**
 * The rules for recording and cancelling attendance, and for late attendance submissions.
 */
class AttendanceService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Record attendance for a registered participant using the attendance code.
     *
     * @throws AttendanceRefused
     */
    public function recordWithCode(User $user, Event $event, string $input): Attendance
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));

        return DB::transaction(function () use ($user, $event, $code): Attendance {
            // Load a fresh copy of the event inside the transaction so a code replaced a moment ago is respected.
            $event = Event::query()->findOrFail($event->id);
            $registration = $event->registrations()->whereBelongsTo($user)->lockForUpdate()->first();

            if ($registration === null || $registration->status !== 'registered') {
                throw new AttendanceRefused('not_registered', 'Anda belum terdaftar di kegiatan ini.');
            }

            if ($event->status !== 'ongoing') {
                throw new AttendanceRefused('not_ongoing', 'Kode hadir hanya bisa dimasukkan selama kegiatan berlangsung.');
            }

            if ($event->attendance_code === null) {
                throw new AttendanceRefused('no_code', 'Panitia belum membuat kode hadir.');
            }

            if ($registration->findAttendance() !== null) {
                throw $this->alreadyAttended();
            }

            if ($code === '' || ! hash_equals($event->attendance_code, $code)) {
                throw new AttendanceRefused('wrong_code', 'Kode hadir salah.');
            }

            $attendance = new Attendance(['event_id' => $event->id, 'user_id' => $user->id]);
            $attendance->forceFill(['source' => 'code', 'attended_at' => now()]);

            // The unique index stops a second attendance recorded at the same moment.
            try {
                $attendance->save();
            } catch (UniqueConstraintViolationException) {
                throw $this->alreadyAttended();
            }

            return $attendance;
        });
    }

    /**
     * Create the attendance code of an event, or replace it with another one.
     *
     * @return bool whether the event had a code before
     */
    public function replaceCode(User $actor, Event $event): bool
    {
        $hadCode = $event->attendance_code !== null;

        do {
            $code = Event::generateAttendanceCode();
        } while ($code === $event->attendance_code);

        DB::transaction(function () use ($actor, $event, $code, $hadCode): void {
            $event->forceFill(['attendance_code' => $code])->save();
            // The code itself stays out of the log.
            $this->audit->record($actor, $hadCode ? 'event.attendance_code_replaced' : 'event.attendance_code_created', $event);
        });

        return $hadCode;
    }

    /**
     * Record a registered participant as present, for a manager of the event.
     *
     * @throws AttendanceRefused
     */
    public function recordRegistered(User $actor, Event $event, Registration $registration): Attendance
    {
        return DB::transaction(function () use ($actor, $event, $registration): Attendance {
            $event = $this->lockForManaging($actor, $event);
            // The participant may enter the code at the same moment, which locks the registration too.
            $registration = $event->registrations()->with('user')->lockForUpdate()->findOrFail($registration->id);

            if ($registration->status !== 'registered') {
                throw new AttendanceRefused('not_registered', $registration->user->name.' belum terdaftar di kegiatan ini.');
            }

            if ($registration->findAttendance() !== null) {
                throw $this->alreadyPresent($registration->user);
            }

            $attendance = $this->record($actor, new Attendance(['event_id' => $event->id, 'user_id' => $registration->user_id]));

            // Recording someone answers what they asked for.
            $submission = $registration->lateAttendanceSubmission()->lockForUpdate()->first();

            if ($submission?->status === 'pending') {
                $this->decide($actor, $event, $submission->setRelation('registration', $registration), 'approved');
            }

            return $attendance;
        });
    }

    /**
     * Record someone who came without registering, for a manager of the event.
     *
     * With an email the person is linked to the participant account that has exactly this email. Without one, the
     * name and participant type are stored.
     *
     * @param  array{email: ?string, name: ?string, participant_type: ?string, institution: ?string}  $data
     *
     * @throws AttendanceRefused
     */
    public function addWalkIn(User $actor, Event $event, array $data): Attendance
    {
        return DB::transaction(function () use ($actor, $event, $data): Attendance {
            $event = $this->lockForManaging($actor, $event);

            if ($data['email'] === null) {
                return $this->record($actor, new Attendance([
                    'event_id' => $event->id,
                    'name' => $data['name'],
                    'participant_type' => $data['participant_type'],
                    'institution' => $data['institution'],
                ]));
            }

            $user = User::query()
                ->where('email', $data['email'])
                ->where('role', 'participant')
                ->whereNotNull('email_verified_at')
                ->whereNull('deactivated_at')
                ->first();

            if ($user === null) {
                throw new AttendanceRefused('no_account', 'Akun peserta dengan email ini tidak ditemukan. Kosongkan email jika orang ini tidak punya akun.');
            }

            if ($event->attendances()->whereBelongsTo($user)->exists()) {
                throw $this->alreadyPresent($user);
            }

            $registration = $event->registrations()->whereBelongsTo($user)->first();

            if ($registration?->status === 'registered') {
                throw new AttendanceRefused('registered', $user->name.' sudah terdaftar. Catat kehadirannya di Peserta terdaftar.');
            }

            // Someone who is already present needs no seat, so the waitlist moves on without a message.
            $registration?->delete();

            return $this->record(
                $actor,
                (new Attendance(['event_id' => $event->id, 'user_id' => $user->id]))->setRelation('user', $user),
                details: $registration === null ? [] : ['left_waitlist' => true],
            );
        });
    }

    /**
     * Cancel a recorded attendance, or remove someone who came without registering.
     *
     * Only an admin can do this once the attendee wrote a review. The review goes with it and the attendee is told.
     *
     * @throws AttendanceRefused
     */
    public function cancel(User $actor, Event $event, Attendance $attendance): void
    {
        DB::transaction(function () use ($actor, $event, $attendance): void {
            $event = $this->lockForManaging($actor, $event);
            // A review being saved holds a lock on its attendance, so it is seen here or refused there.
            $attendance = $event->attendances()->lockForUpdate()->findOrFail($attendance->id);
            $review = $attendance->review()->first();

            if ($review !== null && $actor->role !== 'admin') {
                throw new AttendanceRefused('reviewed', 'Peserta ini sudah mengulas. Hubungi admin untuk membatalkan kehadirannya.');
            }

            if ($review !== null) {
                $review->delete();
                $this->audit->record($actor, 'review.deleted', $review, ['event_id' => $event->id]);
                $user = $attendance->user;
                $this->afterCommit(fn () => $user->notify(new ReviewDeleted($event)));
            }

            $attendance->delete();
            $this->audit->record($actor, 'attendance.deleted', $attendance, $this->auditDetails($attendance));
        });
    }

    /**
     * Send proof of attendance after the event, once per registration.
     *
     * @param  string  $proofPath  the stored proof on the private disk
     *
     * @throws AttendanceRefused
     */
    public function submitLate(User $user, Event $event, string $proofPath): LateAttendanceSubmission
    {
        return DB::transaction(function () use ($user, $event, $proofPath): LateAttendanceSubmission {
            // A manager may record the participant at the same moment, which locks the registration too.
            $registration = $event->registrations()->whereBelongsTo($user)->lockForUpdate()->first();
            $event = Event::query()->findOrFail($event->id);
            $this->ensureLateAllowed($event, $registration);

            $submission = new LateAttendanceSubmission(['registration_id' => $registration->id, 'proof_path' => $proofPath]);
            $submission->status = 'pending';
            $submission->save();

            $this->afterCommit(fn () => Notification::send(
                // A team member who submits for their own event needs no message about it.
                $event->organizerAccounts()->reject(fn (User $account): bool => $account->is($user)),
                new LateAttendanceSubmitted($event, $user),
            ));

            return $submission;
        });
    }

    /**
     * Refuse late attendance when the participant cannot submit it now.
     *
     * @throws AttendanceRefused
     */
    public function ensureLateAllowed(Event $event, ?Registration $registration): void
    {
        if ($registration?->status !== 'registered') {
            throw new AttendanceRefused('not_registered', 'Anda belum terdaftar di kegiatan ini.');
        }

        if ($registration->findAttendance() !== null) {
            throw $this->alreadyAttended();
        }

        if ($registration->lateAttendanceSubmission()->exists()) {
            throw new AttendanceRefused('already_submitted', 'Kehadiran susulan untuk kegiatan ini sudah diajukan.');
        }

        if (! $event->lateAttendanceOpen()) {
            throw $event->status === 'finished'
                ? new AttendanceRefused('late_closed', 'Batas pengajuan kehadiran susulan sudah lewat.')
                : new AttendanceRefused('not_finished', 'Kehadiran susulan hanya bisa diajukan setelah kegiatan selesai.');
        }
    }

    /**
     * Approve a late attendance submission, which records the participant as present.
     *
     * @throws AttendanceRefused
     */
    public function approveLate(User $actor, Event $event, LateAttendanceSubmission $submission): void
    {
        DB::transaction(function () use ($actor, $event, $submission): void {
            $event = $this->lockForManaging($actor, $event);
            $submission = $this->lockPending($event, $submission);

            $this->record(
                $actor,
                new Attendance(['event_id' => $event->id, 'user_id' => $submission->registration->user_id]),
                source: 'late_submission',
            );
            $this->decide($actor, $event, $submission, 'approved');
        });
    }

    /**
     * Reject a late attendance submission, with a note for the participant or without one.
     *
     * @throws AttendanceRefused
     */
    public function rejectLate(User $actor, Event $event, LateAttendanceSubmission $submission, ?string $note): void
    {
        DB::transaction(function () use ($actor, $event, $submission, $note): void {
            $event = $this->lockForManaging($actor, $event);
            $this->decide($actor, $event, $this->lockPending($event, $submission), 'rejected', $note);
        });
    }

    /**
     * Close the submissions nobody decided on before the review period ended, and tell the participants.
     *
     * @return int the number of closed submissions
     */
    public function closeExpiredLate(): int
    {
        $closed = 0;

        $events = Event::query()
            // Only events that ended have submissions. The review period itself is calculated in the model.
            ->where('ends_at', '<', now())
            ->whereHas('lateAttendanceSubmissions', fn (Builder $query) => $query->where('late_attendance_submissions.status', 'pending'))
            ->get()
            ->filter(fn (Event $event): bool => $event->reviewPeriodEnded());

        foreach ($events as $event) {
            DB::transaction(function () use ($event, &$closed): void {
                // Managers lock the event before they decide.
                $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

                $submissions = $event->lateAttendanceSubmissions()
                    ->where('late_attendance_submissions.status', 'pending')
                    ->with('registration.user')
                    ->get();

                foreach ($submissions as $submission) {
                    $submission->forceFill(['status' => 'expired'])->save();
                    $this->tellDecision($event, $submission);
                    $closed++;
                }
            });
        }

        return $closed;
    }

    /**
     * Get a fresh submission of a locked event that was not decided yet.
     *
     * @throws AttendanceRefused
     */
    private function lockPending(Event $event, LateAttendanceSubmission $submission): LateAttendanceSubmission
    {
        $submission = LateAttendanceSubmission::with('registration.user')->lockForUpdate()->findOrFail($submission->id);
        abort_unless($submission->registration->event_id === $event->id, 404);

        if ($submission->status !== 'pending') {
            throw new AttendanceRefused('already_decided', 'Pengajuan ini sudah diputuskan.');
        }

        return $submission;
    }

    /**
     * Store the decision of a manager and tell the participant.
     */
    private function decide(User $actor, Event $event, LateAttendanceSubmission $submission, string $status, ?string $note = null): void
    {
        $submission->forceFill([
            'status' => $status,
            'decision_note' => $note,
            'decided_by' => $actor->id,
            'decided_at' => now(),
        ])->save();
        $this->audit->record($actor, 'late_attendance_submission.'.$status, $submission, [
            'event_id' => $event->id,
            'user_id' => $submission->registration->user_id,
        ]);
        $this->tellDecision($event, $submission);
    }

    private function tellDecision(Event $event, LateAttendanceSubmission $submission): void
    {
        $user = $submission->registration->user;

        $this->afterCommit(fn () => $user->notify(new LateAttendanceDecided($event, $submission)));
    }

    /**
     * Run a side effect after the outer commit. When it fails, the saved change stays and the error is reported.
     */
    private function afterCommit(Closure $callback): void
    {
        DB::afterCommit(fn () => rescue($callback));
    }

    /**
     * Get a fresh event that nobody else can change, if the actor may change its attendance.
     */
    private function lockForManaging(User $actor, Event $event): Event
    {
        $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
        Gate::forUser($actor)->authorize('changeAttendance', $event);

        return $event;
    }

    /**
     * Save an attendance recorded by a manager.
     *
     * @param  array<string, mixed>  $details  extra details for the audit log
     */
    private function record(User $actor, Attendance $attendance, string $source = 'manual', array $details = []): Attendance
    {
        $attendance->forceFill(['source' => $source, 'recorded_by' => $actor->id, 'attended_at' => now()])->save();
        $this->audit->record($actor, 'attendance.created', $attendance, [...$this->auditDetails($attendance), ...$details]);

        return $attendance;
    }

    /**
     * Get what the audit log keeps about an attendance. The name is stored only for a person without an account.
     *
     * @return array<string, mixed>
     */
    private function auditDetails(Attendance $attendance): array
    {
        return [
            'event_id' => $attendance->event_id,
            'user_id' => $attendance->user_id,
            ...($attendance->user_id === null ? ['name' => $attendance->name] : []),
            'source' => $attendance->source,
            'attended_at' => $attendance->attended_at->toDateTimeString(),
        ];
    }

    private function alreadyPresent(User $user): AttendanceRefused
    {
        return new AttendanceRefused('already_attended', 'Kehadiran '.$user->name.' sudah tercatat.');
    }

    private function alreadyAttended(): AttendanceRefused
    {
        return new AttendanceRefused('already_attended', 'Kehadiran Anda sudah tercatat.');
    }
}
