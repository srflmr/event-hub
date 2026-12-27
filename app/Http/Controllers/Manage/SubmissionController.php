<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Services\EventSubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubmissionController extends Controller
{
    public function __construct(private readonly EventSubmissionService $service) {}

    /**
     * Show the Pengajuan tab of Kelola kegiatan, newest first.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('view', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);

        return view('manage.submissions.index', [
            'event' => $event,
            'notice' => $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin'),
            // Every submission gets the loaded event, so its policy and explanation need no extra queries.
            'submissions' => $event->submissions()->with('submitter:id,name')->latest('id')->paginate(15)
                ->through(fn (EventSubmission $submission) => $submission->setRelation('event', $event)),
        ]);
    }

    /**
     * Ask an admin to cancel or delete the event.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        $validated = $request->validate(['type' => ['required', Rule::in(['cancel', 'delete'])]]);

        $this->service->request($request->user(), $event, $validated['type']);

        return redirect()
            ->route('manage.events.show', $event)
            ->with('success', $validated['type'] === 'cancel' ? 'Pembatalan diajukan.' : 'Penghapusan diajukan.');
    }

    /**
     * Take back a submission that was not decided yet.
     */
    public function destroy(Request $request, Event $event, EventSubmission $submission): RedirectResponse
    {
        $this->service->withdraw($request->user(), $submission);

        return redirect()->route('manage.events.submissions', $event)->with('success', 'Pengajuan ditarik.');
    }
}
