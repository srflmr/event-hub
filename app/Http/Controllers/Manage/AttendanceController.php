<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * Show the Kehadiran tab of Kelola kegiatan.
     */
    public function index(Event $event): View
    {
        Gate::authorize('manageAttendance', $event);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0);

        return view('manage.attendance.index', compact('event', 'notice'));
    }

    /**
     * Create or replace the event's attendance code.
     */
    public function regenerateCode(Event $event): RedirectResponse
    {
        Gate::authorize('regenerateAttendanceCode', $event);

        $hadCode = $event->attendance_code !== null;

        do {
            $code = Event::generateAttendanceCode();
        } while ($code === $event->attendance_code);

        $event->forceFill(['attendance_code' => $code])->save();

        return redirect()
            ->route('manage.events.attendance', $event)
            ->with('success', $hadCode ? 'Kode hadir baru dibuat.' : 'Kode hadir dibuat.');
    }
}
