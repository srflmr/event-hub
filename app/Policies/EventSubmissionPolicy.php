<?php

namespace App\Policies;

use App\Models\EventSubmission;
use App\Models\User;

class EventSubmissionPolicy
{
    /**
     * Only admins see the submissions of all events and decide on them.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * The managers of an event take back a submission until an admin decides or the event starts.
     */
    public function withdraw(User $user, EventSubmission $submission): bool
    {
        return $submission->status === 'pending'
            && $submission->event->starts_at->isFuture()
            && $user->managesEvent($submission->event)
            && $user->role !== 'admin';
    }
}
