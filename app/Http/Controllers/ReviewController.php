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
     * Save the participant's review for an event they attended. The name is shown unless they choose to be anonymous.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $validated = $request->validate(
            [
                'rating' => ['required', 'integer', 'between:1,5'],
                'comment' => ['nullable', 'string', 'max:1000'],
                'is_anonymous' => ['boolean'],
            ],
            [],
            ['rating' => 'rating', 'comment' => 'komentar', 'is_anonymous' => 'pilihan anonim'],
        );

        if ($event->cancelled_at !== null) {
            return back()->with('error', 'Kegiatan ini dibatalkan oleh penyelenggara.');
        }

        // Only the attendance of the user, with or without a registration.
        $attendance = $event->attendances()->whereBelongsTo($request->user())->first();

        if ($attendance === null) {
            return back()->with('error', 'Ulasan hanya bisa dikirim oleh peserta yang tercatat hadir.');
        }

        Gate::authorize('create', [Review::class, $attendance]);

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
                'is_anonymous' => $request->boolean('is_anonymous'),
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->with('error', 'Anda sudah mengirim ulasan untuk kegiatan ini.');
        }

        return redirect()->route('events.show', $event)->with('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    }
}
