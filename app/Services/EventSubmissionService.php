<?php

namespace App\Services;

use App\Exceptions\SubmissionRefused;
use App\Http\Requests\EventRequest;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Notifications\EventSubmissionDecided;
use App\Notifications\EventSubmissionOvertaken;
use App\Notifications\EventSubmissionsClosed;
use App\Notifications\EventSubmitted;
use App\Support\EventChange;
use Closure;
use Illuminate\Notifications\Notification as NotificationMessage;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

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

            // The form was opened before the approval. From then on the waitlist is set in Ringkasan.
            if ($event->approved_at !== null) {
                unset($data['waitlist_status']);
            }

            if ($actor->role === 'admin') {
                $this->recheckRegistrations($event, $data);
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
     * Approve one submission, or several change submissions of one event at once.
     *
     * Nothing is applied when one of them cannot be approved. The error then
     * holds the reasons, and the submissions stay pending.
     *
     * @param  array<int, string>  $versions  the version the admin saw per submission id
     *
     * @throws SubmissionRefused
     */
    public function approve(User $admin, Event $event, array $versions): EventSubmission
    {
        return $this->withLock($event, function (Event $event) use ($admin, $versions): EventSubmission {
            Gate::forUser($admin)->authorize('viewAny', EventSubmission::class);

            $submissions = $event->submissions()->whereKey(array_keys($versions))->oldest('id')->get()
                ->each(fn (EventSubmission $submission) => $submission->setRelation('event', $event));

            $this->ensureWaiting($event, $submissions, count($versions));

            if ($submissions->contains(fn (EventSubmission $submission): bool => $submission->version() !== $versions[$submission->id])) {
                $this->fail('version_changed', 'Isi pengajuan baru saja berubah. Periksa kembali sebelum menyetujui.');
            }

            if ($submissions->count() > 1 && $submissions->contains(fn (EventSubmission $submission): bool => $submission->type !== 'update')) {
                $this->fail('not_only_changes', 'Hanya perubahan yang bisa disetujui sekaligus.');
            }

            foreach ($submissions as $submission) {
                $this->decide($admin, $submission, 'approved');
            }

            $type = $submissions->first()->type;

            match ($type) {
                'create' => $this->publish($event),
                'update' => $this->applyChanges($admin, $event, $submissions),
                'cancel' => $this->applyCancellation($admin, $event),
                'delete' => $this->applyDeletion($admin, $event),
            };

            $this->tellTeam($admin, $event, new EventSubmissionDecided($event->id, $event->title, $type, approved: true));

            return $submissions->first();
        });
    }

    /**
     * Reject a submission with a note for the organizer.
     *
     * @throws SubmissionRefused
     */
    public function reject(User $admin, EventSubmission $submission, string $note): void
    {
        $this->withLock($submission->event, function (Event $event) use ($admin, $submission, $note): void {
            Gate::forUser($admin)->authorize('viewAny', EventSubmission::class);

            $submission->refresh()->setRelation('event', $event);
            $this->ensureWaiting($event, collect([$submission]), 1);

            $submission->admin_note = $note;
            $this->decide($admin, $submission, 'rejected');
            $this->deleteProposedPoster($submission);

            $this->tellTeam($admin, $event, new EventSubmissionDecided($event->id, $event->title, $submission->type, approved: false, note: $note));
        });
    }

    /**
     * Cancel an event as an admin. Its waiting submissions are not processed anymore.
     */
    public function cancelEvent(User $admin, Event $event): void
    {
        $this->withLock($event, function (Event $event) use ($admin): void {
            Gate::forUser($admin)->authorize('cancel', $event);
            $this->applyCancellation($admin, $event);
        });
    }

    /**
     * Delete an event together with its submissions.
     */
    public function deleteEvent(User $actor, Event $event): void
    {
        $this->withLock($event, function (Event $event) use ($actor): void {
            Gate::forUser($actor)->authorize('delete', $event);
            $this->applyDeletion($actor, $event);
        });
    }

    /**
     * Close the waiting submissions of events that have started.
     *
     * @return int the number of events
     */
    public function closeStarted(): int
    {
        $events = Event::query()
            ->where('starts_at', '<=', now())
            ->whereHas('submissions', fn ($query) => $query->where('status', 'pending'))
            ->get();

        foreach ($events as $event) {
            $this->withLock($event, fn (Event $event) => $this->closeWaiting(null, $event, 'started'));
        }

        return $events->count();
    }

    /**
     * Publish a new event if it still meets the rules of the form.
     */
    private function publish(Event $event): void
    {
        $this->validate($event, [], closesChanged: true);
        $this->events->publish($event);
    }

    /**
     * Apply the changes of the submissions if the event with these changes meets the rules of the form.
     *
     * @param  Collection<int, EventSubmission>  $submissions
     */
    private function applyChanges(User $admin, Event $event, Collection $submissions): void
    {
        $changes = $submissions->reduce(fn (array $all, EventSubmission $submission): array => [...$all, ...$submission->changes], []);

        $changedSince = array_filter(
            array_keys($changes),
            fn (string $field): bool => (string) $changes[$field]['old'] !== (string) $event->getRawOriginal($field),
        );

        if ($changedSince !== []) {
            $this->fail('outdated', 'Isian ini sudah berubah sejak diajukan: '.implode(', ', array_map(fn (string $field): string => EventChange::LABELS[$field], EventChange::fields(array_flip($changedSince)))).'.');
        }

        $data = array_map(fn (array $change): mixed => $change['new'], $changes);
        $this->validate($event, $data, closesChanged: isset($data['registration_closes_at']));

        // Two submissions can each fit the event but leave a link or a place that the new format does not use.
        $place = EventRequest::withoutUnusedPlace([...$event->only(['format', 'location', 'online_url']), ...$data]);

        $this->events->update($admin, $event, $place);
    }

    /**
     * Cancel an event and close what still waits.
     */
    private function applyCancellation(User $admin, Event $event): void
    {
        if ($event->status === 'cancelled') {
            $this->fail('already_cancelled', 'Kegiatan sudah dibatalkan.');
        }

        $this->events->cancel($admin, $event);
        $this->closeWaiting($admin, $event, 'cancelled');
    }

    /**
     * Delete an event that nobody registered for and close what still waits.
     */
    private function applyDeletion(User $actor, Event $event): void
    {
        if ($event->registrations()->exists()) {
            $this->fail('has_registrations', 'Kegiatan ini sudah punya pendaftar atau antrean, jadi tidak bisa dihapus.');
        }

        // The submissions go with the event, so their posters and the team come first.
        $this->closeWaiting($actor, $event, 'deleted');
        $this->events->delete($actor, $event);
    }

    /**
     * Close every submission of the event that still waits and tell the organizer and its team once.
     *
     * @param  string  $reason  cancelled, deleted or started
     */
    private function closeWaiting(?User $actor, Event $event, string $reason): void
    {
        $waiting = $event->submissions()->where('status', 'pending')->oldest('id')->get();

        if ($waiting->isEmpty()) {
            return;
        }

        foreach ($waiting as $submission) {
            $this->close($submission, 'expired');
        }

        $types = $waiting->pluck('type_label')->unique()->values()->all();
        $this->tellTeam($actor, $event, new EventSubmissionsClosed($event->id, $event->title, $types, $reason));
    }

    /**
     * Save the decision of an admin.
     */
    private function decide(User $admin, EventSubmission $submission, string $status): void
    {
        $submission->status = $status;
        $submission->decided_at = now();
        $submission->decider()->associate($admin);
        $submission->save();

        $this->audit->record($admin, 'event_submission.'.$status, $submission, ['event_id' => $submission->event_id, 'type' => $submission->type]);
    }

    /**
     * Stop when a submission was decided or withdrawn meanwhile, or the event has started.
     *
     * @param  Collection<int, EventSubmission>  $submissions
     */
    private function ensureWaiting(Event $event, Collection $submissions, int $expected): void
    {
        if ($submissions->where('status', 'pending')->count() !== $expected) {
            $this->fail('not_waiting', 'Pengajuan ini sudah tidak menunggu persetujuan.');
        }

        if ($event->starts_at->isPast()) {
            $this->fail('already_started', 'Kegiatan sudah dimulai, jadi pengajuan ini tidak diproses.');
        }
    }

    /**
     * Check the event with the submitted values against the rules of the form.
     *
     * @param  array<string, mixed>  $data
     */
    private function validate(Event $event, array $data, bool $closesChanged): void
    {
        $rules = Arr::except(EventRequest::rulesFor($event, $closesChanged), ['poster', 'remove_poster', 'waitlist']);
        $values = [...Arr::only($event->getRawOriginal(), array_keys($rules)), ...$data];
        $validator = Validator::make($values, $rules, EventRequest::messagesFor($event), (new EventRequest)->attributes());

        if ($validator->fails()) {
            $this->fail('invalid', 'Pengajuan ini belum bisa disetujui. '.implode(' ', $validator->errors()->all()));
        }
    }

    /**
     * Check the rules that depend on the registrations again. The form was checked
     * before the event was locked, and someone may have registered since.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function recheckRegistrations(Event $event, array $data): void
    {
        Validator::make(
            $data,
            Arr::only(EventRequest::rulesFor($event, closesChanged: false), ['quota', ...Event::AUDIENCE_FIELDS]),
            EventRequest::messagesFor($event),
            (new EventRequest)->attributes(),
        )->validate();
    }

    /**
     * Stop the decision with a message for the admin. The transaction is rolled back.
     */
    private function fail(string $reason, string $message): never
    {
        throw SubmissionRefused::because($reason, $message);
    }

    /**
     * Send a notification to the organizer and its team, except to the person who did it.
     */
    private function tellTeam(?User $actor, Event $event, NotificationMessage $notification): void
    {
        $recipients = $event->organizerAccounts()->reject(fn (User $user): bool => $actor !== null && $user->is($actor));

        $this->afterCommit(fn () => Notification::send($recipients, $notification));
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

        $notification = new EventSubmitted($event->id, $event->title, $type, $actor->name);
        $this->afterCommit(fn () => Notification::send(User::where('role', 'admin')->whereNull('deactivated_at')->get(), $notification));
    }

    /**
     * Take fields that got a newer value out of the waiting change submissions, so the newest value counts.
     *
     * @param  list<string>  $fields
     */
    private function overtake(User $actor, Event $event, array $fields): void
    {
        $fields = EventChange::withWholeAudience($fields);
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
        $this->tellTeam($actor, $event, new EventSubmissionOvertaken($event->id, $event->title, $labels, $actor->role === 'admin'));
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
        $changes = [];

        foreach (EventChange::withWholeAudience(array_keys($draft->getDirty())) as $field) {
            $old = $event->getRawOriginal($field);
            $new = $draft->getAttributes()[$field];
            // Numbers from the form are still text here.
            $changes[$field] = ['old' => $old, 'new' => is_int($old) && $new !== null ? (int) $new : $new];
        }

        return $changes;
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
