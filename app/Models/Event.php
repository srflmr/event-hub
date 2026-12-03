<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'title',
    'description',
    'category',
    'poster',
    'format',
    'location',
    'online_url',
    'starts_at',
    'ends_at',
    'registration_closes_at',
    'quota',
    'contact_name',
    'contact_phone',
    'requirements',
    'audience',
    'target_faculty_id',
    'target_study_program_id',
    'target_batch_year',
    'review_period_days',
])]
#[Hidden(['attendance_code'])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'quota' => 'integer',
            'target_batch_year' => 'integer',
            'review_period_days' => 'integer',
        ];
    }

    /**
     * Get the organizer who created the event.
     *
     * @return BelongsTo<User, $this>
     */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the faculty the event is limited to.
     *
     * @return BelongsTo<Faculty, $this>
     */
    public function targetFaculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class, 'target_faculty_id');
    }

    /**
     * Get the study program the event is limited to.
     *
     * @return BelongsTo<StudyProgram, $this>
     */
    public function targetStudyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class, 'target_study_program_id');
    }

    /**
     * Get the registrations of the event.
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Get the walk-in attendees of the event.
     *
     * @return HasMany<WalkInAttendee, $this>
     */
    public function walkInAttendees(): HasMany
    {
        return $this->hasMany(WalkInAttendee::class);
    }
}
