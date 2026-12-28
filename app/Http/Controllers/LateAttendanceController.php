<?php

namespace App\Http\Controllers;

use App\Exceptions\AttendanceRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class LateAttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $service) {}

    /**
     * Show the late attendance form, or the status once it was sent.
     */
    public function show(Request $request, Event $event): View|RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $registration = $event->registrations()->whereBelongsTo($request->user())->with('lateAttendanceSubmission')->first();
        $submission = $registration?->lateAttendanceSubmission;

        if ($submission === null) {
            try {
                $this->service->ensureLateAllowed($event, $registration);
            } catch (AttendanceRefused $e) {
                return redirect()->route('events.show', $event)->with('error', $e->getMessage());
            }
        }

        return view('late-attendance.show', [
            'event' => $event,
            'submission' => $submission,
            'attended' => $registration->findAttendance() !== null,
        ]);
    }

    /**
     * Save the proof and send it to the organizer.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $request->validate([
            'proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [], ['proof' => 'bukti kehadiran']);

        // The private disk has no public URL. Managers open the proof through a controller.
        $path = $request->file('proof')->store('attendance-proofs', 'local');

        try {
            $this->service->submitLate($request->user(), $event, $path);
        } catch (Throwable $e) {
            // Keep storage and database in step: a refused or failed submission leaves no orphan proof.
            Storage::disk('local')->delete($path);

            if ($e instanceof AttendanceRefused) {
                return redirect()->route('events.show', $event)->with('error', $e->getMessage());
            }

            throw $e;
        }

        return redirect()->route('events.late-attendance.show', $event)->with('success', 'Kehadiran susulan diajukan.');
    }
}
