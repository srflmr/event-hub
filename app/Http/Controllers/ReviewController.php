<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Support\IndonesianDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    /**
     * Save the participant's anonymous review for an event they attended.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $validated = $request->validate(
            [
                'rating' => ['required', 'integer', 'between:1,5'],
                'comment' => ['nullable', 'string', 'max:1000'],
            ],
            [],
            ['rating' => 'rating', 'comment' => 'komentar'],
        );

        $registration = $event->registrations()
            ->whereBelongsTo($request->user())
            ->where('status', 'registered')
            ->first();

        if ($registration === null) {
            return back()->with('error', 'Anda belum terdaftar di kegiatan ini.');
        }

        Gate::authorize('create', [Review::class, $registration]);

        if ($event->cancelled_at !== null) {
            return back()->with('error', 'Kegiatan ini dibatalkan oleh penyelenggara.');
        }

        $attendance = $registration->findAttendance();

        if ($attendance === null) {
            return back()->with('error', 'Ulasan hanya bisa dikirim oleh peserta yang tercatat hadir.');
        }

        if ($event->reviewPeriodNotStarted()) {
            return back()->with('error', 'Ulasan bisa dikirim mulai '.IndonesianDate::longWithTime($event->review_opens_at).'.');
        }

        if ($event->reviewPeriodEnded()) {
            return back()->with('error', 'Masa ulasan sudah berakhir.');
        }

        if ($attendance->review()->exists()) {
            return back()->with('error', 'Anda sudah mengirim ulasan untuk kegiatan ini.');
        }

        // The unique index on attendance_id stops a second review sent at the same moment.
        try {
            $attendance->review()->create([
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
                // The form promises anonymity until it offers a choice.
                'is_anonymous' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Anda sudah mengirim ulasan untuk kegiatan ini.');
        }

        return redirect()->route('events.show', $event)->with('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    }
}
