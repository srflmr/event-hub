<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Faculty;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\EventSubmissionService;
use App\Services\RegistrationService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed();
});

it('seeds the expected accounts, faculties and events', function () {
    expect(User::where('role', 'admin')->count())->toBe(1)
        ->and(User::where('role', 'organizer')->count())->toBe(4)
        ->and(Faculty::count())->toBe(4)
        ->and(StudyProgram::count())->toBe(9);

    $fullEvents = Event::withSummary()->get()
        ->filter(fn (Event $event) => $event->registered_count === $event->quota);

    expect($fullEvents->pluck('waitlist_status', 'title')->sortKeys()->all())->toBe(['Workshop Laravel untuk Pemula' => 'open', 'Workshop UI/UX dengan Figma' => 'off']);
});

it('seeds the submission each event was created with', function () {
    Event::with('publicationSubmission')->get()->each(function (Event $event) {
        $submission = $event->publicationSubmission;

        expect($submission->created_at->equalTo($event->created_at))->toBeTrue()
            ->and($submission->status === 'approved')->toBe($event->approved_at !== null)
            ->and($submission->decided_at?->toDateTimeString())->toBe($submission->status === 'rejected' ? $submission->updated_at->toDateTimeString() : $event->approved_at?->toDateTimeString());
    });
});

it('seeds submissions of every kind that wait for the admin', function () {
    $waiting = EventSubmission::where('status', 'pending')->get();

    expect($waiting->pluck('type')->countBy()->all())->toEqual(['create' => 1, 'update' => 2, 'cancel' => 1])
        ->and(EventSubmission::where('status', 'rejected')->sole()->admin_note)->not->toBeNull()
        ->and(Event::awaitingDecision()->count())->toBe(3);
});

it('seeds a submission with every other end', function (string $status, string $label, ?string $explanation) {
    $submission = EventSubmission::with('event')->where('status', $status)->sole();

    expect(EventSubmission::statusLabel($status)['text'])->toBe($label)
        ->and($submission->explanation())->toBe($explanation)
        ->and($submission->decided_by)->toBeNull();
})->with([
    ['withdrawn', 'Ditarik', null],
    ['expired', 'Tidak diproses', 'Kegiatan sudah dimulai.'],
    ['superseded', 'Tidak diproses', 'Semua isian diubah oleh pengajuan yang lebih baru.'],
]);

it('seeds a deactivated participant without upcoming registrations', function () {
    $maya = User::where('email', 'maya.kusuma@example.net')->sole();

    expect($maya->account_status)->toBe('inactive')
        ->and($maya->registrations()->withdrawable()->count())->toBe(0)
        ->and($maya->registrations()->count())->toBe(2)
        ->and(AuditLog::where('action', 'user.deactivated')->sole()->subject_id)->toBe($maya->id);
});

it('seeds events for one faculty and for one study program and batch year', function (string $title, string $label, string $eligible) {
    $event = Event::where('title', $title)->sole();

    expect($event->audience_label)->toBe($label)
        ->and(User::eligibleFor($event)->pluck('name')->all())->toBe([$eligible]);
})->with([
    ['Lomba Karya Tulis Ilmiah', 'Mahasiswa Fakultas Ekonomi dan Bisnis', 'Agus Wijaya'],
    ['Kompetisi Pemrograman Angkatan 2024', 'Mahasiswa Informatika angkatan 2024', 'Budi Santoso'],
]);

it('seeds submissions the admin can approve', function () {
    Notification::fake();
    $admin = User::where('role', 'admin')->sole();

    EventSubmission::with('event')->where('status', 'pending')->get()->each(
        fn (EventSubmission $submission) => app(EventSubmissionService::class)->approve($admin, $submission->event, [$submission->id => $submission->version()]),
    );

    expect(EventSubmission::where('status', 'pending')->count())->toBe(0);
});

it('seeds a member of two teams and an open invitation', function () {
    $rina = User::where('email', 'rina.wulandari@dummyuniversity.ac.id')->sole();
    $siti = User::where('email', 'siti.rahma@student.dummyuniversity.ac.id')->sole();

    expect($rina->activeTeams->pluck('name')->all())->toBe(['Badan Eksekutif Mahasiswa', 'Himpunan Mahasiswa Informatika'])
        ->and($siti->activeTeams)->toBeEmpty()
        ->and($siti->teamMemberships)->toHaveCount(1);
});

it('logs who created and cancelled each event', function () {
    Event::with('publicationSubmission')->get()->each(function (Event $event) {
        $logs = AuditLog::where('subject_type', 'event')->where('subject_id', $event->id)->orderBy('created_at')->get();

        expect($logs->pluck('action')->all())->toBe($event->cancelled_at === null ? ['event.created'] : ['event.created', 'event.cancelled'])
            ->and($logs->first()->actor_id)->toBe($event->publicationSubmission->submitted_by)
            ->and($logs->first()->created_at->equalTo($event->created_at))->toBeTrue();
    });
});

it('seeds an organizer that has not set a password', function () {
    $organizer = User::where('email', 'ukm.fotografi@dummyuniversity.ac.id')->firstOrFail();

    expect($organizer->role)->toBe('organizer')
        ->and($organizer->email_verified_at)->toBeNull();
});

it('registers only verified participants who match the event audience', function () {
    $allowed = [
        'students' => ['student'],
        'campus' => ['student', 'staff'],
        'public' => ['student', 'staff', 'public'],
    ];

    Registration::with(['event', 'user'])->get()->each(function (Registration $registration) use ($allowed) {
        expect($registration->user->role)->toBe('participant')
            ->and($registration->user->email_verified_at)->not->toBeNull()
            ->and($allowed[$registration->event->audience])->toContain($registration->user->participant_type)
            ->and($registration->created_at->lt($registration->event->registration_closes_at))->toBeTrue();
    });
});

it('has no overlapping registrations per participant', function () {
    Registration::with('event')->get()->groupBy('user_id')->each(function ($registrations) {
        $events = $registrations->pluck('event')->values();

        foreach ($events as $i => $first) {
            foreach ($events->slice($i + 1) as $second) {
                $overlaps = $first->starts_at->lt($second->ends_at) && $second->starts_at->lt($first->ends_at);

                expect($overlaps)->toBeFalse();
            }
        }
    });
});

it('seeds reviews with and without a name, only from attendees inside the review window', function () {
    $reviews = Review::with('attendance.event')->get();

    expect($reviews->countBy(fn (Review $review) => $review->is_anonymous ? 'anonymous' : 'named')->all())->toEqual(['named' => 4, 'anonymous' => 2]);

    $reviews->each(function (Review $review) {
        $event = $review->attendance->event;

        expect($review->created_at->gte($event->review_opens_at))->toBeTrue()
            ->and($review->created_at->lte($event->review_closes_at))->toBeTrue();
    });
});

it('seeds enough upcoming events for a second page on Beranda', function () {
    $upcoming = Event::query()->status('upcoming')
        ->withCount(['registrations as registered_count' => fn ($query) => $query->where('status', 'registered')])
        ->get();

    expect($upcoming)->toHaveCount(13)
        ->and($upcoming->filter(fn (Event $event) => ! $event->registrationOpen()))->toHaveCount(1)
        ->and($upcoming->filter(fn (Event $event) => $event->seatSummary()['tone'] === 'low'))->toHaveCount(1);
});

it('seeds an open event that conflicts with a registration of Budi', function () {
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();
    $event = Event::where('title', 'Kuliah Umum Kecerdasan Buatan')->firstOrFail();
    $service = app(RegistrationService::class);

    expect($event->registrationOpen())->toBeTrue()
        ->and($event->registrations()->count())->toBe(0)
        ->and($service->conflictsFor($budi, $event)->pluck('title')->all())->toBe(['Seminar Karier: Siap Kerja di Era Digital'])
        ->and($service->actionFor($budi, $event)['state'])->toBe('conflict');
});

it('seeds a full event whose waitlist gives Nadia the seat of Budi', function () {
    Notification::fake();
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();
    $nadia = User::where('email', 'nadia.putri@student.dummyuniversity.ac.id')->firstOrFail();
    $event = Event::where('title', 'Workshop Laravel untuk Pemula')->firstOrFail();
    $service = app(RegistrationService::class);

    expect($service->actionFor($nadia, $event))->state->toBe('waitlisted')->waitlistNumber->toBe(1);

    $service->cancel($budi, $event);

    expect($service->actionFor($nadia, $event)['state'])->toBe('registered');
});

it('seeds every attendance state in the Riwayat of Budi', function () {
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();

    $this->actingAs($budi)
        ->get(route('my-events.index', ['tab' => 'riwayat']))
        ->assertSee('Kegiatan dibatalkan')
        ->assertSee('Belum tercatat')
        ->assertSee('Hadir');

    $registrations = $budi->registrations()->with('event')->get()->keyBy('event.title');

    expect($registrations['Webinar Kewirausahaan Mahasiswa']->event->cancelled_at)->not->toBeNull()
        ->and($registrations['Workshop Public Speaking']->event->status)->toBe('finished')
        ->and($registrations['Workshop Public Speaking']->findAttendance())->toBeNull();
});

it('seeds people who came without registering, with and without an account', function () {
    $agus = User::where('email', 'agus.wijaya@student.dummyuniversity.ac.id')->firstOrFail();
    $hmif = User::where('email', 'hmif@dummyuniversity.ac.id')->firstOrFail();

    $this->actingAs($agus)->get(route('my-events.index', ['tab' => 'riwayat']))->assertSeeInOrder(['Kompetisi Desain Poster', 'Hadir tanpa pendaftaran', 'Beri ulasan']);

    $this->actingAs($hmif)
        ->get(route('manage.events.attendance', Event::where('title', 'Workshop Docker untuk Pemula')->firstOrFail()))
        ->assertSeeInOrder(['Hartono', 'Tanpa akun, Fakultas Teknik', 'Rina Wulandari']);
});

it('seeds late attendance that waits, was approved, was rejected and can still be submitted', function () {
    $submissions = LateAttendanceSubmission::with('registration.user', 'registration.event')->get()->keyBy('status');

    expect($submissions)->toHaveCount(3)
        ->and($submissions['approved']->registration->user->name)->toBe('Agus Wijaya')
        ->and($submissions['pending']->registration->user->name)->toBe('Siti Rahma')
        ->and($submissions['pending']->registration->event->attendanceEditable())->toBeTrue()
        ->and($submissions['rejected']->registration->user->name)->toBe('Nadia Putri');

    foreach ($submissions as $submission) {
        expect($submission->registration->findAttendance()?->source)->toBe($submission->status === 'approved' ? 'late_submission' : null)
            ->and($submission->created_at->lte(now()))->toBeTrue();
        Storage::disk('local')->assertExists($submission->proof_path);
    }

    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();
    $event = Event::where('title', 'Bincang Alumni: Karier di Bidang Teknologi')->firstOrFail();

    $this->actingAs($budi)->get(route('events.late-attendance.show', $event))->assertOk()->assertSee('Bukti kehadiran');
});

it('seeds a review Budi can still change and reviews an admin can delete', function () {
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();
    $admin = User::where('role', 'admin')->sole();
    $open = Event::where('title', 'Kompetisi Desain Poster')->firstOrFail();
    $ended = Event::where('title', 'Workshop Public Speaking')->firstOrFail();

    $this->actingAs($budi)->get(route('events.show', $open))->assertSee('Ubah ulasan');
    $this->actingAs($admin)->get(route('manage.events.reviews', $open))->assertSee('Budi Santoso, <time', false)->assertDontSee('delete-review-');
    $this->actingAs($admin)->get(route('manage.events.reviews', $ended))
        ->assertSee('Siti Rahma, <time', false)
        ->assertSee('Anonim, <time', false)
        ->assertDontSee('Agus Wijaya')
        ->assertSee('delete-review-');
});

it('seeds notifications whose pages open', function () {
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();

    expect($budi->notifications()->count())->toBe(4)
        ->and($budi->unreadNotificationsCount())->toBe(2);

    DatabaseNotification::get()->each(function (DatabaseNotification $notification) {
        $this->actingAs(User::findOrFail($notification->notifiable_id))
            ->followingRedirects()
            ->put(route('notifications.open', $notification->id))
            ->assertOk()
            ->assertDontSee('Kegiatan ini sudah tidak ada.')
            ->assertDontSee('Tidak ada pengajuan yang menunggu');
    });
});

it('seeds a participant who has not verified the email', function () {
    $dewi = User::where('email', 'dewi.anggraini@example.com')->firstOrFail();

    expect($dewi->role)->toBe('participant')
        ->and($dewi->participant_type)->toBe('public')
        ->and($dewi->email_verified_at)->toBeNull()
        ->and($dewi->registrations()->count())->toBe(0);
});

it('never registers more participants than the quota', function () {
    Event::withSummary()->get()->each(
        fn (Event $event) => expect($event->registered_count)->toBeLessThanOrEqual($event->quota),
    );
});

it('gives an attendance code to every event with attended registrations', function () {
    $events = Event::has('attendances')->get();

    expect($events)->not->toBeEmpty();

    $events->each(fn (Event $event) => expect($event->attendance_code)->not->toBeNull());
});

it('gives no attendance code to upcoming events', function () {
    $upcoming = Event::query()->status('upcoming')->get();

    expect($upcoming)->not->toBeEmpty();

    $upcoming->each(fn (Event $event) => expect($event->attendance_code)->toBeNull());
});

it('keeps every attended timestamp within the event schedule and not in the future', function () {
    $now = now();
    // Approved late attendance has the time of the approval.
    $attended = Attendance::with('event')->where('source', '!=', 'late_submission')->get();

    expect($attended)->not->toBeEmpty();

    $attended->each(function (Attendance $attendance) use ($now) {
        expect($attendance->attended_at->lte($now))->toBeTrue()
            ->and($attendance->attended_at->gte($attendance->event->starts_at))->toBeTrue()
            ->and($attendance->attended_at->lte($attendance->event->ends_at))->toBeTrue();
    });
});

it('seeds one ongoing event with an attendance code for Budi and Siti', function () {
    $ongoing = Event::query()->status('ongoing')->get();

    expect($ongoing)->toHaveCount(1);

    $event = $ongoing->first();
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();
    $siti = User::where('email', 'siti.rahma@student.dummyuniversity.ac.id')->firstOrFail();

    $budiRegistration = $event->registrations()->whereBelongsTo($budi)->first();
    $sitiRegistration = $event->registrations()->whereBelongsTo($siti)->first();

    expect($event->attendance_code)->not->toBeNull()
        ->and($budiRegistration)->not->toBeNull()
        ->and($budiRegistration->status)->toBe('registered')
        ->and($budiRegistration->findAttendance())->toBeNull()
        ->and($sitiRegistration)->not->toBeNull()
        ->and($sitiRegistration->status)->toBe('registered')
        ->and($sitiRegistration->findAttendance())->not->toBeNull();
});
