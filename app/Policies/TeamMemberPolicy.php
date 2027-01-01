<?php

namespace App\Policies;

use App\Models\TeamMember;
use App\Models\User;

class TeamMemberPolicy
{
    /**
     * Only organizer accounts manage a team. Admins and team members do not.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'organizer';
    }

    /**
     * Only organizer accounts invite participants.
     */
    public function create(User $user): bool
    {
        return $user->role === 'organizer';
    }

    /**
     * The organizer account removes its members and cancels its invitations.
     */
    public function delete(User $user, TeamMember $teamMember): bool
    {
        return $teamMember->organizer_id === $user->id;
    }

    /**
     * Only the invited participant accepts or declines, and only once. The team of a deactivated organizer does not change.
     */
    public function answer(User $user, TeamMember $teamMember): bool
    {
        return $teamMember->member_id === $user->id
            && $teamMember->accepted_at === null
            && $teamMember->organizer->deactivated_at === null;
    }
}
