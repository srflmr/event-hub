<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\EventSubmissionResource;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Services\EventSubmissionService;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EventSubmissionController extends ApiController
{
    public function __construct(private readonly EventSubmissionService $service) {}

    /**
     * List the submissions that wait for a decision, soonest event first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['create', 'update', 'cancel', 'delete'])],
            'organizer_id' => ['nullable', 'integer'],
        ], [], ['search' => 'cari', 'type' => 'jenis', 'organizer_id' => 'penyelenggara']);

        return EventSubmissionResource::collection(EventSubmission::query()
            ->with(['event.organizer:id,name', 'submitter:id,name'])
            ->where('status', 'pending')
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->whereHas('event', fn (Builder $query) => $query
                ->where('starts_at', '>', now())
                ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', SearchTerm::contains($search)))
                ->when($filters['organizer_id'] ?? null, fn (Builder $query, string $organizer) => $query->where('organizer_id', $organizer)))
            ->orderBy(Event::select('starts_at')->whereColumn('events.id', 'event_submissions.event_id'))
            ->orderBy('event_id')
            ->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString());
    }

    /**
     * Show a submission with its event and the version that an approval must send back.
     */
    public function show(Request $request, EventSubmission $submission): JsonResponse
    {
        $submission->load(['event.organizer:id,name', 'submitter:id,name']);

        return response()->json(['data' => [
            ...(new EventSubmissionResource($submission))->resolve($request),
            'event' => $this->managedEvent($submission->event)->getData()->data,
            'version' => $submission->version(),
        ]]);
    }

    /**
     * Approve a submission as the admin saw it.
     */
    public function approve(Request $request, EventSubmission $submission): EventSubmissionResource
    {
        $version = $request->validate(['version' => ['required', 'string', 'size:64']], [], ['version' => 'versi pengajuan'])['version'];

        // The answer keeps the event in memory, because approving a deletion removes it from the database.
        return $this->decided($this->service->approve($request->user(), $submission->event, [$submission->id => $version]));
    }

    /**
     * Reject a submission with a note for the organizer.
     */
    public function reject(Request $request, EventSubmission $submission): EventSubmissionResource
    {
        $note = $request->validate(['admin_note' => ['required', 'string', 'max:1000']], [], ['admin_note' => 'catatan untuk penyelenggara'])['admin_note'];
        $this->service->reject($request->user(), $submission, $note);

        return $this->decided($submission);
    }

    private function decided(EventSubmission $submission): EventSubmissionResource
    {
        $submission->loadMissing('submitter:id,name');
        $submission->event->loadMissing('organizer:id,name');

        return new EventSubmissionResource($submission);
    }
}
