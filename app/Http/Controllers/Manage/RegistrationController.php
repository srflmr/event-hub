<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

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
}
