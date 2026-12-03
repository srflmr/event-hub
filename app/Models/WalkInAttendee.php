<?php

namespace App\Models;

use Database\Factories\WalkInAttendeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['event_id', 'name'])]
class WalkInAttendee extends Model
{
    /** @use HasFactory<WalkInAttendeeFactory> */
    use HasFactory;

    /**
     * Get the event of the walk-in attendee.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
