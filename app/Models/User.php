<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

#[Fillable([
    'name',
    'email',
    'password',
    'nim',
    'study_program_id',
    'batch_year',
    'work_unit',
    'institution',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Every scope of an API token, with its label.
     */
    public const array TOKEN_SCOPES = [
        'participant' => 'Peserta',
        'manager' => 'Pengelola',
        'admin' => 'Admin',
    ];

    /**
     * The participant types with their label.
     */
    public const array PARTICIPANT_TYPES = [
        'student' => 'Mahasiswa',
        'staff' => 'Dosen/Staf',
        'public' => 'Umum',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'batch_year' => 'integer',
            'deactivated_at' => 'datetime',
        ];
    }

    /**
     * Get the account role as shown in the interface.
     */
    protected function roleLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => match ($this->role) {
                'admin' => 'Admin',
                'organizer' => 'Penyelenggara',
                'participant' => 'Peserta',
                default => null,
            },
        );
    }

    /**
     * Get the participant type as shown in the interface.
     *
     * Organizers and admins have no participant type, so they get null.
     */
    protected function participantTypeLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->role !== 'participant' ? null : self::PARTICIPANT_TYPES[$this->participant_type] ?? null,
        );
    }

    /**
     * Get the account status key used by Kelola akun.
     *
     * Accounts made by an admin have no verified email until the owner sets
     * a password through the emailed link.
     */
    protected function accountStatus(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match (true) {
                $this->deactivated_at !== null => 'inactive',
                $this->email_verified_at !== null => 'active',
                $this->role === 'participant' => 'unverified',
                default => 'pending_password',
            },
        );
    }

    /**
     * Get the account status as shown in the interface.
     */
    protected function accountStatusLabel(): Attribute
    {
        return Attribute::make(
            get: fn (): string => match ($this->account_status) {
                'inactive' => 'Nonaktif',
                'unverified' => 'Belum verifikasi email',
                'pending_password' => 'Belum membuat kata sandi',
                default => 'Aktif',
            },
        );
    }

    /**
     * Get the avatar initials: the first letter of the first two words.
     *
     * Uses mb_* functions so names with accented letters keep the whole letter.
     */
    protected function initials(): Attribute
    {
        return Attribute::make(
            get: fn (): string => collect(preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [])
                ->take(2)
                ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
                ->implode(''),
        );
    }

    /**
     * Get the participant type from the email domain.
     *
     * Only an exact domain match counts, so subdomains are public.
     */
    public static function participantTypeFromEmail(string $email): string
    {
        $domain = Str::afterLast($email, '@');

        return match ($domain) {
            'student.dummyuniversity.ac.id' => 'student',
            'dummyuniversity.ac.id' => 'staff',
            default => 'public',
        };
    }

    /**
     * Get the batch years a student can choose: the current year and the seven before it.
     *
     * @return list<int>
     */
    public static function batchYearOptions(int $currentYear): array
    {
        return range($currentYear, $currentYear - 7);
    }

    /**
     * Get the batch years this user may choose in the profile form.
     *
     * A saved year that has left the list stays a choice, so an older
     * student can still save the profile without changing it.
     *
     * @return list<int>
     */
    public function profileBatchYearOptions(int $currentYear): array
    {
        $years = self::batchYearOptions($currentYear);

        if ($this->batch_year !== null && ! in_array($this->batch_year, $years, true)) {
            $years[] = $this->batch_year;
        }

        return $years;
    }

    /**
     * Get the API tokens that have not expired.
     *
     * @return MorphMany<PersonalAccessToken, $this>
     */
    public function activeTokens(): MorphMany
    {
        return $this->tokens()->where('expires_at', '>', now());
    }

    /**
     * Get the scopes the user may give an API token, with their label. A scope never gives more than the account may do.
     *
     * @return array<string, string>
     */
    public function tokenScopes(): array
    {
        $scopes = match ($this->role) {
            'admin' => ['admin'],
            'organizer' => ['manager'],
            default => $this->activeTeams->isNotEmpty() ? ['participant', 'manager'] : ['participant'],
        };

        return Arr::only(self::TOKEN_SCOPES, $scopes);
    }

    /**
     * Get the lifetimes the user may give an API token, in days with their label. The first one is the default.
     *
     * @return array<int, string>
     */
    public function tokenLifetimes(): array
    {
        $lifetimes = [7 => '7 hari', 30 => '30 hari', 90 => '90 hari'];

        return $this->role === 'admin' ? $lifetimes : $lifetimes + [365 => '1 tahun'];
    }

    /**
     * Whether this user manages the event: an admin, its organizer account or an active team member of that organizer.
     */
    public function managesEvent(Event $event): bool
    {
        return $this->role === 'admin'
            || $event->organizer_id === $this->id
            || $this->activeTeams->contains('id', $event->organizer_id);
    }

    /**
     * Get the event list parameters that lead back to the list an event is on.
     *
     * Team members can manage events of several organizers, so their list needs to know which one.
     *
     * @return array<string, int>
     */
    public function eventListParameters(Event $event): array
    {
        return $this->role === 'participant' ? ['organizer' => $event->organizer_id] : [];
    }

    /**
     * Get the title of the event list page and its menu link.
     */
    public function eventListTitle(): string
    {
        return $this->role === 'admin' ? 'Semua kegiatan' : 'Kegiatan yang dikelola';
    }

    /**
     * Participants who may register for the event. They receive the new event notification.
     */
    public function scopeEligibleFor(Builder $query, Event $event): void
    {
        $query->where('role', 'participant')
            ->whereNotNull('email_verified_at')
            ->whereNull('deactivated_at')
            ->when($event->audience === 'campus', fn (Builder $query) => $query->whereIn('participant_type', ['student', 'staff']))
            ->when($event->audience === 'staff', fn (Builder $query) => $query->where('participant_type', 'staff'))
            ->when($event->audience === 'students', fn (Builder $query) => $query
                ->where('participant_type', 'student')
                ->when($event->target_faculty_id, fn (Builder $query, int $id) => $query->whereRelation('studyProgram', 'faculty_id', $id))
                ->when($event->target_study_program_id, fn (Builder $query, int $id) => $query->where('study_program_id', $id))
                ->when($event->target_batch_year, fn (Builder $query, int $year) => $query->where('batch_year', $year)));
    }

    /**
     * Whether this user may register for the event, judged by account and audience only.
     *
     * Mirrors scopeEligibleFor() for one user. Change both together.
     */
    public function isEligibleFor(Event $event): bool
    {
        return $this->role === 'participant'
            && $this->email_verified_at !== null
            && $this->deactivated_at === null
            && match ($event->audience) {
                'campus' => in_array($this->participant_type, ['student', 'staff'], true),
                'staff' => $this->participant_type === 'staff',
                'students' => $this->participant_type === 'student'
                    && ($event->target_faculty_id === null || $this->studyProgram?->faculty_id === $event->target_faculty_id)
                    && ($event->target_study_program_id === null || $this->study_program_id === $event->target_study_program_id)
                    && ($event->target_batch_year === null || $this->batch_year === $event->target_batch_year),
                default => true,
            };
    }

    /**
     * Get how many notifications the user has not read.
     *
     * Every page shows this number, so it is kept for up to 5 minutes. A new or read notification clears it.
     */
    public function unreadNotificationsCount(): int
    {
        return Cache::remember(self::unreadCountKey($this->id), now()->addMinutes(5), fn (): int => $this->unreadNotifications()->count());
    }

    /**
     * Mark every notification of the user as read.
     */
    public function markNotificationsAsRead(): void
    {
        $this->unreadNotifications()->update(['read_at' => now()]);
        self::forgetUnreadCount($this->id);
    }

    /**
     * Clear the stored number of unread notifications.
     */
    public static function forgetUnreadCount(int $userId): void
    {
        Cache::forget(self::unreadCountKey($userId));
    }

    private static function unreadCountKey(int $userId): string
    {
        return "unread-notifications:{$userId}";
    }

    /**
     * Queue the email verification notification.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail);
    }

    /**
     * Queue the password reset notification.
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    /**
     * Get the study program of the student.
     *
     * @return BelongsTo<StudyProgram, $this>
     */
    public function studyProgram(): BelongsTo
    {
        return $this->belongsTo(StudyProgram::class);
    }

    /**
     * Get the events created by the organizer.
     *
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'organizer_id');
    }

    /**
     * Get the event registrations of the participant.
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Get the members and open invitations of the organizer's team.
     *
     * @return HasMany<TeamMember, $this>
     */
    public function teamMembers(): HasMany
    {
        return $this->hasMany(TeamMember::class, 'organizer_id');
    }

    /**
     * Get the organizers whose invitation the participant accepted.
     *
     * @return BelongsToMany<User, $this>
     */
    public function activeTeams(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'team_members', 'member_id', 'organizer_id')
            ->wherePivotNotNull('accepted_at')
            ->withPivot('accepted_at')
            ->orderBy('name');
    }

    /**
     * Get the teams the participant belongs to or is invited to.
     *
     * @return HasMany<TeamMember, $this>
     */
    public function teamMemberships(): HasMany
    {
        return $this->hasMany(TeamMember::class, 'member_id');
    }
}
