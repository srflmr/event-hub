<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\SubmissionRefused;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Services\EventSubmissionService;
use App\Support\SearchTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventSubmissionController extends Controller
{
    public function __construct(private readonly EventSubmissionService $service) {}

    /**
     * Show one row per event with waiting submissions, soonest event first.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', EventSubmission::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::in(['create', 'update', 'cancel', 'delete'])],
            'organizer' => ['nullable', 'integer'],
        ], [], ['search' => 'cari', 'type' => 'jenis', 'organizer' => 'penyelenggara']);

        $events = Event::query()
            ->awaitingDecision()
            ->with(['organizer:id,name', 'submissions' => fn ($query) => $query->where('status', 'pending')->oldest('id')])
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('title', 'like', SearchTerm::contains($search)))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query
                ->whereHas('submissions', fn ($query) => $query->where('status', 'pending')->where('type', $type)))
            ->when($filters['organizer'] ?? null, fn ($query, string $organizer) => $query->where('organizer_id', $organizer))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.event-submissions.index', [
            'events' => $events,
            'filters' => $filters,
            // Only accounts with a waiting event, so every option returns results.
            'organizers' => User::query()->whereHas('events', fn ($query) => $query->awaitingDecision())->orderBy('name')->get(['id', 'name']),
            'activeFilterCount' => count(array_filter($filters, fn ($value) => $value !== null && $value !== '')),
        ]);
    }

    /**
     * Show what waits for a decision in one event.
     */
    public function show(Request $request, Event $event): View|RedirectResponse
    {
        Gate::authorize('viewAny', EventSubmission::class);

        $submissions = $event->starts_at->isFuture()
            ? $event->submissions()->with('submitter:id,name')->where('status', 'pending')->oldest('id')->get()
                ->each(fn (EventSubmission $submission) => $submission->setRelation('event', $event))
            : collect();

        if ($submissions->isEmpty()) {
            // An earlier message explains more than this one.
            $error = $request->session()->get('error', 'Tidak ada pengajuan yang menunggu untuk kegiatan ini.');

            return redirect()->route('admin.event-submissions.index')->with('error', $error);
        }

        return view('admin.event-submissions.show', [
            'event' => $event->load('organizer')->loadCount('attendances'),
            'creation' => $submissions->firstWhere('type', 'create'),
            'endings' => $submissions->whereIn('type', ['cancel', 'delete']),
            'updates' => $submissions->where('type', 'update')->values(),
            'submissions' => $submissions,
        ]);
    }

    /**
     * Approve one submission, or all change submissions at once.
     */
    public function approve(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('viewAny', EventSubmission::class);

        $validated = $request->validate([
            'submissions' => ['required', 'array', 'max:100'],
            'submissions.*' => ['required', 'string', 'size:64'],
        ]);

        try {
            $submission = $this->service->approve($request->user(), $event, $validated['submissions']);
        } catch (SubmissionRefused $e) {
            return redirect()->route('admin.event-submissions.show', $event)->with('error', $e->getMessage());
        }

        return $this->next($event)->with('success', match ($submission->type) {
            'create' => 'Kegiatan disetujui.',
            'update' => 'Perubahan disetujui.',
            'cancel' => 'Pembatalan disetujui.',
            'delete' => 'Penghapusan disetujui.',
        });
    }

    /**
     * Reject one submission with a note for the organizer.
     */
    public function reject(Request $request, Event $event, EventSubmission $submission): RedirectResponse
    {
        Gate::authorize('viewAny', EventSubmission::class);

        $validated = $request->validate(['admin_note' => ['required', 'string', 'max:1000']], [], ['admin_note' => 'catatan untuk penyelenggara']);

        try {
            $this->service->reject($request->user(), $submission, $validated['admin_note']);
        } catch (SubmissionRefused $e) {
            return redirect()->route('admin.event-submissions.show', $event)->with('error', $e->getMessage());
        }

        return $this->next($event)->with('success', 'Pengajuan ditolak.');
    }

    /**
     * Stay on the event while something waits, and return to the list when nothing is left.
     */
    private function next(Event $event): RedirectResponse
    {
        return $event->submissions()->where('status', 'pending')->exists()
            ? redirect()->route('admin.event-submissions.show', $event)
            : redirect()->route('admin.event-submissions.index');
    }
}
