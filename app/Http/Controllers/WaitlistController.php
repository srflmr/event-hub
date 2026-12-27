<?php

namespace App\Http\Controllers;

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Services\RegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WaitlistController extends Controller
{
    public function __construct(private readonly RegistrationService $service) {}

    /**
     * Put the participant at the end of the waitlist.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        try {
            $registration = $this->service->joinWaitlist($request->user(), $event, $request->boolean('confirm_conflict'));
        } catch (RegistrationRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', $registration->status === 'waitlisted'
            ? 'Anda berada di antrean nomor '.$registration->waitlistNumber().'.'
            : 'Anda terdaftar. Kegiatan ini ada di Kegiatan saya.');
    }

    /**
     * Take the participant out of the waitlist.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        try {
            // Only looks at the rows of the user, so nobody can take someone else out.
            $this->service->leaveWaitlist($request->user(), $event);
        } catch (RegistrationRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Anda meninggalkan antrean.');
    }
}
