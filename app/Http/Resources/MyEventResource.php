<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An event with the registration, attendance and review of one participant.
 *
 * Load the event with Event::scopeOfParticipant(), so the relations hold only the rows of that participant.
 *
 * @mixin Event
 */
class MyEventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $registration = $this->registrations->first();
        $attendance = $this->attendances->first();
        $registered = $registration?->status === 'registered';

        return [
            'event' => new EventResource($this->resource),
            // Null for someone who came without registering.
            'registration_status' => $registration?->status,
            'registered_at' => $registered ? $registration->created_at->toAtomString() : null,
            'waitlist_number' => $registration?->status === 'waitlisted' ? (int) $registration->waitlist_number : null,
            'online_url' => $registered && $this->cancelled_at === null ? $this->online_url : null,
            'attended_at' => $attendance?->attended_at->toAtomString(),
            'review' => $attendance?->review === null ? null : new ReviewResource($attendance->review),
        ];
    }
}
