<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReviewController extends Controller
{
    /**
     * Show the Ulasan tab of Kelola kegiatan: the rating summary and the anonymous reviews.
     */
    public function index(Event $event): View
    {
        Gate::authorize('viewReviews', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0);

        // Query reviews by registration id so the reviewer is never joined or loaded.
        $eventReviews = fn () => Review::whereIn('registration_id', $event->registrations()->select('id'));

        $counts = $eventReviews()
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = collect([5, 4, 3, 2, 1])
            ->mapWithKeys(fn (int $rating) => [$rating => (int) ($counts[$rating] ?? 0)]);

        $reviews = $eventReviews()
            ->select(['id', 'rating', 'comment', 'created_at'])
            ->latest()
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('manage.reviews.index', compact('event', 'notice', 'distribution', 'reviews'));
    }

    /**
     * Delete a review permanently. It no longer counts in the average rating.
     */
    public function destroy(Event $event, Review $review): RedirectResponse
    {
        Gate::authorize('delete', $review);

        $review->delete();

        return redirect()
            ->route('manage.events.reviews', $event)
            ->with('success', 'Ulasan dihapus.');
    }
}
