<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    /**
     * Participants review only through their own attendance. Admins and
     * organizers never attend, so they own none and get no exception here.
     */
    public function create(User $user, Attendance $attendance): bool
    {
        return $user->role === 'participant' && $attendance->user_id === $user->id;
    }

    /**
     * Only admins delete reviews, for example abusive ones. Organizers cannot,
     * so they cannot remove reviews they dislike about their own events.
     */
    public function delete(User $user, Review $review): bool
    {
        return $user->role === 'admin';
    }
}
