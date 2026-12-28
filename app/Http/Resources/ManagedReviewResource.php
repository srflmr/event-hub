<?php

namespace App\Http\Resources;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A review as the managers of the event see it. Load it with Review::forManagers(), which leaves out anonymous names.
 *
 * @mixin Review
 */
class ManagedReviewResource extends JsonResource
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
            'rating' => $this->rating,
            'comment' => $this->comment,
            'is_anonymous' => $this->is_anonymous,
            'reviewer_name' => $this->reviewer_name,
            'created_at' => $this->created_at->toAtomString(),
        ];
    }
}
