<?php

namespace App\Http\Resources;

use App\Models\Event;
use App\Models\EventSubmission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An event with its recap, as its managers and the admins see it. Load it with Event::withSummary().
 *
 * @mixin Event
 */
class ManagedEventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...(new EventResource($this->resource))->resolve($request),
            'online_url' => $this->online_url,
            'review_period_days' => $this->review_period_days,
            'waitlist_status' => $this->waitlist_status,
            'approval_status' => $this->approval_status,
            'admin_note' => $this->approval_status === 'rejected' ? $this->publicationSubmission->admin_note : null,
            'cancelled_at' => $this->cancelled_at?->toAtomString(),
            'attendance_code' => $this->whenLoaded('submissions', fn () => $this->attendance_code_display),
            'waiting_submissions' => $this->whenLoaded('submissions', fn () => $this->submissions
                ->map(fn (EventSubmission $submission): array => ['id' => $submission->id, 'type' => $submission->type])),
            'recap' => [
                'registered' => $this->registered_count,
                'waitlisted' => $this->waitlisted_count,
                'attended' => $this->attended_count,
                'walk_ins' => $this->walk_in_count,
                'reviews' => $this->reviews_count,
                'average_rating' => $this->reviews_avg_rating === null ? null : round((float) $this->reviews_avg_rating, 1),
                // Attendance and reviews can change until the review period ends.
                'is_final' => $this->approved_at !== null && $this->reviewPeriodEnded(),
            ],
        ];
    }
}
