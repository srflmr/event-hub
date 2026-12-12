<?php

use App\Models\Event;
use App\Models\Faculty;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\RegistrationService;

beforeEach(function () {
    $this->seed();
});

it('seeds the expected accounts, faculties and events', function () {
    expect(User::where('role', 'admin')->count())->toBe(1)
        ->and(User::where('role', 'organizer')->count())->toBe(4)
        ->and(Faculty::count())->toBe(4)
        ->and(StudyProgram::count())->toBe(9);

    $fullEvents = Event::withCount('registrations')->get()
        ->filter(fn (Event $event) => $event->registrations_count === $event->quota);

    expect($fullEvents)->toHaveCount(1);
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

it('gives reviews only to attended registrations inside the review window', function () {
    $reviews = Review::with('registration.event')->get();

    expect($reviews)->not->toBeEmpty();

    $reviews->each(function (Review $review) {
        $event = $review->registration->event;
        $opensAt = $event->ends_at->copy()->addDay();

        expect($review->registration->attended_at)->not->toBeNull()
            ->and($review->created_at->gte($opensAt))->toBeTrue()
            ->and($review->created_at->lte($opensAt->copy()->addDays($event->review_period_days)))->toBeTrue();
    });
});

it('seeds enough upcoming events for a second page on Beranda', function () {
    $upcoming = Event::query()->status('upcoming')
        ->withCount(['registrations as registered_count' => fn ($query) => $query->where('status', 'registered')])
        ->get();

    expect($upcoming)->toHaveCount(16)
        ->and($upcoming->filter(fn (Event $event) => ! $event->registrationOpen()))->toHaveCount(1)
        ->and($upcoming->filter(fn (Event $event) => $event->seatSummary()['tone'] === 'menipis'))->toHaveCount(1);
});

it('seeds an open event that conflicts with a registration of Budi', function () {
    $budi = User::where('email', 'budi.santoso@student.dummyuniversity.ac.id')->firstOrFail();
    $event = Event::where('title', 'Kuliah Umum Kecerdasan Buatan')->firstOrFail();
    $service = app(RegistrationService::class);

    expect($event->registrationOpen())->toBeTrue()
        ->and($event->registrations()->count())->toBe(0)
        ->and($service->conflictFor($budi, $event)?->title)->toBe('Seminar Karier: Siap Kerja di Era Digital')
        ->and($service->actionFor($budi, $event)['state'])->toBe('conflict');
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
        ->and($registrations['Workshop Public Speaking']->attended_at)->toBeNull();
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
