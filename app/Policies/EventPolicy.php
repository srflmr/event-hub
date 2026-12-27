<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /**
     * Organizers see Kegiatan yang dikelola with their own events; admins see Semua kegiatan.
     */
    public function viewAny(User $user): bool
    {
        return in_array($user->role, ['organizer', 'admin'], true);
    }

    /**
     * Admins and the event organizer open Kelola kegiatan.
     */
    public function view(User $user, Event $event): bool
    {
        return $user->role === 'admin' || $event->organizer_id === $user->id;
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
        return ($user->role === 'admin' || $event->organizer_id === $user->id)
            && $event->cancelled_at === null;
    }

    /**
     * Admins and the event organizer cancel an event that is neither cancelled nor finished.
     */
    public function cancel(User $user, Event $event): bool
    {
        return ($user->role === 'admin' || $event->organizer_id === $user->id)
            && $event->cancelled_at === null
            && $event->status !== 'finished';
    }

    /**
     * Admins and the event organizer delete an unfinished event that nobody has registered for or waitlisted.
     */
    public function delete(User $user, Event $event): bool
    {
        return ($user->role === 'admin' || $event->organizer_id === $user->id)
            && $event->status !== 'finished'
            && ! $event->registrations()->exists();
    }

    /**
     * Admins and the event organizer open and manage attendance for an event.
     */
    public function manageAttendance(User $user, Event $event): bool
    {
        return $user->role === 'admin' || $event->organizer_id === $user->id;
    }

    /**
     * Admins and the event organizer read the reviews of an event, in any status.
     */
    public function viewReviews(User $user, Event $event): bool
    {
        return $user->role === 'admin' || $event->organizer_id === $user->id;
    }

    /**
     * Admins and the event organizer create or replace the attendance code while the event is neither cancelled nor finished.
     */
    public function regenerateAttendanceCode(User $user, Event $event): bool
    {
        return $this->manageAttendance($user, $event)
            && $event->cancelled_at === null
            && $event->status !== 'finished';
    }

    /**
     * Admins and the event organizer cancel a recorded attendance from the start of the event until 24 hours after it ends.
     */
    public function cancelAttendance(User $user, Event $event): bool
    {
        return $this->manageAttendance($user, $event)
            && $event->cancelled_at === null
            && $event->hasStarted()
            && now()->lessThanOrEqualTo($event->ends_at->copy()->addDay());
    }
}
