<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\ReviewDeleted;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-16 14:00:00');
    $this->organizer = User::factory()->organizer()->create();
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'quota' => 1,
        'audience' => 'students',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-16 12:30:00',
    ]);
    $this->user = User::factory()->student()->create(['name' => 'Siti Rahma', 'email' => 'siti.rahma@student.dummyuniversity.ac.id']);
    $this->page = route('manage.events.attendance', $this->event).'#record-attendance';
});

/**
 * The fields of a person without an account.
 */
function walkInForm(array $fields = []): array
{
    return ['email' => '', 'name' => 'Hartono', 'participant_type' => 'staff', 'institution' => 'Fakultas Teknik', ...$fields];
}

it('finds registered participants by name or email and shows who is present', function (string $search, array $names) {
    Registration::factory()->for($this->event)->for($this->user)->create();
    Registration::factory()->for($this->event)->for(User::factory()->create(['name' => 'Siti Aminah', 'email' => 'aminah@example.com']))->attended('2026-12-16 13:10:00')->create();
    Registration::factory()->for($this->event)->for(User::factory()->create(['name' => 'Siti Antre']))->create(['status' => 'waitlisted']);
    Registration::factory()->for(Event::factory()->for($this->organizer, 'organizer')->create())->for(User::factory()->create(['name' => 'Siti Lain']))->create();

    $response = $this->actingAs($this->organizer)->get(route('manage.events.attendance', [$this->event, 'search' => $search]))->assertOk();
    preg_match_all('/<li class="list-group-item.*?<\/li>/s', $response->getContent(), $items);

    expect(array_map(fn (string $item) => trim(preg_replace('/\s+/', ' ', strip_tags($item))), $items[0]))->toBe($names);
})->with([
    'name' => ['siti', ['Siti Aminah aminah@example.com Sudah hadir', 'Siti Rahma siti.rahma@student.dummyuniversity.ac.id Catat kehadiran']],
    'email' => ['aminah@', ['Siti Aminah aminah@example.com Sudah hadir']],
    'nobody' => ['zzz', []],
]);

it('explains an empty search and a search with too many results', function () {
    Registration::factory()->count(11)->for($this->event)->sequence(fn ($sequence) => ['user_id' => User::factory()->create(['name' => 'Peserta '.$sequence->index])])->create();
    $this->actingAs($this->organizer);

    $this->get(route('manage.events.attendance', $this->event))->assertDontSee('<ul class="list-group', false)->assertDontSee('Tidak ada peserta terdaftar yang cocok.');
    $this->get(route('manage.events.attendance', [$this->event, 'search' => 'zzz']))->assertSee('Tidak ada peserta terdaftar yang cocok.');
    $many = $this->get(route('manage.events.attendance', [$this->event, 'search' => 'Peserta']))->assertSee('Hanya 10 peserta yang tampil.');
    expect(substr_count($many->getContent(), '<li class="list-group-item'))->toBe(10);
});

it('records a registered participant and who did it', function (string $actor) {
    $registration = Registration::factory()->for($this->event)->for($this->user)->create();
    $recorder = match ($actor) {
        'organizer' => $this->organizer,
        'admin' => User::factory()->admin()->create(),
        'team member' => TeamMember::factory()->for($this->organizer, 'organizer')->create(['accepted_at' => now()])->member,
    };

    $this->actingAs($recorder)
        ->post(route('manage.events.attendance.store', [$this->event, $registration, 'search' => 'siti']))
        ->assertRedirect(route('manage.events.attendance', [$this->event, 'search' => 'siti']).'#record-attendance')
        ->assertSessionHas('recorded', 'Kehadiran Siti Rahma tercatat.');

    $attendance = $registration->findAttendance();

    expect($attendance)->source->toBe('manual')
        ->recorded_by->toBe($recorder->id)
        ->attended_at->toDateTimeString()->toBe('2026-12-16 14:00:00')
        ->and(AuditLog::sole())->action->toBe('attendance.created')->actor_id->toBe($recorder->id)->subject_id->toBe($attendance->id);

    $this->get(route('manage.events.attendance', [$this->event, 'search' => 'siti']))->assertSee('Kehadiran Siti Rahma tercatat.')->assertSee('Sudah hadir')->assertSee('Kehadiran (1)');
})->with(['organizer', 'admin', 'team member']);

it('lets a registered team member record their own attendance under their own name', function () {
    $member = TeamMember::factory()->for($this->organizer, 'organizer')->create(['accepted_at' => now()])->member;
    $registration = Registration::factory()->for($this->event)->for($member)->create();

    $this->actingAs($member)->post(route('manage.events.attendance.store', [$this->event, $registration]))->assertSessionHas('recorded');

    expect($registration->findAttendance()->recorded_by)->toBe($member->id)
        ->and(AuditLog::sole())->actor_id->toBe($member->id)->details->user_id->toBe($member->id);
});

it('refuses to record someone who is present or only in the waitlist', function (string $state, string $message) {
    $registration = $state === 'waitlisted'
        ? Registration::factory()->for($this->event)->for($this->user)->create(['status' => 'waitlisted'])
        : Registration::factory()->for($this->event)->for($this->user)->attended('2026-12-16 13:10:00')->create();
    $count = Attendance::count();

    $this->actingAs($this->organizer)
        ->from(route('manage.events.attendance', $this->event))
        ->post(route('manage.events.attendance.store', [$this->event, $registration]))
        ->assertRedirect(route('manage.events.attendance', $this->event))
        ->assertSessionHas('error', $message);

    expect(Attendance::count())->toBe($count);
})->with([
    'present' => ['present', 'Kehadiran Siti Rahma sudah tercatat.'],
    'waitlisted' => ['waitlisted', 'Siti Rahma belum terdaftar di kegiatan ini.'],
]);

it('adds a person without an account', function () {
    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), walkInForm())
        ->assertRedirect($this->page)
        ->assertSessionHas('recorded', 'Hartono ditambahkan ke daftar hadir.');

    expect(Attendance::sole())->user_id->toBeNull()
        ->name->toBe('Hartono')
        ->participant_type->toBe('staff')
        ->institution->toBe('Fakultas Teknik')
        ->source->toBe('manual')
        ->recorded_by->toBe($this->organizer->id)
        ->and(AuditLog::sole()->details)->toMatchArray(['user_id' => null, 'name' => 'Hartono']);
    Notification::assertNothingSent();

    $this->get(route('manage.events.show', $this->event))->assertSeeInOrder(['Hadir (terdaftar)', '0', 'Hadir (tanpa pendaftaran)', '1']);
});

it('links a person to the account with the same email and ignores the other fields', function () {
    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), walkInForm(['email' => ' SITI.Rahma@student.dummyuniversity.ac.id ', 'participant_type' => '']))
        ->assertSessionHas('recorded', 'Siti Rahma ditambahkan ke daftar hadir.');

    expect(Attendance::sole())->user_id->toBe($this->user->id)->name->toBeNull()->participant_type->toBeNull()->institution->toBeNull();
});

it('refuses an email that belongs to no active participant account', function (Closure $email) {
    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), walkInForm(['email' => $email->call($this)]))
        ->assertRedirect($this->page)
        ->assertSessionHasErrors(['email' => 'Akun peserta dengan email ini tidak ditemukan. Kosongkan email jika orang ini tidak punya akun.'])
        ->assertSessionHasInput('name', 'Hartono');

    expect(Attendance::count())->toBe(0);
})->with([
    'unknown' => [fn () => 'tidak.ada@example.com'],
    'organizer' => [fn () => $this->organizer->email],
    'unverified' => [fn () => User::factory()->unverified()->create()->email],
    'deactivated' => [fn () => User::factory()->create(['deactivated_at' => now()])->email],
]);

it('shows a registered participant in the search instead of adding them', function () {
    Registration::factory()->for($this->event)->for($this->user)->create();

    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), ['email' => $this->user->email])
        ->assertRedirect(route('manage.events.attendance', [$this->event, 'search' => $this->user->email]).'#record-attendance')
        ->assertSessionHasErrors(['email' => 'Siti Rahma sudah terdaftar. Catat kehadirannya di Peserta terdaftar.']);

    expect(Attendance::count())->toBe(0);
});

it('takes someone who is present out of the waitlist without a message', function () {
    Registration::factory()->for($this->event)->create();
    Registration::factory()->for($this->event)->for($this->user)->create(['status' => 'waitlisted']);
    $next = Registration::factory()->for($this->event)->create(['status' => 'waitlisted']);

    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), ['email' => $this->user->email])
        ->assertSessionHas('recorded');

    $this->assertDatabaseMissing('registrations', ['user_id' => $this->user->id]);
    expect($next->waitlistNumber())->toBe(1)
        ->and(AuditLog::sole()->details['left_waitlist'])->toBeTrue();
    Notification::assertNothingSent();
});

it('refuses an account that is already present', function () {
    Attendance::factory()->for($this->event)->for($this->user)->create();

    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), ['email' => $this->user->email])
        ->assertSessionHasErrors(['email' => 'Kehadiran Siti Rahma sudah tercatat.']);
});

it('validates a person without an account', function (array $fields, array $errors) {
    $this->actingAs($this->organizer)
        ->post(route('manage.events.attendance.walk-in', $this->event), walkInForm($fields))
        ->assertSessionHasErrors($errors);

    expect(Attendance::count())->toBe(0);
})->with([
    'no name' => [['name' => ''], ['name' => 'Isi nama lengkap jika orang ini tidak punya akun.']],
    'no type' => [['participant_type' => ''], ['participant_type' => 'Pilih jenis peserta jika orang ini tidak punya akun.']],
    'unknown type' => [['participant_type' => 'guest'], ['participant_type']],
    'invalid email' => [['email' => 'siti'], ['email']],
    'long institution' => [['institution' => str_repeat('a', 151)], ['institution']],
]);

it('forbids recording for others and outside the window', function (string $case) {
    $registration = Registration::factory()->for($this->event)->for($this->user)->create();
    $user = match ($case) {
        'participant' => $this->user,
        'other organizer' => User::factory()->organizer()->create(),
        default => $this->organizer,
    };
    $this->travelTo(match ($case) {
        'too early' => '2026-12-16 11:59:59',
        'too late' => '2026-12-24 16:00:01',
        default => now(),
    });

    if ($case === 'cancelled') {
        $this->event->forceFill(['cancelled_at' => now()])->save();
    }

    $this->actingAs($user)->post(route('manage.events.attendance.store', [$this->event, $registration]))->assertForbidden();
    $this->actingAs($user)->post(route('manage.events.attendance.walk-in', $this->event), walkInForm())->assertForbidden();
    expect(Attendance::count())->toBe(0);
})->with(['participant', 'other organizer', 'too early', 'too late', 'cancelled']);

it('removes a person who came without registering', function () {
    $attendance = Attendance::factory()->for($this->event)->walkIn()->create(['name' => 'Hartono']);

    $this->actingAs($this->organizer)->get(route('manage.events.attendance', $this->event))->assertSee('Hapus dari daftar hadir?');
    $this->actingAs($this->organizer)
        ->delete(route('manage.events.attendance.destroy', [$this->event, $attendance]))
        ->assertSessionHas('success', 'Hartono dihapus dari daftar hadir.');

    $this->assertModelMissing($attendance);
    expect(AuditLog::sole()->details['name'])->toBe('Hartono');
});

it('lets only an admin cancel the attendance of someone who wrote a review', function () {
    $this->travelTo('2026-12-18 09:00:00');
    $attendance = Registration::factory()->for($this->event)->for($this->user)->attended('2026-12-16 13:10:00')->create()->findAttendance();
    $review = Review::factory()->for($attendance)->create();

    $this->actingAs($this->organizer)->get(route('manage.events.attendance', $this->event))
        ->assertSee('data-bs-target="#cancel-attendance-', false)
        ->assertDontSee('mengulas')
        ->assertDontSee('Ulasannya ikut dihapus');
    $this->actingAs($this->organizer)->delete(route('manage.events.attendance.destroy', [$this->event, $attendance]))
        ->assertSessionHas('error', 'Peserta ini sudah mengulas. Hubungi admin untuk membatalkan kehadirannya.');
    $this->assertModelExists($review);
    Notification::assertNothingSent();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('manage.events.attendance', $this->event))->assertSee('Ulasannya ikut dihapus dan peserta diberi tahu.');
    $this->actingAs($admin)->delete(route('manage.events.attendance.destroy', [$this->event, $attendance]))
        ->assertSessionHas('success', 'Kehadiran Siti Rahma dibatalkan.');

    $this->assertModelMissing($attendance);
    $this->assertModelMissing($review);
    expect(AuditLog::orderBy('id')->pluck('action')->all())->toBe(['review.deleted', 'attendance.deleted']);
    Notification::assertSentTo($this->user, function (ReviewDeleted $notification) {
        return $notification->toArray($this->user)['message'] === 'Ulasan dihapus: Seminar Karier'
            && str_contains((string) $notification->toMail($this->user)->render(), 'Admin membatalkan kehadiran Anda di kegiatan berikut.');
    });
});

it('says how much attendance is deleted with an event', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('manage.events.show', $this->event))->assertSee('dihapus permanen.')->assertDontSee('ikut dihapus.');

    Attendance::factory()->count(2)->for($this->event)->walkIn()->create();
    $this->actingAs($admin)->get(route('manage.events.show', $this->event))->assertSee('Data kehadiran 2 orang ikut dihapus.');

    // An organizer can ask for the deletion until the start.
    $this->travelTo('2026-12-16 12:30:00');
    EventSubmission::factory()->for($this->event)->create(['type' => 'delete', 'changes' => null]);
    $this->actingAs($admin)->get(route('admin.event-submissions.show', $this->event))->assertSee('Data kehadiran 2 orang ikut dihapus.');
});

it('shows the attendance to a participant who came without registering', function () {
    Attendance::factory()->for($this->event)->for($this->user)->create(['source' => 'manual']);

    $page = fn () => $this->actingAs($this->user)->get(route('events.show', $this->event))->assertSee('Kehadiran Anda dicatat panitia.');
    $history = fn () => $this->actingAs($this->user)->get(route('my-events.index', ['tab' => 'riwayat']));

    $page()->assertSee('Kehadiran Anda tercatat.');
    $history()->assertDontSee('Seminar Karier');

    $this->travelTo('2026-12-18 09:00:00');
    $page()->assertSee('Kirim ulasan');
    $history()->assertSee('Riwayat (1)')->assertSeeInOrder(['Seminar Karier', 'Hadir tanpa pendaftaran', 'Hadir', 'Beri ulasan']);

    $this->actingAs($this->user)->post(route('events.review.store', $this->event), ['rating' => 5])->assertSessionHas('success');
    expect(Review::sole()->attendance->user_id)->toBe($this->user->id);
    $history()->assertSee('Ulasan terkirim');
});

it('shows the attendance before the start and keeps the registration', function () {
    $this->travelTo('2026-12-16 12:15:00');
    $registration = Registration::factory()->for($this->event)->for($this->user)->create();

    $this->actingAs($this->organizer)->post(route('manage.events.attendance.store', [$this->event, $registration]))->assertSessionHas('recorded');

    $this->actingAs($this->user)->get(route('events.show', $this->event))
        ->assertSee('Kehadiran Anda tercatat.')
        ->assertDontSee('Kehadiran Anda dicatat panitia.');
    $this->get(route('my-events.index'))->assertSeeInOrder(['Seminar Karier', 'Terdaftar', 'Hadir']);
});

it('does not let someone who is present register or join the waitlist', function (string $route) {
    $this->travelTo('2026-12-16 12:15:00');
    $this->event->forceFill(['waitlist_status' => 'open'])->save();
    Attendance::factory()->for($this->event)->for($this->user)->create();

    $this->actingAs($this->user)->get(route('events.show', $this->event))->assertDontSee('Daftar kegiatan');
    $this->actingAs($this->user)->post(route($route, $this->event))->assertSessionHas('error', 'Kehadiran Anda di kegiatan ini sudah tercatat.');
    expect(Registration::count())->toBe(0);
})->with(['events.registration.store', 'events.waitlist.store']);

it('hides the online link from someone who came without registering', function () {
    $this->event->forceFill(['format' => 'hybrid', 'online_url' => 'https://meet.example.com/seminar'])->save();
    Attendance::factory()->for($this->event)->for($this->user)->create();

    $this->actingAs($this->user)->get(route('events.show', $this->event))->assertDontSee('https://meet.example.com/seminar');
});
