<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Review;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the Ulasan tab of Kelola kegiatan: the rating summary and the reviews.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('viewReviews', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin');

        $eventReviews = fn () => Review::whereIn('attendance_id', $event->attendances()->select('id'));

        $counts = $eventReviews()
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        $distribution = collect([5, 4, 3, 2, 1])
            ->mapWithKeys(fn (int $rating) => [$rating => (int) ($counts[$rating] ?? 0)]);

        $reviews = $eventReviews()
            ->select(['id', 'rating', 'comment', 'is_anonymous', 'created_at'])
            // The database leaves out the name of an anonymous reviewer, so the page never holds it.
            ->addSelect(['reviewer_name' => User::select('users.name')
                ->join('attendances', 'attendances.user_id', '=', 'users.id')
                ->whereColumn('attendances.id', 'reviews.attendance_id')
                ->where('reviews.is_anonymous', false),
            ])
            ->latest()
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('manage.reviews.index', compact('event', 'notice', 'distribution', 'reviews'));
    }

    /**
     * Delete a review permanently. It no longer counts in the average rating.
     */
    public function destroy(Request $request, Event $event, Review $review): RedirectResponse
    {
        Gate::authorize('delete', [$review, $event]);

        DB::transaction(function () use ($request, $event, $review): void {
            $review->delete();
            // The log says which event it was, never what the review said or who wrote it.
            $this->audit->record($request->user(), 'review.deleted', $review, ['event_id' => $event->id]);
        });

        return redirect()
            ->route('manage.events.reviews', $event)
            ->with('success', 'Ulasan dihapus.');
    }
}
