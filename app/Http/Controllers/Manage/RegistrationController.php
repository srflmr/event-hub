<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\AuditLogService;
use App\Support\RegistrantCsv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RegistrationController extends Controller
{
    /**
     * Show the Pendaftar tab of Kelola kegiatan: the registered participants, then the waitlist, with one search.
     */
    public function index(Request $request, Event $event): View
    {
        Gate::authorize('view', $event);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ], [], ['search' => 'cari']);

        $event = Event::withSummary()->with('organizer')->findOrFail($event->id);
        $notice = $event->managementNotice($event->registered_count + $event->waitlisted_count > 0, $request->user()->role === 'admin');

        $registrations = $event->registrations()->forManagers($filters['search'] ?? null)->paginate(15)->withQueryString();

        return view('manage.registrations.index', compact('event', 'notice', 'registrations', 'filters'));
    }

    /**
     * Download every registered participant as CSV, without the waitlist. Each download is in the audit log.
     */
    public function export(Request $request, Event $event, AuditLogService $audit): StreamedResponse
    {
        Gate::authorize('view', $event);

        // An event has at most 1,000 seats, so the list fits in memory.
        $registrations = $event->registrations()
            ->withAttendedAt()
            ->with('user.studyProgram:id,name')
            ->where('registrations.status', 'registered')
            ->orderBy('registrations.created_at')
            ->orderBy('registrations.id')
            ->get();

        $audit->record($request->user(), 'event.registrants_exported', $event, ['rows' => $registrations->count()]);

        return response()->streamDownload(
            fn () => RegistrantCsv::write($registrations, fopen('php://output', 'w')),
            'pendaftar-'.Str::slug($event->title).'-'.now()->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private'],
        );
    }
}
