<?php

namespace App\Http\Controllers;

use App\Exceptions\ReviewRefused;
use App\Http\Requests\ReviewRequest;
use App\Models\Event;
use App\Models\Registration;
use App\Services\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * Save the participant's review for an event they attended. The name is shown unless they choose to be anonymous.
     */
    public function store(ReviewRequest $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        try {
            $this->service->create($request->user(), $event, $request->review());
        } catch (ReviewRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    }

    /**
     * Change the participant's own review.
     */
    public function update(ReviewRequest $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        try {
            $this->service->update($request->user(), $event, $request->review());
        } catch (ReviewRefused $e) {
            return redirect()->route('events.show', $event)->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Perubahan disimpan.');
    }

    /**
     * Delete the participant's own review.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        try {
            $this->service->delete($request->user(), $event);
        } catch (ReviewRefused $e) {
            return redirect()->route('events.show', $event)->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Ulasan dihapus.');
    }
}
