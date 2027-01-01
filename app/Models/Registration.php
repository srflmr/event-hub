<?php

namespace App\Models;

use App\Support\SearchTerm;
use Database\Factories\RegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\JoinClause;

#[Fillable(['event_id', 'user_id'])]
class Registration extends Model
{
    /** @use HasFactory<RegistrationFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reminded_24h_at' => 'datetime',
            'reminded_1h_at' => 'datetime',
        ];
    }

    /**
     * Get the registered event.
     *
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * Get the registered participant.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the attendance of the participant at the event, or null.
     *
     * An attendance belongs to an event and a person, not to a registration, so this is a query and not a relation.
     */
    public function findAttendance(): ?Attendance
    {
        return Attendance::query()
            ->where('event_id', $this->event_id)
            ->where('user_id', $this->user_id)
            ->first();
    }

    /**
     * Get the place in the waitlist of the event, starting at 1.
     */
    public function waitlistNumber(): int
    {
        return self::where('event_id', $this->event_id)->where('status', 'waitlisted')->where('id', '<=', $this->id)->count();
    }

    /**
     * Add waitlist_number, the place in the waitlist of a waitlisted registration, in one query.
     */
    public function scopeWithWaitlistNumber(Builder $query): void
    {
        $query->addSelect(['waitlist_number' => self::waitlistNumberQuery()]);
    }

    /**
     * Get the subquery for the place in the waitlist, for a query that has the registrations table.
     */
    public static function waitlistNumberQuery(): Builder
    {
        return self::query()
            ->from('registrations', 'earlier')
            ->selectRaw('count(*)')
            ->whereColumn('earlier.event_id', 'registrations.event_id')
            ->where('earlier.status', 'waitlisted')
            ->whereColumn('earlier.id', '<=', 'registrations.id');
    }

    /**
     * Search by name, email or NIM and list the registered participants before the waitlist, for the managers.
     */
    public function scopeForManagers(Builder $query, ?string $search): void
    {
        $query
            ->withWaitlistNumber()
            // participant_type_label also reads the role.
            ->with('user:id,name,email,nim,role,participant_type')
            ->when($search, function (Builder $query, string $search): void {
                // Grouped so the OR never escapes the link between registration and user.
                $query->whereHas('user', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('name', 'like', SearchTerm::contains($search))
                    ->orWhere('email', 'like', SearchTerm::contains($search))
                    ->orWhere('nim', 'like', SearchTerm::contains($search))));
            })
            // The enum lists registered before waitlisted.
            ->orderBy('status')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Keep only the seats and waitlist places that are withdrawn when the account is deactivated.
     *
     * These are the registrations the participant could still cancel, as in
     * Event::registrationCancellable(), and every waitlist place.
     */
    public function scopeWithdrawable(Builder $query): void
    {
        $query
            ->whereRelation('event', 'cancelled_at', null)
            ->where(fn (Builder $query) => $query
                ->where('status', 'waitlisted')
                ->orWhereRelation('event', 'starts_at', '>=', now()->addHour()));
    }

    /**
     * Keep only the waitlist, first come first served. Rows are added under the
     * event lock, so their ids follow the order in which people joined.
     */
    public function scopeWaitlisted(Builder $query): void
    {
        $query->where('status', 'waitlisted')->orderBy('id');
    }

    /**
     * Add attended_at, the time the participant was recorded as present, or null.
     */
    public function scopeWithAttendedAt(Builder $query): void
    {
        $query
            ->leftJoin('attendances', fn (JoinClause $join) => $join
                ->on('attendances.event_id', '=', 'registrations.event_id')
                ->on('attendances.user_id', '=', 'registrations.user_id'))
            // The joined table has columns with the same names, such as id.
            ->select(['registrations.*', 'attendances.attended_at'])
            ->withCasts(['attended_at' => 'datetime']);
    }

    /**
     * Get the late attendance submission of the registration.
     *
     * @return HasOne<LateAttendanceSubmission, $this>
     */
    public function lateAttendanceSubmission(): HasOne
    {
        return $this->hasOne(LateAttendanceSubmission::class);
    }
}
