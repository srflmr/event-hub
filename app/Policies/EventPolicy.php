<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /**
     * Only organizers see Kegiatan yang dikelola, which lists their own events.
     */
    public function viewAny(User $user): bool
    {
        return $user->role === 'organizer';
    }

    /**
     * Admins and the event organizer open Kelola kegiatan.
     */
    public function view(User $user, Event $event): bool
    {
        return $user->role === 'admin' || $event->user_id === $user->id;
    }

    /**
     * Organizers and admins create events.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, ['organizer', 'admin'], true);
    }

    /**
     * Admins and the event organizer edit an event that is not cancelled.
     */
    public function update(User $user, Event $event): bool
    {
        return ($user->role === 'admin' || $event->user_id === $user->id)
            && $event->cancelled_at === null;
    }

    /**
     * Admins and the event organizer cancel an event that is neither cancelled nor finished.
     */
    public function cancel(User $user, Event $event): bool
    {
        return ($user->role === 'admin' || $event->user_id === $user->id)
            && $event->cancelled_at === null
            && $event->status !== 'finished';
    }

    /**
     * Admins and the event organizer delete an unfinished event that nobody has registered for or waitlisted.
     */
    public function delete(User $user, Event $event): bool
    {
        return ($user->role === 'admin' || $event->user_id === $user->id)
            && $event->status !== 'finished'
            && ! $event->registrations()->exists();
    }
}
