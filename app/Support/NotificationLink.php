<?php

namespace App\Support;

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Notifications\EventSubmissionDecided;
use App\Notifications\EventSubmissionOvertaken;
use App\Notifications\EventSubmissionsClosed;
use App\Notifications\EventSubmitted;
use App\Notifications\LateAttendanceReminder;
use App\Notifications\LateAttendanceSubmitted;
use App\Notifications\RegistrationReceived;
use App\Notifications\ReviewReceived;
use App\Notifications\TeamInvitationDeclined;
use App\Notifications\TeamInvitationReceived;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

/**
 * Finds the page an in-app notification is about.
 *
 * The link is made when the notification is opened, so older notifications work too.
 */
final class NotificationLink
{
    /**
     * Get the address of the page, or null when there is none, such as for a deleted event.
     */
    public static function for(DatabaseNotification $notification): ?string
    {
        if ($notification->type === TeamInvitationReceived::class) {
            return route('profile.edit').'#team';
        }

        if ($notification->type === TeamInvitationDeclined::class) {
            return route('team.index');
        }

        $eventId = $notification->data['event_id'] ?? null;

        if ($eventId === null || Event::whereKey($eventId)->doesntExist()) {
            return null;
        }

        return route(self::eventRoute($notification), $eventId);
    }

    /**
     * Whether the user can still open the page. Someone who left a team keeps the notifications about its events.
     */
    public static function allows(User $user, DatabaseNotification $notification): bool
    {
        $event = Event::find($notification->data['event_id'] ?? null);

        if ($event === null) {
            return true;
        }

        return match (Str::before(self::eventRoute($notification), '.')) {
            'manage' => $user->can('view', $event),
            'admin' => $user->can('viewAny', EventSubmission::class),
            default => $user->can('visit', $event),
        };
    }

    /**
     * Get the route name of the page of an event notification.
     */
    private static function eventRoute(DatabaseNotification $notification): string
    {
        return match ($notification->type) {
            RegistrationReceived::class => 'manage.events.registrations',
            LateAttendanceSubmitted::class, LateAttendanceReminder::class => 'manage.events.late-attendance',
            ReviewReceived::class => 'manage.events.reviews',
            EventSubmissionDecided::class => 'manage.events.show',
            EventSubmissionOvertaken::class, EventSubmissionsClosed::class => 'manage.events.submissions',
            EventSubmitted::class => 'admin.event-submissions.show',
            default => 'events.show',
        };
    }
}
