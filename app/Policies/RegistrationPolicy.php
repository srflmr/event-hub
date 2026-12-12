<?php

namespace App\Policies;

use App\Models\Registration;
use App\Models\User;

class RegistrationPolicy
{
    /**
     * Organizers and admins cannot register, so they have no Kegiatan saya page.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'participant';
    }

    /**
     * Only participants register. Admins and organizers never do, so admins get no exception here.
     */
    public function create(User $user): bool
    {
        return $user->role === 'participant';
    }

    /**
     * Participants cancel only their own registration. Admins and organizers
     * never register, so they own none and get no exception here.
     */
    public function delete(User $user, Registration $registration): bool
    {
        return $registration->user_id === $user->id;
    }

    /**
     * Participants record attendance only on their own registration.
     */
    public function attend(User $user, Registration $registration): bool
    {
        return $user->role === 'participant' && $registration->user_id === $user->id;
    }
}
