<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MyEventController extends Controller
{
    /**
     * Show the participant's events (Kegiatan saya): current registrations in
     * the Terdaftar tab, waitlists in the Antrean tab, finished and cancelled
     * events in the Riwayat tab.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Registration::class);

        $user = $request->user();
        $tab = match ($request->query('tab')) {
            'antrean' => 'antrean',
            'riwayat' => 'riwayat',
            default => 'terdaftar',
        };
        $direction = $tab === 'riwayat' ? 'desc' : 'asc';

        $events = $this->events($user, $tab)
            ->select(['events.*', 'registrations.status as registration_status', 'attendances.attended_at'])
            ->when($tab === 'antrean', fn (Builder $query) => $query->addSelect(['waitlist_number' => Registration::waitlistNumberQuery()]))
            // Only the key of the review, to know whether one exists without reading its rating or comment.
            ->addSelect(['review_id' => Review::select('id')->whereColumn('reviews.attendance_id', 'attendances.id')])
            ->addSelect(['late_status' => LateAttendanceSubmission::select('status')->whereColumn('late_attendance_submissions.registration_id', 'registrations.id')])
            ->with('organizer:id,name')
            ->orderBy('events.starts_at', $direction)
            ->orderBy('events.id', $direction)
            ->paginate(15)
            ->withQueryString();

        return view('registrations.index', [
            'tab' => $tab,
            'events' => $events,
            'counts' => [
                'terdaftar' => $this->events($user, 'terdaftar')->count(),
                'antrean' => $this->events($user, 'antrean')->count(),
                'riwayat' => $this->events($user, 'riwayat')->count(),
            ],
        ]);
    }

    /**
     * Get the events of one tab, joined with the user's registration and attendance.
     *
     * The Riwayat tab also has events the user attended without registering.
     *
     * @return Builder<Event>
     */
    private function events(User $user, string $tab): Builder
    {
        $now = now();

        return Event::query()
            ->leftJoin('registrations', fn (JoinClause $join) => $join
                ->on('registrations.event_id', '=', 'events.id')
                ->where('registrations.user_id', $user->id))
            ->leftJoin('attendances', fn (JoinClause $join) => $join
                ->on('attendances.event_id', '=', 'events.id')
                ->where('attendances.user_id', $user->id))
            ->when(
                $tab === 'riwayat',
                fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query
                        ->where('registrations.status', 'registered')
                        ->orWhereNotNull('attendances.id'))
                    ->where(fn (Builder $query) => $query
                        ->whereNotNull('events.cancelled_at')
                        ->orWhere('events.ends_at', '<=', $now)),
                fn (Builder $query) => $query
                    ->where('registrations.status', $tab === 'antrean' ? 'waitlisted' : 'registered')
                    ->whereNull('events.cancelled_at')
                    // A waitlist ends when registration closes, shortly before it is emptied.
                    ->where($tab === 'antrean' ? 'events.registration_closes_at' : 'events.ends_at', '>', $now),
            );
    }
}
