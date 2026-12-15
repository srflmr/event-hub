<?php

namespace App\Policies;

use App\Models\Registration;
use App\Models\Review;
use App\Models\User;

class ReviewPolicy
{
    /**
     * Participants review only through their own registration. Admins and
     * organizers never register, so they own none and get no exception here.
     */
    public function create(User $user, Registration $registration): bool
    {
        return $user->role === 'participant' && $registration->user_id === $user->id;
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
