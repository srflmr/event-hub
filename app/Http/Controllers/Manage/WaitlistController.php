<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WaitlistController extends Controller
{
    public function __construct(private readonly RegistrationService $service) {}

    /**
     * Let participants join the waitlist of the event.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('manageWaitlist', $event);

        $this->service->openWaitlist($request->user(), $event);

        return redirect()->route('manage.events.show', $event)->with('success', 'Antrean diaktifkan.');
    }

    /**
     * Stop the waitlist: close it for new people or also remove everyone in it.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('manageWaitlist', $event);

        $validated = $request->validate([
            'people' => ['nullable', Rule::in(['keep', 'remove'])],
        ], [], ['people' => 'antrean']);

        $status = $this->service->stopWaitlist($request->user(), $event, $validated['people'] ?? null);

        return redirect()->route('manage.events.show', $event)
            ->with('success', $status === 'closed' ? 'Antrean ditutup.' : 'Antrean dinonaktifkan.');
    }
}
