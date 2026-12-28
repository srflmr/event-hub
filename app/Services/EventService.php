<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventPublished;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Applies a change to an event, records it in the audit log and tells the participants.
 *
 * Files are deleted and notifications are sent after the outer transaction
 * commits, so an action that is rolled back leaves no trace.
 */
class EventService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly RegistrationService $registrations,
    ) {}

    /**
     * Save a new event and tell eligible participants when it is published.
     */
    public function create(User $actor, Event $event): void
    {
        DB::transaction(function () use ($actor, $event): void {
            $event->save();
            $this->audit->record($actor, 'event.created', $event, ['title' => $event->title]);

            if ($event->approved_at !== null) {
                $this->afterCommit(fn () => $this->announce($event));
            }
        });
    }

    /**
     * Publish an event that waited for an admin and tell eligible participants.
     */
    public function publish(Event $event): void
    {
        DB::transaction(function () use ($event): void {
            $event->forceFill(['approved_at' => now()])->save();
            $this->afterCommit(fn () => $this->announce($event));
        });
    }

    /**
     * Change an event and tell its participants when anything changed.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Event $event, array $data): void
    {
        DB::transaction(function () use ($actor, $event, $data): void {
            $oldPoster = $event->poster;

            $event->update($data);
            $this->audit->recordChanges($actor, 'event.updated', $event);

            if ($event->wasChanged('poster')) {
                $this->deletePoster($oldPoster);
            }

            if ($event->wasChanged()) {
                // Read now, because a later save of the event replaces the list.
                $fields = array_keys($event->getChanges());
                $this->afterCommit(fn () => $this->tellRegistrants($event, new EventChanged($event, cancelled: false, fields: $fields)));
            }

            // Everyone is reminded again before the new start.
            if ($event->wasChanged('starts_at')) {
                $event->registrations()->update(['reminded_24h_at' => null, 'reminded_1h_at' => null]);
            }

            // A later deadline opens registration again for people who still wait.
            if ($event->wasChanged(['quota', 'registration_closes_at'])) {
                $this->registrations->fillSeats($event);
            }
        });
    }

    /**
     * Cancel an event and tell its participants.
     */
    public function cancel(User $actor, Event $event): void
    {
        DB::transaction(function () use ($actor, $event): void {
            $event->forceFill(['cancelled_at' => now()])->save();
            $this->audit->record($actor, 'event.cancelled', $event, ['title' => $event->title]);

            $this->afterCommit(fn () => $this->tellRegistrants($event, new EventChanged($event, cancelled: true)));
        });
    }

    /**
     * Delete an event that nobody registered for, with its poster.
     */
    public function delete(User $actor, Event $event): void
    {
        DB::transaction(function () use ($actor, $event): void {
            $event->delete();
            $this->audit->record($actor, 'event.deleted', $event, ['title' => $event->title, 'organizer_id' => $event->organizer_id]);
            $this->deletePoster($event->poster);
        });
    }

    /**
     * Run a side effect after the commit. When it fails, the saved change stays and the error is reported.
     */
    private function afterCommit(Closure $callback): void
    {
        DB::afterCommit(fn () => rescue($callback));
    }

    /**
     * Delete a poster file once the database no longer points to it.
     */
    private function deletePoster(?string $path): void
    {
        if ($path !== null) {
            $this->afterCommit(fn () => Storage::disk('public')->delete($path));
        }
    }

    /**
     * Tell the participants who may register about a new event.
     */
    private function announce(Event $event): void
    {
        User::query()->eligibleFor($event)->chunkById(200, fn ($users) => Notification::send($users, new EventPublished($event)));
    }

    /**
     * Tell registered and waitlisted participants that the event changed or was cancelled.
     */
    private function tellRegistrants(Event $event, EventChanged $notification): void
    {
        User::query()
            ->whereIn('id', $event->registrations()->select('user_id'))
            ->chunkById(200, fn ($users) => Notification::send($users, $notification));
    }
}
