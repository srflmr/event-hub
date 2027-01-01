<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Stops every notification to a deactivated account, also one that was queued before the deactivation.
 */
class SkipInactiveAccounts
{
    /**
     * Laravel does not send the notification when this returns false.
     */
    public function handle(NotificationSending $event): ?bool
    {
        return $event->notifiable instanceof User && $event->notifiable->deactivated_at !== null ? false : null;
    }
}
