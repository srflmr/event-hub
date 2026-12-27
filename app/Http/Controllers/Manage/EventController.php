<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventRequest;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventPublished;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class EventController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the events with a summary, search and filters: the events of one
     * organizer (Kegiatan yang dikelola), or every event for admins (Semua kegiatan).
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Event::class);

        $user = $request->user();
        $all = $user->role === 'admin';
        $owner = $all ? null : $this->organizerFor($request);

        $rules = [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['upcoming', 'ongoing', 'finished', 'cancelled'])],
        ];
        $attributes = ['search' => 'cari', 'status' => 'status'];

        if ($all) {
            $rules['organizer'] = ['nullable', 'integer', Rule::exists('users', 'id')];
            $rules['category'] = ['nullable', Rule::in(['seminar', 'workshop', 'competition', 'other'])];
            $attributes += ['organizer' => 'penyelenggara', 'category' => 'kategori'];
        }

        $filters = $request->validate($rules, [], $attributes);

        $eventIds = Event::query()->select('id')->when($owner, fn ($query) => $query->whereBelongsTo($owner, 'organizer'));
        $averageRating = Review::whereHas('attendance', fn ($query) => $query->whereIn('event_id', $eventIds))->avg('rating');

        $summary = [
            'events' => Event::whereIn('id', $eventIds)->count(),
            'registered' => Registration::whereIn('event_id', $eventIds)->where('status', 'registered')->count(),
            'attended' => Attendance::whereIn('event_id', $eventIds)->count(),
            'rating' => Event::formatRating($averageRating === null ? null : (float) $averageRating),
        ];

        if ($all) {
            $summary['upcoming'] = Event::whereIn('id', $eventIds)->status('upcoming')->count();
        }

        $now = now();

        $events = Event::query()
            ->when($owner, fn ($query) => $query->whereBelongsTo($owner, 'organizer'))
            ->when($all, fn ($query) => $query->with('organizer:id,name'))
            ->withSummary()
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('title', 'like', "%{$search}%"))
            ->when($filters['organizer'] ?? null, fn ($query, string $organizer) => $query->where('organizer_id', $organizer))
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->status($status))
            // Events that have not ended come first, soonest first; ended events follow, newest first.
            ->orderByRaw('ends_at <= ?', [$now])
            ->orderByRaw('CASE WHEN ends_at > ? THEN starts_at END ASC', [$now])
            ->orderByDesc('starts_at')
            ->paginate(15)
            ->withQueryString();

        return view('manage.events.index', [
            'all' => $all,
            'owner' => $owner,
            'teams' => $user->activeTeams,
            'events' => $events,
            'filters' => $filters,
            'summary' => $summary,
            // Only accounts that own an event, so every option returns results.
            'organizers' => $all ? User::query()->whereHas('events')->orderBy('name')->get(['id', 'name']) : collect(),
            'activeFilterCount' => count(array_filter($filters, fn ($value) => $value !== null && $value !== '')),
        ]);
    }

    /**
     * Show the form that creates an event.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', Event::class);

        return view('manage.events.form', [
            'event' => new Event(['format' => 'offline', 'audience' => 'public', 'review_period_days' => 7]),
            'owner' => $this->organizerFor($request),
            'minQuota' => 1,
        ]);
    }

    /**
     * Save a new event and tell eligible participants about it.
     */
    public function store(EventRequest $request): RedirectResponse
    {
        Gate::authorize('create', Event::class);

        $organizer = $this->organizerFor($request);
        $path = $request->file('poster')?->store('posters', 'public');

        try {
            $event = new Event([...$request->eventData(), 'poster' => $path]);
            $event->organizer()->associate($organizer);
            // Every event is approved right away until admin approval is built.
            $event->approved_at = now();

            DB::transaction(function () use ($request, $event): void {
                $event->save();
                $this->audit->record($request->user(), 'event.created', $event, ['title' => $event->title]);
            });
        } catch (Throwable $e) {
            // Keep storage and database in step: a failed save leaves no orphan poster.
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }

            report($e);

            return back()->withInput()->with('error', 'Kegiatan gagal disimpan. Coba lagi.');
        }

        User::query()->eligibleFor($event)->chunkById(200, fn ($users) => Notification::send($users, new EventPublished($event)));

        return redirect()->route('manage.events.show', $event)->with('success', 'Kegiatan disimpan.');
    }

    /**
     * Show the Ringkasan tab of Kelola kegiatan.
     */
    public function show(Event $event): View
    {
        Gate::authorize('view', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);

        return view('manage.events.show', [
            'event' => $event,
            'notice' => $event->managementNotice($event->registered_count + $event->waitlisted_count > 0),
        ]);
    }

    /**
     * Open the Kelola kegiatan section picked on a phone when JavaScript does not run.
     */
    public function section(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('view', $event);

        $validated = $request->validate([
            'section' => ['required', Rule::in(['summary', 'registrations', 'attendance', 'reviews'])],
        ]);

        return redirect()->route(match ($validated['section']) {
            'summary' => 'manage.events.show',
            'registrations' => 'manage.events.registrations',
            'attendance' => 'manage.events.attendance',
            'reviews' => 'manage.events.reviews',
        }, $event);
    }

    /**
     * Show the form that edits an event.
     */
    public function edit(Event $event): View
    {
        Gate::authorize('update', $event);

        return view('manage.events.form', [
            'event' => $event,
            'minQuota' => max(1, $event->registrations()->where('status', 'registered')->count()),
        ]);
    }

    /**
     * Save the changes to an event and tell its participants when anything changed.
     */
    public function update(EventRequest $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $data = $request->eventData();
        $oldPoster = $event->poster;
        $newPoster = $request->file('poster')?->store('posters', 'public');

        if ($newPoster !== null) {
            $data['poster'] = $newPoster;
        } elseif ($request->boolean('remove_poster')) {
            $data['poster'] = null;
        }

        try {
            DB::transaction(function () use ($request, $event, $data): void {
                $event->update($data);
                $this->audit->recordChanges($request->user(), 'event.updated', $event);
            });
        } catch (Throwable $e) {
            if ($newPoster !== null) {
                Storage::disk('public')->delete($newPoster);
            }

            report($e);

            return back()->withInput()->with('error', 'Kegiatan gagal disimpan. Coba lagi.');
        }

        // The old file goes only after the database no longer points to it.
        if ($oldPoster !== null && array_key_exists('poster', $data)) {
            Storage::disk('public')->delete($oldPoster);
        }

        if ($event->wasChanged()) {
            $this->notifyRegistrants($event, cancelled: false);
        }

        return redirect()->route('manage.events.show', $event)->with('success', 'Kegiatan disimpan.');
    }

    /**
     * Cancel an event and tell its participants.
     */
    public function cancel(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        DB::transaction(function () use ($request, $event): void {
            $event->forceFill(['cancelled_at' => now()])->save();
            $this->audit->record($request->user(), 'event.cancelled', $event, ['title' => $event->title]);
        });

        $this->notifyRegistrants($event, cancelled: true);

        return redirect()->route('manage.events.show', $event)->with('success', 'Kegiatan dibatalkan.');
    }

    /**
     * Delete an event that nobody registered for, with its poster.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $poster = $event->poster;

        DB::transaction(function () use ($request, $event): void {
            $event->delete();
            $this->audit->record($request->user(), 'event.deleted', $event, ['title' => $event->title, 'organizer_id' => $event->organizer_id]);
        });

        if ($poster !== null) {
            Storage::disk('public')->delete($poster);
        }

        return redirect()
            ->to($request->user()->can('viewAny', Event::class) ? route('manage.events.index', $request->user()->eventListParameters($event)) : route('home'))
            ->with('success', 'Kegiatan dihapus.');
    }

    /**
     * Get the account whose events are shown or created: the user's own, or for
     * a team member the organizer from the request, with the first team as default.
     */
    private function organizerFor(Request $request): User
    {
        $user = $request->user();

        if ($user->role !== 'participant') {
            return $user;
        }

        $organizer = $request->filled('organizer')
            ? $user->activeTeams->firstWhere('id', $request->integer('organizer'))
            : $user->activeTeams->first();

        // A team the user is not in, or no longer in.
        abort_if($organizer === null, 403);

        return $organizer;
    }

    /**
     * Tell registered and waitlisted participants that the event changed or was cancelled.
     */
    private function notifyRegistrants(Event $event, bool $cancelled): void
    {
        User::query()
            ->whereIn('id', $event->registrations()->select('user_id'))
            ->chunkById(200, fn ($users) => Notification::send($users, new EventChanged($event, $cancelled)));
    }
}
