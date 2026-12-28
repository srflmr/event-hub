<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Review;
use App\Services\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    /**
     * Show the Ulasan tab of Kelola kegiatan: the rating summary and the reviews.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('viewReviews', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin');

        $distribution = $event->ratingDistribution();
        $reviews = Review::forManagers($event)->paginate(15)->withQueryString();

        return view('manage.reviews.index', compact('event', 'notice', 'distribution', 'reviews'));
    }

    /**
     * Delete a review permanently. It no longer counts in the average rating.
     */
    public function destroy(Request $request, Event $event, Review $review): RedirectResponse
    {
        Gate::authorize('delete', [$review, $event]);

        $this->reviews->moderate($request->user(), $event, $review);

        return redirect()
            ->route('manage.events.reviews', $event)
            ->with('success', 'Ulasan dihapus.');
    }
}
