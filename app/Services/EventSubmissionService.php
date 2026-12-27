<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Notifications\EventSubmissionOvertaken;
use App\Support\EventChange;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * The rules for submitting events to the admin.
 *
 * Every method locks the event first and checks the permission again, because
 * an admin may decide while an organizer is still working on the event.
 */
class EventSubmissionService
{
    public function __construct(
        private readonly AuditLogService $audit,
        private readonly EventService $events,
    ) {}

    /**
     * Save a new event. Events of admins are published, all others wait for an admin.
     */
    public function create(User $actor, Event $event): void
    {
        DB::transaction(function () use ($actor, $event): void {
            $event->approved_at = $actor->role === 'admin' ? now() : null;
            $this->events->create($actor, $event);

            if ($event->approved_at === null) {
                $this->submit($actor, $event, 'create');
            }
        });
    }

    /**
     * Save the edit form: directly for admins and for events that are not
     * published yet, and as a submission for published events.
     *
     * @param  array<string, mixed>  $data
     * @return string updated, resubmitted, submitted or unchanged
     */
    public function save(User $actor, Event $event, array $data): string
    {
        return $this->withLock($event, function (Event $event) use ($actor, $data): string {
            Gate::forUser($actor)->authorize('update', $event);

            if ($actor->role === 'admin') {
                $this->events->update($actor, $event, $data);
                $this->overtake($actor, $event, array_keys($event->getChanges()));

                return 'updated';
            }

            if ($event->approved_at === null) {
                $waiting = $event->approval_status === 'pending';
                $this->events->update($actor, $event, $data);

                if ($waiting) {
                    return 'updated';
                }

                $this->submit($actor, $event, 'create');

                return 'resubmitted';
            }

            $changes = $this->changesFor($event, $data);

            if ($changes === []) {
                return 'unchanged';
            }

            $this->overtake($actor, $event, array_keys($changes));
            $this->submit($actor, $event, 'update', $changes);

            return 'submitted';
        });
    }

    /**
     * Ask an admin to cancel or delete a published event.
     */
    public function request(User $actor, Event $event, string $type): void
    {
        $this->withLock($event, function (Event $event) use ($actor, $type): void {
            Gate::forUser($actor)->authorize($type === 'cancel' ? 'requestCancellation' : 'requestDeletion', $event);
            $this->submit($actor, $event, $type);
        });
    }

    /**
     * Take back a submission that was not decided yet.
     */
    public function withdraw(User $actor, EventSubmission $submission): void
    {
        $this->withLock($submission->event, function () use ($actor, $submission): void {
            $submission->refresh();
            Gate::forUser($actor)->authorize('withdraw', $submission);

            $this->close($submission, 'withdrawn');
            $this->audit->record($actor, 'event_submission.withdrawn', $submission, ['event_id' => $submission->event_id, 'type' => $submission->type]);
        });
    }

    /**
     * Save a submission that waits for an admin.
     *
     * @param  array<string, array{old: mixed, new: mixed}>|null  $changes
     */
    private function submit(User $actor, Event $event, string $type, ?array $changes = null): void
    {
        $submission = new EventSubmission(['type' => $type, 'changes' => $changes]);
        $submission->event()->associate($event);
        $submission->submitter()->associate($actor);
        $submission->status = 'pending';
        $submission->save();

        // approval_status reads this relation, so an earlier answer must not stay loaded.
        $event->unsetRelation('publicationSubmission');

        $this->audit->record($actor, 'event_submission.created', $submission, array_filter([
            'event_id' => $event->id,
            'type' => $type,
            'changes' => $changes,
        ]));
    }

    /**
     * Take fields that got a newer value out of the waiting change submissions, so the newest value counts.
     *
     * @param  list<string>  $fields
     */
    private function overtake(User $actor, Event $event, array $fields): void
    {
        $removed = [];

        foreach ($event->submissions()->where('type', 'update')->where('status', 'pending')->get() as $submission) {
            $overlap = array_intersect(array_keys($submission->changes), $fields);

            if ($overlap === []) {
                continue;
            }

            $removed = [...$removed, ...$overlap];
            $remaining = array_diff_key($submission->changes, array_flip($overlap));

            if ($remaining === []) {
                // The fields stay visible in the history. An admin as decider tells who overtook them.
                $this->close($submission, 'superseded', $actor->role === 'admin' ? $actor : null);

                continue;
            }

            if (in_array('poster', $overlap, true)) {
                $this->deleteProposedPoster($submission);
            }

            $submission->update(['changes' => $remaining]);
        }

        if ($removed === []) {
            return;
        }

        $labels = array_map(fn (string $field): string => EventChange::LABELS[$field], EventChange::fields(array_flip($removed)));
        $recipients = $event->organizerAccounts()->reject(fn (User $user): bool => $user->is($actor));
        $notification = new EventSubmissionOvertaken($event->id, $event->title, $labels, $actor->role === 'admin');

        $this->afterCommit(fn () => Notification::send($recipients, $notification));
    }

    /**
     * End a waiting submission without applying it.
     */
    private function close(EventSubmission $submission, string $status, ?User $decider = null): void
    {
        $submission->status = $status;
        $submission->decided_at = now();
        $submission->decider()->associate($decider);
        $submission->save();

        $this->deleteProposedPoster($submission);
    }

    /**
     * Compare the form with the published event.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function changesFor(Event $event, array $data): array
    {
        $draft = (clone $event)->fill($data);

        return collect($draft->getDirty())
            ->map(fn (mixed $new, string $field): array => [
                'old' => $old = $event->getRawOriginal($field),
                // Numbers from the form are still text here.
                'new' => is_int($old) && $new !== null ? (int) $new : $new,
            ])
            ->all();
    }

    /**
     * Delete the poster of a submission that will never be published.
     */
    private function deleteProposedPoster(EventSubmission $submission): void
    {
        $path = $submission->changes['poster']['new'] ?? null;

        if ($path !== null) {
            $this->afterCommit(fn () => Storage::disk('public')->delete($path));
        }
    }

    /**
     * Run the callback with a fresh event that nobody else can change until it is done.
     *
     * @template T
     *
     * @param  Closure(Event): T  $callback
     * @return T
     */
    private function withLock(Event $event, Closure $callback): mixed
    {
        return DB::transaction(fn () => $callback(Event::whereKey($event->id)->lockForUpdate()->firstOrFail()));
    }

    /**
     * Run a side effect after the commit. When it fails, the saved change stays and the error is reported.
     */
    private function afterCommit(Closure $callback): void
    {
        DB::afterCommit(fn () => rescue($callback));
    }
}
