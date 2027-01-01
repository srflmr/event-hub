<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Only admins see Kelola akun.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Only admins create organizer and admin accounts.
     */
    public function create(User $user): bool
    {
        return $user->role === 'admin';
    }

    /**
     * Only admins rename accounts, and only organizer accounts, whose name is the unit name.
     */
    public function update(User $user, User $model): bool
    {
        return $user->role === 'admin' && $model->role === 'organizer';
    }

    /**
     * Admins resend the set-password link only to accounts they made that have no password yet.
     */
    public function sendSetupLink(User $user, User $model): bool
    {
        return $user->role === 'admin'
            && in_array($model->role, ['admin', 'organizer'], true)
            && $model->deactivated_at === null
            && ! $model->hasVerifiedEmail();
    }

    /**
     * Admins deactivate every account except their own, so at least one admin stays active.
     */
    public function deactivate(User $user, User $model): bool
    {
        return $user->role === 'admin'
            && $user->deactivated_at === null
            && ! $user->is($model)
            && $model->deactivated_at === null;
    }

    /**
     * Admins activate a deactivated account again.
     */
    public function reactivate(User $user, User $model): bool
    {
        return $user->role === 'admin' && $model->deactivated_at !== null;
    }
}
