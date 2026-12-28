<?php

namespace App\Http\Resources;

use App\Models\EventSubmission;
use App\Support\EventChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A submission as the admins see it.
 *
 * @mixin EventSubmission
 */
class EventSubmissionResource extends JsonResource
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
            'type' => $this->type,
            'status' => $this->status,
            'event' => [
                'id' => $this->event->id,
                'title' => $this->event->title,
                'starts_at' => $this->event->starts_at->toAtomString(),
                'organizer' => ['id' => $this->event->organizer->id, 'name' => $this->event->organizer->name],
            ],
            'changes' => $this->changes === null ? null : EventChange::forApi($this->changes),
            'submitted_by' => $this->submitter?->name,
            'submitted_at' => $this->created_at->toAtomString(),
            'admin_note' => $this->admin_note,
            'decided_at' => $this->decided_at?->toAtomString(),
        ];
    }
}
