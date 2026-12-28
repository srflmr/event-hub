<?php

namespace App\Models;

use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['attendance_id', 'rating', 'comment', 'is_anonymous'])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_anonymous' => 'boolean',
        ];
    }

    /**
     * Get the attendance the review belongs to.
     *
     * @return BelongsTo<Attendance, $this>
     */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /**
     * Get the reviews of an event for its managers, newest first, with reviewer_name when the reviewer is not anonymous.
     */
    public function scopeForManagers(Builder $query, Event $event): void
    {
        $query
            ->whereIn('attendance_id', $event->attendances()->select('id'))
            ->select(['id', 'rating', 'comment', 'is_anonymous', 'created_at'])
            // The database leaves out the name of an anonymous reviewer, so the answer never holds it.
            ->addSelect(['reviewer_name' => User::select('users.name')
                ->join('attendances', 'attendances.user_id', '=', 'users.id')
                ->whereColumn('attendances.id', 'reviews.attendance_id')
                ->where('reviews.is_anonymous', false),
            ])
            ->latest()
            ->orderByDesc('id');
    }
}
