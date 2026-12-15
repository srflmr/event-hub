<?php

namespace App\Policies;

use App\Models\Registration;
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
}
