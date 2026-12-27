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

        $registrations = $event->registrations()
            ->withWaitlistNumber()
            // participant_type_label also reads the role.
            ->with('user:id,name,email,nim,role,participant_type')
            ->when($filters['search'] ?? null, function ($query, string $search) {
                // Grouped so the OR never escapes the link between registration and user.
                $query->whereHas('user', fn ($query) => $query->where(fn ($query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('nim', 'like', "%{$search}%")));
            })
            // The enum lists registered before waitlisted.
            ->orderBy('status')
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('manage.registrations.index', compact('event', 'notice', 'registrations', 'filters'));
    }
}
