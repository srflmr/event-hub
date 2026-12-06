<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\WalkInAttendee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EventController extends Controller
{
    /**
     * Show the organizer's events with a summary, search and a status filter.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Event::class);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['upcoming', 'ongoing', 'finished', 'cancelled'])],
        ], [], ['search' => 'cari', 'status' => 'status']);

        $user = $request->user();
        $owned = Event::query()->select('id')->where('user_id', $user->id);
        $averageRating = Review::whereHas('registration', fn ($query) => $query->whereIn('event_id', $owned))->avg('rating');

        $summary = [
            'events' => Event::where('user_id', $user->id)->count(),
            'registered' => Registration::whereIn('event_id', $owned)->where('status', 'registered')->count(),
            'attended' => Registration::whereIn('event_id', $owned)->whereNotNull('attended_at')->count()
                + WalkInAttendee::whereIn('event_id', $owned)->count(),
            'rating' => Event::formatRating($averageRating === null ? null : (float) $averageRating),
        ];

        $now = now();

        $events = Event::query()
            ->where('user_id', $user->id)
            ->withSummary()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('title', 'like', "%{$search}%"))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->status($status))
            // Events that have not ended come first, soonest first; ended events follow, newest first.
            ->orderByRaw('ends_at <= ?', [$now])
            ->orderByRaw('CASE WHEN ends_at > ? THEN starts_at END ASC', [$now])
            ->orderByDesc('starts_at')
            ->paginate(15)
            ->withQueryString();

        return view('manage.events.index', [
            'events' => $events,
            'filters' => $filters,
            'summary' => $summary,
            'activeFilterCount' => count(array_filter($filters, fn ($value) => $value !== null && $value !== '')),
        ]);
    }

    /**
     * Show the Ringkasan tab of Kelola kegiatan.
     */
    public function show(Event $event): View
    {
        Gate::authorize('view', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);

        return view('manage.events.show', ['event' => $event]);
    }
}
