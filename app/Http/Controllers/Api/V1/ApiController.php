<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ManagedEventResource;
use App\Http\Resources\ManagedReviewResource;
use App\Http\Resources\MyEventResource;
use App\Models\Event;
use App\Models\Review;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

abstract class ApiController extends Controller
{
    /**
     * Get the number of rows per page the client asked for, 15 by default and 50 at most.
     */
    protected function perPage(Request $request): int
    {
        $validated = $request->validate(['per_page' => ['integer', 'between:1,50']], [], ['per_page' => 'jumlah per halaman']);

        return (int) ($validated['per_page'] ?? 15);
    }

    /**
     * Answer with the event as the list of the participant now shows it.
     */
    protected function created(Request $request, Event $event): JsonResponse
    {
        return (new MyEventResource(Event::ofParticipant($request->user())->with(Event::AUDIENCE_RELATIONS)->findOrFail($event->id)))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Get the rules for the filters of a list of managed events.
     *
     * @return array<string, array<mixed>>
     */
    protected function eventFilters(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'rejected', 'upcoming', 'ongoing', 'finished', 'cancelled'])],
        ];
    }

    /**
     * Answer with an event as its managers see it, read again after a change.
     */
    protected function managedEvent(Event $event, int $status = 200): JsonResponse
    {
        $event = Event::query()
            ->withSummary()
            ->with([
                'organizer:id,name',
                'publicationSubmission',
                'submissions' => fn (HasMany $query) => $query->where('status', 'pending')->oldest('id'),
            ])
            ->findOrFail($event->id);

        return (new ManagedEventResource($event))->response()->setStatusCode($status);
    }

    /**
     * List the reviews of an event for its managers, newest first, with the number of reviews per rating.
     */
    protected function reviews(Request $request, Event $event): AnonymousResourceCollection
    {
        return ManagedReviewResource::collection(Review::forManagers($event)->paginate($this->perPage($request))->withQueryString())
            ->additional(['ratings' => $event->ratingDistribution()]);
    }
}
