<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class EventController extends Controller
{
    /**
     * Show the public detail page of an event.
     *
     * SRS: anyone can see events and their details without logging in, so
     * there is no Policy check here.
     */
    public function show(Event $event): View
    {
        $event->load('organizer:id,name')->loadCount([
            'registrations as registered_count' => fn (Builder $query) => $query->where('status', 'registered'),
            'registrations as waitlisted_count' => fn (Builder $query) => $query->where('status', 'waitlisted'),
        ]);

        return view('events.show', ['event' => $event]);
    }
}
