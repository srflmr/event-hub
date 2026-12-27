<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

/**
 * The managers of an event are admins, its organizer account and the active team members of that organizer.
 */
class EventPolicy
{
    /**
     * Organizers and active team members see Kegiatan yang dikelola; admins see Semua kegiatan.
     */
    public function viewAny(User $user): bool
    {
        return $this->create($user);
    }

    /**
     * Everyone sees approved events. Only the managers see an event that was not approved.
     */
    public function visit(?User $user, Event $event): bool
    {
        return $event->approved_at !== null || $user?->managesEvent($event) === true;
    }

    /**
     * The managers of an event open Kelola kegiatan.
     */
    public function view(User $user, Event $event): bool
    {
        return $user->managesEvent($event);
    }

    /**
     * Organizers, admins and active team members create events.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, ['organizer', 'admin'], true) || $user->activeTeams->isNotEmpty();
    }

    /**
     * The managers of an event edit it until it starts or is cancelled. An
     * event that was never approved stays editable, so it can get a new time.
     */
    public function update(User $user, Event $event): bool
    {
        return $user->managesEvent($event)
            && ($event->approved_at === null || $event->status === 'upcoming');
    }

    /**
     * Admins cancel an approved event that is neither cancelled nor finished.
     */
    public function cancel(User $user, Event $event): bool
    {
        return $user->role === 'admin'
            && $event->approved_at !== null
            && $event->cancelled_at === null
            && $event->status !== 'finished';
    }

    /**
     * Admins delete an unfinished event that nobody has registered for or
     * waitlisted. An event that was never approved can go at any time, and its
     * organizer and team delete it too.
     */
    public function delete(User $user, Event $event): bool
    {
        return $user->managesEvent($event)
            && ($event->approved_at === null || ($user->role === 'admin' && $event->status !== 'finished'))
            && ! $event->registrations()->exists();
    }

    /**
     * The organizer and its team ask an admin to cancel an approved event before it starts, once at a time.
     */
    public function requestCancellation(User $user, Event $event): bool
    {
        return $user->role !== 'admin'
            && $user->managesEvent($event)
            && $event->approved_at !== null
            && $event->status === 'upcoming'
            && ! $this->isWaiting($event, 'cancel');
    }

    /**
     * The organizer and its team ask an admin to delete an approved event that
     * nobody has registered for or waitlisted, before it starts and once at a time.
     */
    public function requestDeletion(User $user, Event $event): bool
    {
        return $user->role !== 'admin'
            && $user->managesEvent($event)
            && $event->approved_at !== null
            && $event->starts_at->isFuture()
            && ! $event->registrations()->exists()
            && ! $this->isWaiting($event, 'delete');
    }

    /**
     * The managers of an event set the waitlist of an approved event until it
     * starts. Before the approval the waitlist is part of the event form.
     */
    public function manageWaitlist(User $user, Event $event): bool
    {
        return $user->managesEvent($event)
            && $event->approved_at !== null
            && $event->status === 'upcoming';
    }

    /**
     * The managers of an event open and manage attendance for an event.
     */
    public function manageAttendance(User $user, Event $event): bool
    {
        return $user->managesEvent($event);
    }

    /**
     * The managers of an event read the reviews of an event, in any status.
     */
    public function viewReviews(User $user, Event $event): bool
    {
        return $user->managesEvent($event);
    }

    /**
     * The managers of an event create or replace the attendance code while the event is neither cancelled nor finished.
     */
    public function regenerateAttendanceCode(User $user, Event $event): bool
    {
        return $this->manageAttendance($user, $event)
            && $event->approved_at !== null
            && $event->cancelled_at === null
            && $event->status !== 'finished';
    }

    /**
     * The managers of an event cancel a recorded attendance from the start of the event until 24 hours after it ends.
     */
    public function cancelAttendance(User $user, Event $event): bool
    {
        return $this->manageAttendance($user, $event)
            && $event->cancelled_at === null
            && $event->hasStarted()
            && now()->lessThanOrEqualTo($event->ends_at->copy()->addDay());
    }

    /**
     * Whether a submission of this kind waits for an admin.
     */
    private function isWaiting(Event $event, string $type): bool
    {
        return $event->submissions()->where('type', $type)->where('status', 'pending')->exists();
    }
}
