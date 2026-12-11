<?php

namespace App\Policies;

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
}
