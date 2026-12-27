<?php

namespace App\Models;

use Database\Factories\AttendanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['event_id', 'user_id', 'name', 'participant_type', 'institution'])]
class Attendance extends Model
{
    /** @use HasFactory<AttendanceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attended_at' => 'datetime',
        ];
    }

    /**
     * Get the attended event.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Get the account of the attendee, or null for a person without an account.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the account that recorded the attendance, or null when the participant entered the code.
     *
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Get the review of the attendee.
     *
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /**
     * Get the name of the attendee, from the account when there is one.
     */
    protected function attendeeName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->user?->name ?? (string) $this->name,
        );
    }

    /**
     * Get the participant type of the attendee as shown in the interface.
     */
    protected function attendeeTypeLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->user !== null
                ? $this->user->participant_type_label
                : User::PARTICIPANT_TYPES[$this->participant_type] ?? null,
        );
    }

    /**
     * Get the way the attendance was recorded (Cara tercatat) as shown in the interface.
     */
    protected function sourceLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match ($this->source) {
                'code' => 'Kode hadir',
                'manual' => 'Dicatat pengelola',
                'late_submission' => 'Susulan disetujui',
            },
        );
    }

    /**
     * Add is_registered, whether the attendee registered for the event.
     */
    public function scopeWithIsRegistered(Builder $query): void
    {
        $query->addSelect(['is_registered' => $this->matchingRegistrations()->selectRaw('count(*)')])
            ->withCasts(['is_registered' => 'boolean']);
    }

    /**
     * Limit the query to people who registered for the event.
     */
    public function scopeRegistered(Builder $query): void
    {
        $query->whereExists($this->matchingRegistrations());
    }

    /**
     * Limit the query to people who came without registering, with or without an account.
     */
    public function scopeWalkIn(Builder $query): void
    {
        $query->whereNotExists($this->matchingRegistrations());
    }

    /**
     * Registrations of the same person for the same event.
     */
    private function matchingRegistrations(): Builder
    {
        return Registration::query()
            ->whereColumn('registrations.event_id', 'attendances.event_id')
            ->whereColumn('registrations.user_id', 'attendances.user_id')
            ->where('registrations.status', 'registered');
    }
}
