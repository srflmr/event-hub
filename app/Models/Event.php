<?php

namespace App\Models;

use App\Support\IndonesianDate;
use App\Support\PhoneNumber;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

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
     * Characters used in attendance codes; omits 0, O, 1 and I so codes are easy to read aloud.
     */
    public const ATTENDANCE_CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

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
            'approved_at' => 'datetime',
            'late_attendance_reminder_sent_at' => 'datetime',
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
        return $this->belongsTo(User::class, 'organizer_id');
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
     * Get the accounts that hear about activity in the event: the organizer and its active team members.
     *
     * @return Collection<int, User>
     */
    public function organizerAccounts(): Collection
    {
        return User::query()
            ->whereKey($this->organizer_id)
            ->orWhereIn('id', TeamMember::query()
                ->select('member_id')
                ->where('organizer_id', $this->organizer_id)
                ->whereNotNull('accepted_at'))
            ->get();
    }

    /**
     * Get the submissions of the event to the admin.
     *
     * @return HasMany<EventSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(EventSubmission::class);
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
     * Get everyone recorded as present at the event, registered or not.
     *
     * @return HasMany<Attendance, $this>
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Get the reviews of the event.
     *
     * @return HasManyThrough<Review, Attendance, $this>
     */
    public function reviews(): HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Attendance::class);
    }

    /**
     * Get the status key: cancelled, upcoming, ongoing or finished.
     */
    protected function status(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match (true) {
                $this->cancelled_at !== null => 'cancelled',
                Carbon::now()->lt($this->starts_at) => 'upcoming',
                Carbon::now()->lt($this->ends_at) => 'ongoing',
                default => 'finished',
            },
        );
    }

    /**
     * Get the status as shown in the interface.
     */
    protected function statusLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match ($this->status) {
                'upcoming' => 'Akan datang',
                'ongoing' => 'Berlangsung',
                'finished' => 'Selesai',
                'cancelled' => 'Dibatalkan',
            },
        );
    }

    /**
     * Get the tone of the status label.
     */
    protected function statusTone(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match ($this->status) {
                'upcoming' => 'info',
                'ongoing' => 'warning',
                'finished', 'cancelled' => 'neutral',
            },
        );
    }

    /**
     * Get the category as shown in the interface.
     */
    protected function categoryLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => match ($this->category) {
                'seminar' => 'Seminar',
                'workshop' => 'Workshop',
                'competition' => 'Kompetisi',
                'other' => 'Kegiatan lainnya',
                default => null,
            },
        );
    }

    /**
     * Get the event format (Bentuk kegiatan) as shown in the interface.
     */
    protected function formatLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => match ($this->format) {
                'offline' => 'Onsite',
                'online' => 'Online',
                'hybrid' => 'Hybrid',
                default => null,
            },
        );
    }

    /**
     * Get the audience (Terbuka untuk) as shown in the interface.
     */
    protected function audienceLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => match ($this->audience) {
                'public' => 'Umum',
                'campus' => 'Warga kampus',
                'students' => 'Mahasiswa saja',
                default => null,
            },
        );
    }

    /**
     * Get the start and end of the event as one line.
     */
    protected function scheduleLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => IndonesianDate::range($this->starts_at, $this->ends_at),
        );
    }

    /**
     * Get the time reviews open: 24 hours after the event ends.
     */
    protected function reviewOpensAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->ends_at->copy()->addDay(),
        );
    }

    /**
     * Get the time reviews close: the review period after they open.
     */
    protected function reviewClosesAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->review_opens_at->copy()->addDays($this->review_period_days),
        );
    }

    /**
     * Get the contact phone in local form, such as "0813-2222-1111".
     */
    protected function contactPhoneDisplay(): Attribute
    {
        return Attribute::make(
            get: fn (): string => PhoneNumber::display((string) $this->contact_phone),
        );
    }

    /**
     * Get the tel: link of the contact phone.
     */
    protected function contactPhoneUri(): Attribute
    {
        return Attribute::make(
            get: fn (): string => 'tel:'.$this->contact_phone,
        );
    }

    /**
     * Get the poster URL, or the default poster when none was uploaded.
     */
    protected function posterUrl(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->poster
                ? Storage::disk('public')->url($this->poster)
                : asset('images/poster-default.svg'),
        );
    }

    /**
     * Get the attendance code grouped with a dash (such as "K7Q-2PX"), or null when none exists.
     */
    protected function attendanceCodeDisplay(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if ($this->attendance_code === null || $this->attendance_code === '') {
                    return null;
                }

                return substr($this->attendance_code, 0, 3).'-'.substr($this->attendance_code, 3);
            },
        );
    }

    /**
     * Whether participants can still register: not cancelled, before the
     * registration deadline and before the start.
     */
    public function registrationOpen(): bool
    {
        $now = Carbon::now();

        return $this->cancelled_at === null
            && $now->lt($this->registration_closes_at)
            && $now->lt($this->starts_at);
    }

    /**
     * Get the seat text of an event card with its tone, or null once the
     * event has started or was cancelled.
     *
     * Reads registered_count and waitlisted_count, so load them first.
     *
     * @return array{text: string, tone: string}|null
     */
    public function seatSummary(): ?array
    {
        if ($this->status !== 'upcoming') {
            return null;
        }

        if (! $this->registrationOpen()) {
            return ['text' => 'Pendaftaran ditutup', 'tone' => 'closed'];
        }

        $registered = (int) $this->registered_count;
        $waitlisted = (int) $this->waitlisted_count;

        if ($registered >= $this->quota) {
            return ['text' => 'Penuh'.($waitlisted > 0 ? ', antrean '.$waitlisted : ''), 'tone' => 'full'];
        }

        $left = $this->quota - $registered;

        return ['text' => $left.' kursi tersisa', 'tone' => $left <= 5 ? 'low' : 'available'];
    }

    /**
     * Whether attendance and rating numbers are meaningful yet.
     */
    public function hasStarted(): bool
    {
        return in_array($this->status, ['ongoing', 'finished'], true);
    }

    /**
     * Whether the review period has not started yet.
     */
    public function reviewPeriodNotStarted(): bool
    {
        return $this->review_opens_at->isFuture();
    }

    /**
     * Whether the review period is over. The closing moment itself still counts as open.
     */
    public function reviewPeriodEnded(): bool
    {
        return $this->review_closes_at->isPast();
    }

    /**
     * Get the warning Kelola kegiatan shows when an action is not available, or null.
     */
    public function managementNotice(bool $hasRegistrations): ?string
    {
        return match ($this->status) {
            'cancelled' => 'Kegiatan sudah dibatalkan, jadi tidak bisa diubah atau dibatalkan lagi.'
                .($hasRegistrations ? ' Kegiatan yang punya pendaftar juga tidak bisa dihapus.' : ''),
            'finished' => 'Kegiatan sudah selesai, jadi tidak bisa dibatalkan atau dihapus.',
            default => $hasRegistrations
                ? 'Kegiatan yang sudah punya pendaftar atau antrean tidak bisa dihapus. Batalkan kegiatan jika tidak jadi diadakan; pendaftar dan antrean akan diberi tahu.'
                : null,
        };
    }

    /**
     * Format an average rating with one decimal and a comma, such as "4,6".
     */
    public static function formatRating(?float $average): ?string
    {
        return $average === null ? null : number_format($average, 1, ',', '');
    }

    /**
     * Generate a random 6-character attendance code from the readable alphabet.
     */
    public static function generateAttendanceCode(): string
    {
        $alphabet = self::ATTENDANCE_CODE_ALPHABET;
        $maxIndex = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, $maxIndex)];
        }

        return $code;
    }

    /**
     * Limit the query to events with the given status key.
     *
     * Callers validate the status first.
     */
    public function scopeStatus(Builder $query, string $status): void
    {
        $now = Carbon::now();

        match ($status) {
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'upcoming' => $query->whereNull('cancelled_at')->where('starts_at', '>', $now),
            'ongoing' => $query->whereNull('cancelled_at')->where('starts_at', '<=', $now)->where('ends_at', '>', $now),
            'finished' => $query->whereNull('cancelled_at')->where('ends_at', '<=', $now),
        };
    }

    /**
     * Add the registration, waitlist, attendance and walk-in counts and the average rating.
     */
    public function scopeWithSummary(Builder $query): void
    {
        $query->withCount([
            'registrations as registered_count' => fn (Builder $query) => $query->where('status', 'registered'),
            'registrations as waitlisted_count' => fn (Builder $query) => $query->where('status', 'waitlisted'),
            'attendances as attended_count' => fn (Builder $query) => $query->registered(),
            'attendances as walk_in_count' => fn (Builder $query) => $query->walkIn(),
            'reviews',
        ])->withAvg('reviews', 'rating');
    }
}
