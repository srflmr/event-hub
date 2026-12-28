<?php

namespace App\Http\Controllers\Manage;

use App\Exceptions\AttendanceRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\WalkInRequest;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Services\AttendanceService;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /** Registered participants found by one search. More would need a page of their own. */
    private const int SEARCH_LIMIT = 10;

    public function __construct(
        private readonly AuditLogService $audit,
        private readonly AttendanceService $attendance,
    ) {}

    /**
     * Show the Kehadiran tab of Kelola kegiatan.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('manageAttendance', $event);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ], [], ['search' => 'nama atau email']);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin');
        $attendees = $event->attendances()
            ->select('attendances.*')
            ->withIsRegistered()
            // Only whether a review exists. Its rating and text stay out of this page.
            // Only an admin is told who wrote a review, because it can be an anonymous one.
            ->when($request->user()->role === 'admin', fn (Builder $query) => $query->withExists('review'))
            ->with(['user:id,name,email,role,participant_type', 'recorder:id,name'])
            ->latest('attended_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('manage.attendance.index', [
            'event' => $event,
            'notice' => $notice,
            'attendees' => $attendees,
            'search' => $filters['search'] ?? null,
            'results' => $this->searchRegistered($event, $filters['search'] ?? null),
        ]);
    }

    /**
     * Record a registered participant as present.
     */
    public function store(Request $request, Event $event, Registration $registration): RedirectResponse
    {
        Gate::authorize('changeAttendance', $event);

        try {
            $this->attendance->recordRegistered($request->user(), $event, $registration);
        } catch (AttendanceRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->toRecordForm($event, ['search' => $request->query('search')])
            ->with('recorded', 'Kehadiran '.$registration->user->name.' tercatat.');
    }

    /**
     * Add someone who came without registering.
     */
    public function storeWalkIn(WalkInRequest $request, Event $event): RedirectResponse
    {
        $data = $request->walkIn();

        try {
            $attendance = $this->attendance->addWalkIn($request->user(), $event, $data);
        } catch (AttendanceRefused $e) {
            // Someone who registered is recorded from the search, so show them there.
            $query = $e->reason === 'registered' ? ['search' => $data['email']] : [];

            return $this->toRecordForm($event, $query)->withErrors(['email' => $e->getMessage()])->withInput();
        }

        return $this->toRecordForm($event)->with('recorded', $attendance->attendee_name.' ditambahkan ke daftar hadir.');
    }

    /**
     * Create or replace the event's attendance code.
     */
    public function regenerateCode(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('regenerateAttendanceCode', $event);

        $hadCode = $event->attendance_code !== null;

        do {
            $code = Event::generateAttendanceCode();
        } while ($code === $event->attendance_code);

        DB::transaction(function () use ($request, $event, $code, $hadCode): void {
            $event->forceFill(['attendance_code' => $code])->save();
            // The code itself stays out of the log.
            $this->audit->record($request->user(), $hadCode ? 'event.attendance_code_replaced' : 'event.attendance_code_created', $event);
        });

        return redirect()
            ->route('manage.events.attendance', $event)
            ->with('success', $hadCode ? 'Kode hadir baru dibuat.' : 'Kode hadir dibuat.');
    }

    /**
     * Cancel a recorded attendance, or remove someone who came without registering.
     */
    public function destroy(Request $request, Event $event, Attendance $attendance): RedirectResponse
    {
        Gate::authorize('changeAttendance', $event);

        $registered = $event->attendances()->registered()->whereKey($attendance->id)->exists();

        try {
            $this->attendance->cancel($request->user(), $event, $attendance);
        } catch (AttendanceRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('manage.events.attendance', $event)
            ->with('success', $registered
                ? 'Kehadiran '.$attendance->attendee_name.' dibatalkan.'
                : $attendance->attendee_name.' dihapus dari daftar hadir.');
    }

    /**
     * Find registered participants by name or email, and whether each is already present.
     *
     * @return Collection<int, Registration>
     */
    private function searchRegistered(Event $event, ?string $search): Collection
    {
        if ($search === null) {
            return new Collection;
        }

        return $event->registrations()
            ->withAttendedAt()
            ->where('registrations.status', 'registered')
            ->whereHas('user', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")))
            ->with('user:id,name,email')
            ->join('users', 'users.id', '=', 'registrations.user_id')
            ->orderBy('users.name')
            ->orderBy('registrations.id')
            // One more than shown, to know whether there are others.
            ->limit(self::SEARCH_LIMIT + 1)
            ->get();
    }

    /**
     * Go back to the Catat kehadiran card, below the attendance code.
     *
     * @param  array<string, mixed>  $query
     */
    private function toRecordForm(Event $event, array $query = []): RedirectResponse
    {
        return redirect()->to(route('manage.events.attendance', [$event, ...$query]).'#record-attendance');
    }
}
