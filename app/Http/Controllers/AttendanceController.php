<?php

namespace App\Http\Controllers;

use App\Exceptions\AttendanceRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $service) {}

    /**
     * Record the participant's attendance with the code read out by the organizer.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $validated = $request->validate(
            ['code' => ['required', 'string', 'max:20']],
            [],
            ['code' => 'kode hadir'],
        );

        $registration = $event->registrations()->whereBelongsTo($request->user())->first();

        if ($registration === null) {
            return back()->with('error', 'Anda belum terdaftar di kegiatan ini.');
        }

        Gate::authorize('attend', $registration);

        try {
            $this->service->recordWithCode($request->user(), $event, $validated['code']);
        } catch (AttendanceRefused $e) {
            if ($e->reason === 'wrong_code') {
                return back()->withErrors(['code' => $e->getMessage()])->withInput();
            }

            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Kehadiran Anda tercatat.');
    }
}
