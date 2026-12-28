<?php

namespace App\Http\Resources;

use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Someone recorded as present, as the managers of the event see them.
 *
 * @mixin Attendance
 */
class AttendanceResource extends JsonResource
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
            'name' => $this->attendee_name,
            'participant_type' => $this->user === null ? $this->participant_type : $this->user->participant_type,
            'institution' => $this->institution,
            'has_account' => $this->user_id !== null,
            'source' => $this->source,
            'attended_at' => $this->attended_at->toAtomString(),
        ];
    }
}
