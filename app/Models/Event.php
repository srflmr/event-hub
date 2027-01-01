<?php

namespace App\Models;

use App\Support\IndonesianDate;
use App\Support\PhoneNumber;
use App\Support\SearchTerm;
use Closure;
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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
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
    'waitlist_status',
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
     * The choices of "Terbuka untuk" with their labels, from everyone to one group.
     */
    public const AUDIENCES = [
        'public' => 'Umum',
        'campus' => 'Warga kampus',
        'staff' => 'Dosen/Staf',
        'students' => 'Mahasiswa',
    ];

    /**
     * The columns behind "Terbuka untuk". They always change together, because the limits only mean something for students.
     */
    public const AUDIENCE_FIELDS = ['audience', 'target_faculty_id', 'target_study_program_id', 'target_batch_year'];

    /**
     * The relations that audience_label reads, for eager loading in lists.
     */
    public const AUDIENCE_RELATIONS = ['targetFaculty:id,name', 'targetStudyProgram:id,faculty_id,name'];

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
            'target_faculty_id' => 'integer',
            'target_study_program_id' => 'integer',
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
     * Get the latest submission of the event itself, which decides whether it can be published.
     *
     * @return HasOne<EventSubmission, $this>
     */
    public function publicationSubmission(): HasOne
    {
        return $this->submissions()->one()->ofMany(['id' => 'max'], fn (Builder $query) => $query->where('type', 'create'));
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
     * Get the late attendance submissions of the registrations of the event.
     *
     * @return HasManyThrough<LateAttendanceSubmission, Registration, $this>
     */
    public function lateAttendanceSubmissions(): HasManyThrough
    {
        return $this->hasManyThrough(LateAttendanceSubmission::class, Registration::class);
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
     * Get the number of reviews per rating, from 5 to 1.
     *
     * @return SupportCollection<int, int>
     */
    public function ratingDistribution(): SupportCollection
    {
        $counts = Review::whereIn('attendance_id', $this->attendances()->select('id'))
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating');

        return collect([5, 4, 3, 2, 1])->mapWithKeys(fn (int $rating) => [$rating => (int) ($counts[$rating] ?? 0)]);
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
                'ongoing' => 'success',
                'finished' => 'neutral',
                'cancelled' => 'error',
            },
        );
    }

    /**
     * Get the approval status key: approved, or the status of the latest submission of the event itself.
     */
    protected function approvalStatus(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->approved_at !== null ? 'approved' : ($this->publicationSubmission?->status ?? 'pending'),
        );
    }

    /**
     * Get the status label for lists and headers: the approval status until the event is approved, then the event status.
     *
     * @return array{text: string, tone: string}
     */
    public function listStatus(): array
    {
        return $this->approved_at === null
            ? EventSubmission::statusLabel($this->approval_status)
            : ['text' => $this->status_label, 'tone' => $this->status_tone];
    }

    /**
     * Get one label per kind of submission that waits for an admin, such as "Perubahan menunggu persetujuan (2)".
     *
     * @return list<string>
     */
    public function pendingSubmissionLabels(): array
    {
        $counts = $this->submissions()->where('status', 'pending')->pluck('type')->countBy();

        return collect(['cancel' => 'Pembatalan', 'delete' => 'Penghapusan', 'update' => 'Perubahan'])
            ->filter(fn (string $label, string $type): bool => $counts->has($type))
            ->map(fn (string $label, string $type): string => $label.' menunggu persetujuan'.($counts[$type] > 1 ? " ({$counts[$type]})" : ''))
            ->values()
            ->all();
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
     * Get the audience (Terbuka untuk) as shown in the interface, such as "Mahasiswa Informatika angkatan 2024".
     */
    protected function audienceLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->audience !== 'students' ? self::AUDIENCES[$this->audience] ?? null : implode(' ', array_filter([
                self::AUDIENCES['students'],
                $this->target_faculty_id === null ? null : $this->targetFaculty?->name,
                $this->target_study_program_id === null ? null : $this->targetStudyProgram?->name,
                $this->target_batch_year === null ? null : 'angkatan '.$this->target_batch_year,
            ])),
        );
    }

    /**
     * Get the audiences an event with registrations may still get: its own and every wider one.
     * A narrower one would shut out people who already registered or joined the waitlist.
     *
     * @return list<string>
     */
    public function widerAudiences(): array
    {
        return match ($this->audience) {
            'public' => ['public'],
            'campus' => ['public', 'campus'],
            default => ['public', 'campus', $this->audience],
        };
    }

    /**
     * Get the limits for students that an event with registrations may still get. Having no limit is always possible.
     *
     * @return array{faculties: list<int>, study_programs: list<int>, batch_years: list<int>}
     */
    public function widerLimits(): array
    {
        $program = $this->target_study_program_id === null ? null : $this->targetStudyProgram;

        return [
            'faculties' => array_values(array_filter([$this->target_faculty_id ?? $program?->faculty_id])),
            'study_programs' => array_values(array_filter([$program?->id])),
            'batch_years' => array_values(array_filter([$this->target_batch_year])),
        ];
    }

    /**
     * Get the batch years the event may be limited to, newest first. A saved year that has left the list stays a choice.
     *
     * @return list<int>
     */
    public function batchYearOptions(): array
    {
        return array_values(array_unique(array_filter([...User::batchYearOptions(now()->year), $this->target_batch_year])));
    }

    /**
     * Get the message for participants who may not register.
     */
    protected function audienceRefusal(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match ($this->audience) {
                'campus' => 'Kegiatan ini khusus warga kampus.',
                'staff' => 'Kegiatan ini khusus dosen dan staf.',
                'students' => 'Kegiatan ini khusus '.lcfirst($this->audience_label).'.',
                default => 'Akun Anda tidak bisa mendaftar kegiatan ini.',
            },
        );
    }

    /**
     * Get the counts of people with a seat and in the waitlist, for withCount() and loadCount().
     *
     * @return array<string, Closure(Builder): Builder>
     */
    public static function seatCounts(): array
    {
        return [
            'registrations as registered_count' => fn (Builder $query) => $query->where('status', 'registered'),
            'registrations as waitlisted_count' => fn (Builder $query) => $query->where('status', 'waitlisted'),
        ];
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
     * Get the time reviews open: when the event ends.
     */
    protected function reviewOpensAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->ends_at->copy(),
        );
    }

    /**
     * Get the time reviews close: the end of the last day of the review period. Day 1 is the day after the event ends.
     */
    protected function reviewClosesAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->ends_at->copy()->addDays($this->review_period_days)->endOfDay(),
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
     * Whether participants can still register: approved, not cancelled, before
     * the registration deadline and before the start.
     */
    public function registrationOpen(): bool
    {
        $now = Carbon::now();

        return $this->approved_at !== null
            && $this->cancelled_at === null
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
     * Whether attendance and rating numbers are meaningful yet. An event that was not approved never takes place.
     */
    public function hasStarted(): bool
    {
        return $this->approved_at !== null && in_array($this->status, ['ongoing', 'finished'], true);
    }

    /**
     * Get the last moment a participant may cancel a registration: one hour before the start.
     */
    protected function registrationCancelUntil(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->starts_at->copy()->subHour(),
        );
    }

    /**
     * Whether a participant may still cancel a registration.
     */
    public function registrationCancellable(): bool
    {
        return $this->cancelled_at === null && Carbon::now()->lte($this->registration_cancel_until);
    }

    /**
     * Get the first moment the managers may record attendance: one hour before the start.
     */
    protected function attendanceOpensAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->starts_at->copy()->subHour(),
        );
    }

    /**
     * Get the last moment the managers may change attendance: the end of the review period.
     */
    protected function attendanceClosesAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->review_closes_at,
        );
    }

    /**
     * Whether people can be recorded as present yet, so the attendance numbers mean something.
     */
    public function attendanceOpened(): bool
    {
        return $this->approved_at !== null
            && $this->cancelled_at === null
            && Carbon::now()->gte($this->attendance_opens_at);
    }

    /**
     * Whether the managers can still change attendance. The closing moment itself counts as open.
     */
    public function attendanceEditable(): bool
    {
        return $this->attendanceOpened() && Carbon::now()->lte($this->attendance_closes_at);
    }

    /**
     * Get the last moment to submit late attendance: the end of the day after the event ends.
     */
    protected function lateAttendanceClosesAt(): Attribute
    {
        return Attribute::make(
            get: fn (): Carbon => $this->ends_at->copy()->addDay()->endOfDay(),
        );
    }

    /**
     * Whether registered participants can submit late attendance now.
     */
    public function lateAttendanceOpen(): bool
    {
        return $this->approved_at !== null
            && $this->status === 'finished'
            && Carbon::now()->lte($this->late_attendance_closes_at);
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
     * Get the message Kelola kegiatan shows about the state of the event or an unavailable action, or null.
     *
     * @return array{text: string, tone: string}|null
     */
    public function managementNotice(bool $hasRegistrations, bool $isAdmin = false): ?array
    {
        if ($this->approved_at === null) {
            return match ($this->approval_status) {
                'rejected' => ['text' => 'Catatan admin: '.$this->publicationSubmission->admin_note, 'tone' => 'danger'],
                'expired' => ['text' => 'Kegiatan belum disetujui sampai waktu mulainya. Ubah waktunya, lalu ajukan kembali.', 'tone' => 'warning'],
                'withdrawn' => ['text' => 'Pengajuan kegiatan ini sudah ditarik. Kegiatan bisa diajukan kembali.', 'tone' => 'info'],
                default => ['text' => 'Kegiatan tampil untuk peserta setelah disetujui admin.', 'tone' => 'info'],
            };
        }

        return match ($this->status) {
            'cancelled' => [
                'text' => 'Kegiatan dibatalkan pada '.IndonesianDate::long($this->cancelled_at).'.'
                    .($hasRegistrations ? ' Pendaftar dan peserta antrean sudah diberi tahu.' : ''),
                'tone' => 'info',
            ],
            'finished' => ['text' => 'Kegiatan sudah selesai, jadi tidak bisa diubah, dibatalkan, atau dihapus.', 'tone' => 'info'],
            'ongoing' => $isAdmin ? null : ['text' => 'Kegiatan sedang berlangsung dan tidak bisa diubah. Untuk membatalkan, hubungi admin.', 'tone' => 'info'],
            default => $hasRegistrations
                ? ['text' => 'Kegiatan ini sudah punya pendaftar atau antrean, jadi tidak bisa dihapus.', 'tone' => 'warning']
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
     * Search and filter a list of managed events, with everything ManagedEventResource shows of each.
     *
     * @param  array<string, mixed>  $filters  validated search and status
     */
    public function scopeFilterForManagers(Builder $query, array $filters): void
    {
        $query
            ->withSummary()
            ->with(['organizer:id,name', 'publicationSubmission', ...self::AUDIENCE_RELATIONS])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where('title', 'like', SearchTerm::contains($search)))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->status($status))
            ->currentFirst()
            ->orderBy('id');
    }

    /**
     * Put events that have not ended first, soonest first, and then the ended ones, newest first.
     */
    public function scopeCurrentFirst(Builder $query): void
    {
        $now = Carbon::now();

        $query
            ->orderByRaw('ends_at <= ?', [$now])
            ->orderByRaw('CASE WHEN ends_at > ? THEN starts_at END ASC', [$now])
            ->orderByDesc('starts_at');
    }

    /**
     * Limit the query to events that were approved, so participants can see them.
     */
    public function scopeApproved(Builder $query): void
    {
        $query->whereNotNull('approved_at');
    }

    /**
     * Keep the events the participant registered for, waits for or attended, with only the rows of that participant.
     */
    public function scopeOfParticipant(Builder $query, User $user): void
    {
        $query
            ->where(fn (Builder $query) => $query
                ->whereHas('registrations', fn (Builder $query) => $query->whereBelongsTo($user))
                ->orWhereHas('attendances', fn (Builder $query) => $query->whereBelongsTo($user)))
            ->with([
                'organizer:id,name',
                'registrations' => fn (HasMany $query) => $query->select('registrations.*')->whereBelongsTo($user)->withWaitlistNumber(),
                'attendances' => fn (HasMany $query) => $query->whereBelongsTo($user)->with('review'),
            ]);
    }

    /**
     * Limit the query to events with the given status key.
     *
     * Pending and rejected events were not approved. The other keys only match approved events.
     * Callers validate the status first.
     */
    public function scopeStatus(Builder $query, string $status): void
    {
        if (in_array($status, ['pending', 'rejected'], true)) {
            $query->whereNull('approved_at')
                ->whereHas('publicationSubmission', fn (Builder $query) => $query->where('status', $status));

            return;
        }

        $now = Carbon::now();
        $query->approved();

        match ($status) {
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'upcoming' => $query->whereNull('cancelled_at')->where('starts_at', '>', $now),
            'ongoing' => $query->whereNull('cancelled_at')->where('starts_at', '<=', $now)->where('ends_at', '>', $now),
            'finished' => $query->whereNull('cancelled_at')->where('ends_at', '<=', $now),
        };
    }

    /**
     * Keep only events with a submission that waits for an admin. An event that has started is too late to decide on.
     */
    public function scopeAwaitingDecision(Builder $query): void
    {
        $query->where('starts_at', '>', Carbon::now())
            ->whereHas('submissions', fn (Builder $query) => $query->where('status', 'pending'));
    }

    /**
     * Add the registration, waitlist, attendance, walk-in, late attendance, review and submission counts and the average rating.
     */
    public function scopeWithSummary(Builder $query): void
    {
        $query->withCount([
            ...self::seatCounts(),
            'attendances as attended_count' => fn (Builder $query) => $query->registered(),
            'attendances as walk_in_count' => fn (Builder $query) => $query->walkIn(),
            'reviews',
            'submissions',
            'lateAttendanceSubmissions',
        ])->withAvg('reviews', 'rating');
    }
}
