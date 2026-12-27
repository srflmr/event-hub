<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Registration;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private readonly AuditLogService $audit) {}

    /**
     * Show the Kehadiran tab of Kelola kegiatan.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('manageAttendance', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin');
        $attendees = $event->registrations()
            ->withAttendedAt()
            ->where('registrations.status', 'registered')
            ->whereNotNull('attendances.attended_at')
            ->with('user:id,name,role,participant_type')
            ->orderBy('attendances.attended_at')
            ->orderBy('attendances.id')
            ->paginate(15)
            ->withQueryString();

        return view('manage.attendance.index', compact('event', 'notice', 'attendees'));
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
     * Cancel a recorded attendance so the participant can enter the code again.
     */
    public function destroy(Request $request, Event $event, Registration $registration): RedirectResponse
    {
        Gate::authorize('cancelAttendance', $event);

        $attendance = $registration->status === 'registered' ? $registration->findAttendance() : null;

        if ($attendance === null) {
            return back()->with('error', 'Peserta ini belum tercatat hadir.');
        }

        DB::transaction(function () use ($request, $attendance): void {
            $attendance->delete();
            $this->audit->record($request->user(), 'attendance.deleted', $attendance, [
                'event_id' => $attendance->event_id,
                'user_id' => $attendance->user_id,
                'source' => $attendance->source,
                'attended_at' => $attendance->attended_at->toDateTimeString(),
            ]);
        });

        return redirect()
            ->route('manage.events.attendance', $event)
            ->with('success', 'Tanda hadir dibatalkan.');
    }
}
