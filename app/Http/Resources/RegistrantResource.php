<?php

namespace App\Http\Resources;

use App\Models\Registration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A registered or waitlisted participant as the managers of the event see them.
 *
 * @mixin Registration
 */
class RegistrantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'registration_id' => $this->id,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'participant_type' => $this->user->participant_type,
            'nim' => $this->user->nim,
            'status' => $this->status,
            'waitlist_number' => $this->status === 'waitlisted' ? (int) $this->waitlist_number : null,
            'registered_at' => $this->status === 'registered' ? $this->created_at->toAtomString() : null,
        ];
    }
}
