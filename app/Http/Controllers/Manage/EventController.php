<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\EventRequest;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Faculty;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use App\Services\EventSubmissionService;
use App\Support\SearchTerm;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class EventController extends Controller
{
    public function __construct(private readonly EventSubmissionService $submissions) {}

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
            'status' => ['nullable', Rule::in(['pending', 'rejected', 'upcoming', 'ongoing', 'finished', 'cancelled'])],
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

        $events = Event::query()
            ->when($owner, fn ($query) => $query->whereBelongsTo($owner, 'organizer'))
            ->when($all, fn ($query) => $query->with('organizer:id,name'))
            ->withSummary()
            ->with('publicationSubmission')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->where('title', 'like', SearchTerm::contains($search)))
            ->when($filters['organizer'] ?? null, fn ($query, string $organizer) => $query->where('organizer_id', $organizer))
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->status($status))
            ->currentFirst()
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
            'event' => new Event(['format' => 'offline', 'audience' => 'public', 'review_period_days' => 7, 'waitlist_status' => 'off']),
            'owner' => $this->organizerFor($request),
            'registeredCount' => 0,
            'audiences' => array_keys(Event::AUDIENCES),
            'limits' => null,
            'faculties' => Faculty::studyProgramOptions(),
            'waitingChanges' => 0,
        ]);
    }

    /**
     * Save a new event. Events of admins are published, all others wait for an admin.
     */
    public function store(EventRequest $request): RedirectResponse
    {
        Gate::authorize('create', Event::class);

        $organizer = $this->organizerFor($request);
        $path = $request->file('poster')?->store('posters', 'public');

        try {
            $event = new Event([...$request->eventData(), 'poster' => $path]);
            $event->organizer()->associate($organizer);
            $this->submissions->create($request->user(), $event);
        } catch (Throwable $e) {
            // Keep storage and database in step: a failed save leaves no orphan poster.
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }

            report($e);

            return back()->withInput()->with('error', 'Kegiatan gagal disimpan. Coba lagi.');
        }

        return redirect()->route('manage.events.show', $event)
            ->with('success', $event->approved_at === null ? 'Kegiatan diajukan.' : 'Kegiatan disimpan.');
    }

    /**
     * Show the Ringkasan tab of Kelola kegiatan.
     */
    public function show(Request $request, Event $event): View
    {
        Gate::authorize('view', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);

        return view('manage.events.show', [
            'event' => $event,
            'notice' => $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin'),
        ]);
    }

    /**
     * Open the Kelola kegiatan section picked on a phone when JavaScript does not run.
     */
    public function section(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('view', $event);

        $validated = $request->validate([
            'section' => ['required', Rule::in(['summary', 'registrations', 'attendance', 'late-attendance', 'reviews', 'submissions'])],
        ]);

        return redirect()->route(match ($validated['section']) {
            'summary' => 'manage.events.show',
            'registrations' => 'manage.events.registrations',
            'attendance' => 'manage.events.attendance',
            'late-attendance' => 'manage.events.late-attendance',
            'reviews' => 'manage.events.reviews',
            'submissions' => 'manage.events.submissions',
        }, $event);
    }

    /**
     * Show the form that edits an event.
     */
    public function edit(Request $request, Event $event): View
    {
        Gate::authorize('update', $event);

        $occupied = $event->registrations()->exists();

        return view('manage.events.form', [
            'event' => $event,
            'audiences' => $occupied ? $event->widerAudiences() : array_keys(Event::AUDIENCES),
            'limits' => $occupied ? $event->widerLimits() : null,
            'faculties' => Faculty::studyProgramOptions(),
            'registeredCount' => $event->registrations()->where('status', 'registered')->count(),
            // Only a direct change of an admin needs the warning. Organizers see their submissions in the Pengajuan tab.
            'waitingChanges' => $request->user()->role === 'admin'
                ? $event->submissions()->where('type', 'update')->where('status', 'pending')->count()
                : 0,
        ]);
    }

    /**
     * Save the edit form. Changes of an organizer to a published event wait for an admin.
     */
    public function update(EventRequest $request, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);

        $data = $request->eventData();
        $newPoster = $request->file('poster')?->store('posters', 'public');

        if ($newPoster !== null) {
            $data['poster'] = $newPoster;
        } elseif ($request->boolean('remove_poster')) {
            $data['poster'] = null;
        }

        try {
            $result = $this->submissions->save($request->user(), $event, $data);
        } catch (Throwable $e) {
            if ($newPoster !== null) {
                Storage::disk('public')->delete($newPoster);
            }

            if ($e instanceof AuthorizationException || $e instanceof ValidationException) {
                throw $e;
            }

            report($e);

            return back()->withInput()->with('error', 'Kegiatan gagal disimpan. Coba lagi.');
        }

        if ($result === 'unchanged') {
            return back()->with('error', 'Tidak ada isian yang diubah.');
        }

        return redirect()->route('manage.events.show', $event)->with('success', match ($result) {
            'submitted' => 'Perubahan diajukan.',
            'resubmitted' => 'Kegiatan diajukan kembali.',
            default => 'Perubahan disimpan.',
        });
    }

    /**
     * Cancel an event and tell its participants.
     */
    public function cancel(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('cancel', $event);

        $this->submissions->cancelEvent($request->user(), $event);

        return redirect()->route('manage.events.show', $event)->with('success', 'Kegiatan dibatalkan.');
    }

    /**
     * Delete an event that nobody registered for, with its poster.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('delete', $event);

        $this->submissions->deleteEvent($request->user(), $event);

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
}
