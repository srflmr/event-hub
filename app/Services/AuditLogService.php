<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\LateAttendanceSubmission;
use App\Models\Review;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Records the actions of admins and organizers that change data.
 *
 * Call it inside the transaction of the action, so neither is saved without the other.
 */
class AuditLogService
{
    /**
     * Fixed names for the kinds of data in the log. Renaming a class does not change them.
     */
    private const SUBJECT_TYPES = [
        Attendance::class => 'attendance',
        Event::class => 'event',
        EventSubmission::class => 'event_submission',
        LateAttendanceSubmission::class => 'late_attendance_submission',
        Review::class => 'review',
        TeamMember::class => 'team_member',
        User::class => 'user',
    ];

    /**
     * Record one action. Never pass passwords, attendance codes, review text or who wrote a review.
     *
     * @param  array<string, mixed>  $details
     */
    public function record(User $actor, string $action, Model $subject, array $details = []): AuditLog
    {
        $log = new AuditLog([
            'action' => $action,
            'subject_type' => self::subjectType($subject),
            'subject_id' => $subject->getKey(),
            'details' => $details === [] ? null : $details,
            'channel' => request()->is('api/*') ? 'api' : 'web',
        ]);
        $log->actor()->associate($actor)->save();

        return $log;
    }

    /**
     * Record the old and new values of a model that was just saved, or nothing when no value changed.
     */
    public function recordChanges(User $actor, string $action, Model $subject): ?AuditLog
    {
        $changes = self::changesOf($subject);

        return $changes === [] ? null : $this->record($actor, $action, $subject, ['changes' => $changes]);
    }

    /**
     * Get the fixed name of the kind of data.
     */
    public static function subjectType(Model $subject): string
    {
        return self::SUBJECT_TYPES[$subject::class]
            ?? throw new InvalidArgumentException('No audit log name for '.$subject::class.'.');
    }

    /**
     * Get the old and new values of the last save, without the timestamp and hidden attributes.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function changesOf(Model $subject): array
    {
        $previous = $subject->getPrevious();

        return collect($subject->getChanges())
            ->except([$subject->getUpdatedAtColumn(), ...$subject->getHidden()])
            ->map(function (mixed $new, string $field) use ($previous): array {
                $old = $previous[$field] ?? null;

                // Numbers from a form are still text here, while the old value is a number.
                return ['old' => $old, 'new' => is_int($old) && $new !== null ? (int) $new : $new];
            })
            ->all();
    }
}
