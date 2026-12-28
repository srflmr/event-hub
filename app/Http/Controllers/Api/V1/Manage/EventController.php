<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\ApiEventRequest;
use App\Http\Resources\ManagedEventResource;
use App\Models\Event;
use App\Models\User;
use App\Services\EventSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EventController extends ApiController
{
    public function __construct(private readonly EventSubmissionService $submissions) {}

    /**
     * List the events of the organizer, or of every organizer whose team the user is in.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Event::class);

        $organizers = $this->organizers($request->user());
        $filters = $request->validate([
            ...$this->eventFilters(),
            'organizer_id' => ['nullable', 'integer', Rule::in($organizers)],
        ], [], ['search' => 'cari', 'status' => 'status', 'organizer_id' => 'penyelenggara']);

        return ManagedEventResource::collection(Event::query()
            ->whereIn('organizer_id', isset($filters['organizer_id']) ? [$filters['organizer_id']] : $organizers)
            ->filterForManagers($filters)
            ->paginate($this->perPage($request))
            ->withQueryString());
    }

    /**
     * Submit a new event, which waits for an admin.
     */
    public function store(ApiEventRequest $request): JsonResponse
    {
        Gate::authorize('create', Event::class);

        $organizers = $this->organizers($request->user());
        // Someone in one team needs no choice.
        $validated = $request->validate([
            'organizer_id' => [count($organizers) > 1 ? 'required' : 'nullable', 'integer', Rule::in($organizers)],
        ], [], ['organizer_id' => 'penyelenggara']);

        $event = new Event($request->eventData());
        $event->organizer()->associate((int) ($validated['organizer_id'] ?? $organizers[0]));
        $this->submissions->create($request->user(), $event);

        return $this->managedEvent($event, 201);
    }

    /**
     * Show an event with its attendance code, recap and waiting submissions.
     */
    public function show(Event $event): JsonResponse
    {
        return $this->managedEvent($event);
    }

    /**
     * Replace the event. The change of a published event waits for an admin, and then the answer is 202.
     */
    public function update(ApiEventRequest $request, Event $event): JsonResponse
    {
        $result = $this->submissions->save($request->user(), $event, $request->eventData());

        return $this->managedEvent($event, $result === 'submitted' ? 202 : 200);
    }

    /**
     * Get the ids of the organizers whose events the user manages.
     *
     * @return list<int>
     */
    private function organizers(User $user): array
    {
        return $user->role === 'participant' ? $user->activeTeams->modelKeys() : [$user->id];
    }
}
