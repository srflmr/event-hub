<?php

namespace App\Http\Controllers\Manage;

use App\Exceptions\AttendanceRefused;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LateAttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $service) {}

    /**
     * Show the Kehadiran susulan tab of Kelola kegiatan, submissions that wait first.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('manageAttendance', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);

        return view('manage.late-attendance.index', [
            'event' => $event,
            'notice' => $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin'),
            'submissions' => $event->lateAttendanceSubmissions()
                ->with('registration.user:id,name')
                ->orderByRaw("late_attendance_submissions.status = 'pending' desc")
                ->latest('late_attendance_submissions.id')
                ->paginate(15),
        ]);
    }

    /**
     * Show the proof image to the managers of the event.
     */
    public function proof(Event $event, LateAttendanceSubmission $lateAttendanceSubmission): StreamedResponse
    {
        Gate::authorize('manageAttendance', $event);
        abort_unless(Storage::disk('local')->exists($lateAttendanceSubmission->proof_path), 404);

        return Storage::disk('local')->response($lateAttendanceSubmission->proof_path, headers: [
            // The file came from a user, so the browser must not guess another type, and shared computers keep no copy.
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Approve a submission, which records the participant as present.
     */
    public function approve(Request $request, Event $event, LateAttendanceSubmission $lateAttendanceSubmission): RedirectResponse
    {
        Gate::authorize('changeAttendance', $event);

        try {
            $this->service->approveLate($request->user(), $event, $lateAttendanceSubmission);
        } catch (AttendanceRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->decided($event, $lateAttendanceSubmission, 'disetujui');
    }

    /**
     * Reject a submission, with a note for the participant or without one.
     */
    public function reject(Request $request, Event $event, LateAttendanceSubmission $lateAttendanceSubmission): RedirectResponse
    {
        Gate::authorize('changeAttendance', $event);

        $validated = $request->validate([
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ], [], ['decision_note' => 'catatan untuk peserta']);

        try {
            $this->service->rejectLate($request->user(), $event, $lateAttendanceSubmission, $validated['decision_note'] ?? null);
        } catch (AttendanceRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->decided($event, $lateAttendanceSubmission, 'ditolak');
    }

    private function decided(Event $event, LateAttendanceSubmission $submission, string $result): RedirectResponse
    {
        return redirect()
            ->route('manage.events.late-attendance', $event)
            ->with('success', 'Kehadiran susulan '.$submission->registration->user->name.' '.$result.'.');
    }
}
