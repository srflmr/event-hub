<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\RegistrationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class EventController extends Controller
{
    /**
     * Show the public detail page of an event.
     *
     * Anyone can see approved events without logging in. For everyone but
     * its managers, an event that was not approved does not exist yet.
     */
    public function show(Request $request, Event $event, RegistrationService $service): View
    {
        abort_unless(Gate::allows('visit', $event), 404);

        $event->load('organizer:id,name')->loadCount(Event::seatCounts());

        return view('events.show', [
            'event' => $event,
            'action' => $service->actionFor($request->user(), $event),
            // The review form opens in place of the sent review, also without JavaScript.
            'editingReview' => $request->query('review') === 'edit' && ! $event->reviewPeriodEnded(),
        ]);
    }
}
