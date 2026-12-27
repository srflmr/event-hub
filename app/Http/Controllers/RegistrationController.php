<?php

namespace App\Http\Controllers;

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RegistrationController extends Controller
{
    public function __construct(private readonly RegistrationService $service) {}

    /**
     * Register the participant for the event.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        try {
            $this->service->register($request->user(), $event, $request->boolean('confirm_conflict'));
        } catch (RegistrationRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)
            ->with('success', 'Anda terdaftar. Kegiatan ini ada di Kegiatan saya.');
    }

    /**
     * Cancel the participant's own registration for the event.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        $registration = $event->registrations()->whereBelongsTo($request->user())->first();

        if ($registration === null) {
            return back()->with('error', 'Anda belum terdaftar di kegiatan ini.');
        }

        Gate::authorize('delete', $registration);

        try {
            $this->service->cancel($request->user(), $event);
        } catch (RegistrationRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Pendaftaran dibatalkan.');
    }
}
