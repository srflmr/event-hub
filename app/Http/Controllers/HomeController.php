<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Show the event list (Beranda) with search, filters, sort and pagination.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(['seminar', 'workshop', 'competition', 'other'])],
            'format' => ['nullable', Rule::in(['offline', 'online', 'hybrid'])],
            'time' => ['nullable', Rule::in(['upcoming', 'ongoing', 'finished'])],
            'audience' => ['nullable', Rule::in(['public', 'campus', 'students'])],
            'sort' => ['nullable', Rule::in(['nearest', 'farthest', 'newest'])],
        ], [], [
            'search' => 'kata kunci',
            'category' => 'kategori',
            'format' => 'bentuk kegiatan',
            'time' => 'waktu',
            'audience' => 'Terbuka untuk',
            'sort' => 'urutan',
        ]);

        $time = $filters['time'] ?? 'upcoming';
        $sort = $filters['sort'] ?? 'nearest';
        // "Nearest to today" means the soonest start for coming events and
        // the latest start for finished ones.
        $nearestDirection = $time === 'finished' ? 'desc' : 'asc';

        $query = Event::query()
            ->select([
                'id', 'organizer_id', 'title', 'category', 'poster', 'format', 'location',
                'starts_at', 'ends_at', 'registration_closes_at', 'quota', 'approved_at', 'cancelled_at',
            ])
            ->with('organizer:id,name')
            ->withCount([
                'registrations as registered_count' => fn (Builder $query) => $query->where('status', 'registered'),
                'registrations as waitlisted_count' => fn (Builder $query) => $query->where('status', 'waitlisted'),
            ])
            ->status($time)
            // One closure keeps the OR conditions from bypassing the other filters.
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query
                    ->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('organizer', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
            ))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['format'] ?? null, fn (Builder $query, string $format) => $query->where('format', $format))
            ->when($filters['audience'] ?? null, fn (Builder $query, string $audience) => $query->where('audience', $audience));

        match ($sort) {
            'newest' => $query->latest(),
            'nearest' => $query->orderBy('starts_at', $nearestDirection),
            'farthest' => $query->orderBy('starts_at', $nearestDirection === 'asc' ? 'desc' : 'asc'),
        };

        $events = $query->orderBy('id')->paginate(12)->withQueryString();

        $activeFilterCount = count(array_filter([
            $filters['category'] ?? null,
            $filters['format'] ?? null,
            $filters['audience'] ?? null,
            $time !== 'upcoming' ? $time : null,
            $sort !== 'nearest' ? $sort : null,
        ]));

        return view('home', [
            'events' => $events,
            'filters' => $filters,
            'time' => $time,
            'sort' => $sort,
            'activeFilterCount' => $activeFilterCount,
        ]);
    }
}
