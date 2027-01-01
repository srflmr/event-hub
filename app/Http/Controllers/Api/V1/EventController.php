<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\EventListRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EventController extends ApiController
{
    /**
     * List the approved events, with the same search, filters and sort order as the website.
     */
    public function index(EventListRequest $request): AnonymousResourceCollection
    {
        return EventResource::collection($request->events()->with(Event::AUDIENCE_RELATIONS)->paginate($this->perPage($request))->withQueryString());
    }

    /**
     * Show an approved event.
     */
    public function show(Event $event): EventResource
    {
        return new EventResource($event->load(['organizer:id,name', ...Event::AUDIENCE_RELATIONS])->loadCount(Event::seatCounts()));
    }
}
