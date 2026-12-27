<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MyEventController extends Controller
{
    /**
     * Show the participant's registrations (Kegiatan saya): current events in
     * the Terdaftar tab, finished and cancelled events in the Riwayat tab.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Registration::class);

        $user = $request->user();
        $tab = match ($request->query('tab')) {
            'riwayat' => 'riwayat',
            default => 'terdaftar',
        };
        $direction = $tab === 'riwayat' ? 'desc' : 'asc';

        $registrations = $this->registrations($user, $tab)
            ->withAttendedAt()
            // Only the key of the review, to know whether one exists without reading its rating or comment.
            ->addSelect(['review_id' => Review::select('id')->whereColumn('reviews.attendance_id', 'attendances.id')])
            ->with('event.organizer:id,name')
            ->orderBy('events.starts_at', $direction)
            ->orderBy('registrations.id', $direction)
            ->paginate(15)
            ->withQueryString();

        return view('registrations.index', [
            'tab' => $tab,
            'registrations' => $registrations,
            'counts' => [
                'terdaftar' => $this->registrations($user, 'terdaftar')->count(),
                'riwayat' => $this->registrations($user, 'riwayat')->count(),
            ],
        ]);
    }

    /**
     * Get the user's accepted registrations of one tab, joined with their events.
     *
     * @return Builder<Registration>
     */
    private function registrations(User $user, string $tab): Builder
    {
        $now = now();

        return Registration::query()
            ->join('events', 'events.id', '=', 'registrations.event_id')
            ->where('registrations.user_id', $user->id)
            ->where('registrations.status', 'registered')
            ->when(
                $tab === 'riwayat',
                fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereNotNull('events.cancelled_at')
                    ->orWhere('events.ends_at', '<=', $now)),
                fn (Builder $query) => $query
                    ->whereNull('events.cancelled_at')
                    ->where('events.ends_at', '>', $now),
            );
    }
}
