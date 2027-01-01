<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An event as everyone may see it. The link of an online event is not part of it.
 *
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->whenHas('description'),
            'category' => $this->category,
            'format' => $this->format,
            'location' => $this->location,
            'audience' => $this->audience,
            'audience_label' => $this->audience_label,
            'requirements' => $this->whenHas('requirements'),
            'contact_name' => $this->whenHas('contact_name'),
            'contact_phone' => $this->whenHas('contact_phone'),
            'organizer' => ['id' => $this->organizer->id, 'name' => $this->organizer->name],
            'status' => $this->status,
            'starts_at' => $this->starts_at->toAtomString(),
            'ends_at' => $this->ends_at->toAtomString(),
            'registration_closes_at' => $this->registration_closes_at->toAtomString(),
            'registration_open' => $this->registrationOpen(),
            'waitlist_open' => $this->registrationOpen() && $this->waitlist_status === 'open',
            'quota' => $this->quota,
            'registered_count' => $this->whenHas('registered_count'),
            'waitlisted_count' => $this->whenHas('waitlisted_count'),
            'poster_url' => $this->poster === null ? null : $this->poster_url,
            'url' => route('events.show', $this->id),
        ];
    }
}
