<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventPublished;
use App\Support\EventChange;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
});

/**
 * Build a valid event form submission, ten days from now.
 *
 * @return array<string, mixed>
 */
function eventForm(array $overrides = []): array
{
    $startsAt = now()->addDays(10)->setTime(13, 0);

    return [
        'title' => 'Workshop Laravel untuk Pemula',
        'category' => 'workshop',
        'description' => 'Belajar dasar Laravel dari nol.',
        'requirements' => 'Membawa laptop',
        'starts_at' => $startsAt->format('Y-m-d\TH:i'),
        'ends_at' => $startsAt->copy()->setTime(16, 0)->format('Y-m-d\TH:i'),
        'registration_closes_at' => $startsAt->copy()->subDay()->setTime(23, 59)->format('Y-m-d\TH:i'),
        'format' => 'offline',
        'location' => 'Lab Komputer 3, Gedung B',
        'online_url' => '',
        'quota' => '30',
        'audience' => 'public',
        'contact_name' => 'Budi',
        'contact_phone' => '0812-3456-7890',
        'review_period_days' => '7',
        ...$overrides,
    ];
}

/**
 * Build the form submission an unchanged edit form would send.
 *
 * @return array<string, mixed>
 */
function eventFormFrom(Event $event, array $overrides = []): array
{
    return [
        'title' => $event->title,
        'category' => $event->category,
        'description' => $event->description,
        'requirements' => $event->requirements,
        'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
        'registration_closes_at' => $event->registration_closes_at->format('Y-m-d\TH:i'),
        'format' => $event->format,
        'location' => $event->location,
        'online_url' => $event->online_url,
        'quota' => (string) $event->quota,
        'audience' => $event->audience,
        'contact_name' => $event->contact_name,
        'contact_phone' => $event->contact_phone_display,
        'review_period_days' => (string) $event->review_period_days,
        ...$overrides,
    ];
}

/**
 * Create an upcoming onsite event of the organizer, with minute-precise times.
 */
function formEvent(User $organizer, array $attributes = []): Event
{
    $startsAt = now()->addDays(5)->setTime(13, 0);

    return Event::factory()->for($organizer, 'organizer')->create([
        'format' => 'offline',
        'location' => 'Auditorium Utama',
        'online_url' => null,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->setTime(16, 0),
        'registration_closes_at' => $startsAt->copy()->subDay()->setTime(23, 59),
        'quota' => 30,
        'contact_phone' => '+6281234567890',
        'audience' => 'public',
        ...$attributes,
    ]);
}

// Create page

it('shows the create page to organizers and admins', function (string $state, string $label, string $note) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('manage.events.create'))
        ->assertOk()
        ->assertViewIs('manage.events.form')
        ->assertSee('Buat kegiatan - Event Hub')
        ->assertSee('<button type="submit" class="btn btn-primary">'.$label.'</button>', false)
        ->assertSee($note)
        ->assertSee('enctype="multipart/form-data"', false);
})->with([
    'organizer' => ['organizer', 'Ajukan kegiatan', 'Kegiatan tampil untuk peserta setelah disetujui admin.'],
    'admin' => ['admin', 'Simpan kegiatan', 'Kegiatan langsung tampil untuk peserta.'],
]);

it('forbids participants from the create page', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('manage.events.create'))
        ->assertForbidden();
});

it('redirects guests away from the create page and the store action', function () {
    $this->get(route('manage.events.create'))->assertRedirect(route('login'));
    $this->post(route('manage.events.store'), eventForm())->assertRedirect(route('login'));
});

it('forbids participants from storing events', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('manage.events.store'), eventForm())
        ->assertForbidden();

    expect(Event::count())->toBe(0);
});

// Edit page

it('shows the edit page with the saved values to the owner and an admin', function (string $actor) {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer, ['title' => 'Seminar Karier Digital']);
    $user = $actor === 'owner' ? $organizer : User::factory()->admin()->create();

    $this->actingAs($user)
        ->get(route('manage.events.edit', $event))
        ->assertOk()
        ->assertSee('Ubah kegiatan - Event Hub')
        ->assertSee('value="Seminar Karier Digital"', false)
        ->assertSee('value="'.$event->starts_at->format('Y-m-d\TH:i').'"', false)
        ->assertSee('value="'.$event->ends_at->format('Y-m-d\TH:i').'"', false)
        ->assertSee('value="'.$event->registration_closes_at->format('Y-m-d\TH:i').'"', false)
        ->assertSee('value="0812-3456-7890"', false)
        ->assertDontSee('jumlah pendaftar');
})->with(['owner', 'admin']);

it('names the button and its effect on the edit page', function (string $actor, string $approval, string $label, string $note) {
    $organizer = User::factory()->organizer()->create();
    $event = match ($approval) {
        'approved' => formEvent($organizer),
        default => Event::factory()->for($organizer, 'organizer')->upcoming()->unapproved($approval, 'Ruangan sudah dipakai.')->create(),
    };

    $this->actingAs($actor === 'owner' ? $organizer : User::factory()->admin()->create())
        ->get(route('manage.events.edit', $event))
        ->assertOk()
        ->assertSee('<button type="submit" class="btn btn-primary">'.$label.'</button>', false)
        ->assertSee($note);
})->with([
    'owner, approved' => ['owner', 'approved', 'Ajukan perubahan', 'Perubahan tampil ke peserta setelah disetujui admin.'],
    'owner, pending' => ['owner', 'pending', 'Simpan perubahan', 'Kegiatan tampil untuk peserta setelah disetujui admin.'],
    'owner, rejected' => ['owner', 'rejected', 'Ajukan kembali', 'Catatan admin: Ruangan sudah dipakai.'],
    'admin, approved' => ['admin', 'approved', 'Simpan perubahan', 'Perubahan langsung berlaku.'],
]);

it('shows the event list title in the breadcrumb of the form', function (string $state, string $label) {
    $user = User::factory()->{$state}()->create();
    $event = formEvent($state === 'organizer' ? $user : User::factory()->organizer()->create());
    $link = '<a href="'.route('manage.events.index').'">'.$label.'</a>';

    $this->actingAs($user)->get(route('manage.events.create'))->assertOk()->assertSee($link, false);
    $this->actingAs($user)->get(route('manage.events.edit', $event))->assertOk()->assertSee($link, false);
})->with([
    'organizer' => ['organizer', 'Kegiatan yang dikelola'],
    'admin' => ['admin', 'Semua kegiatan'],
]);

it('forbids the edit page to other organizers and for cancelled events', function () {
    $organizer = User::factory()->organizer()->create();

    $this->actingAs(User::factory()->organizer()->create())
        ->get(route('manage.events.edit', formEvent($organizer)))
        ->assertForbidden();

    $this->actingAs($organizer)
        ->get(route('manage.events.edit', formEvent($organizer, ['cancelled_at' => now()])))
        ->assertForbidden();
});

// Store

it('stores an event for organizers and admins', function (string $state) {
    $user = User::factory()->{$state}()->create();

    $response = $this->actingAs($user)->post(route('manage.events.store'), eventForm());

    $event = Event::sole();

    $response->assertRedirect(route('manage.events.show', $event))
        ->assertSessionHas('success', $state === 'admin' ? 'Kegiatan disimpan.' : 'Kegiatan diajukan.');

    expect($event->organizer_id)->toBe($user->id)
        ->and($event->title)->toBe('Workshop Laravel untuk Pemula')
        ->and($event->contact_phone)->toBe('+6281234567890')
        ->and($event->quota)->toBe(30)
        ->and($event->poster)->toBeNull()
        ->and($event->cancelled_at)->toBeNull()
        ->and($event->approved_at !== null)->toBe($state === 'admin')
        ->and($event->waitlist_status)->toBe('off');
})->with(['organizer', 'admin']);

it('saves the contact phone as +62', function (string $phone) {
    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm(['contact_phone' => $phone]))
        ->assertSessionHasNoErrors();

    expect(Event::sole()->contact_phone)->toBe('+6281234567890');
})->with(['0812-3456-7890', '62812 3456 7890', '+6281234567890']);

it('drops the online link of an onsite event', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm(['online_url' => 'https://meet.example.com/abc']))
        ->assertSessionHasNoErrors();

    expect(Event::sole()->online_url)->toBeNull();
});

it('drops the location of an online event', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm(['format' => 'online', 'online_url' => 'https://meet.example.com/abc']))
        ->assertSessionHasNoErrors();

    expect(Event::sole())
        ->location->toBeNull()
        ->online_url->toBe('https://meet.example.com/abc');
});

it('stores an online link of 500 characters', function () {
    $url = 'https://meet.example.com/'.str_repeat('a', 475);

    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm(['format' => 'online', 'online_url' => $url]))
        ->assertSessionHasNoErrors();

    expect(strlen($url))->toBe(500)
        ->and(Event::sole()->online_url)->toBe($url);
});

it('rejects an online link of 501 characters', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm([
            'format' => 'online',
            'online_url' => 'https://meet.example.com/'.str_repeat('a', 476),
        ]))
        ->assertSessionHasErrors('online_url');

    expect(Event::count())->toBe(0);
});

it('stores the poster on the public disk', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm(['poster' => UploadedFile::fake()->image('poster.jpg', 600, 800)]))
        ->assertSessionHasNoErrors();

    $poster = Event::sole()->poster;

    expect($poster)->toStartWith('posters/')->not->toBe('posters/poster.jpg');
    Storage::disk('public')->assertExists($poster);
});

it('rejects invalid event data', function (Closure $overrides, string $field) {
    $this->actingAs(User::factory()->organizer()->create())
        ->from(route('manage.events.create'))
        ->post(route('manage.events.store'), eventForm($overrides()))
        ->assertRedirect(route('manage.events.create'))
        ->assertSessionHasErrors($field);

    expect(Event::count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'title missing' => [fn () => ['title' => ''], 'title'],
    'category missing' => [fn () => ['category' => ''], 'category'],
    'description missing' => [fn () => ['description' => ''], 'description'],
    'start missing' => [fn () => ['starts_at' => ''], 'starts_at'],
    'end missing' => [fn () => ['ends_at' => ''], 'ends_at'],
    'registration close missing' => [fn () => ['registration_closes_at' => ''], 'registration_closes_at'],
    'format missing' => [fn () => ['format' => ''], 'format'],
    'quota missing' => [fn () => ['quota' => ''], 'quota'],
    'audience missing' => [fn () => ['audience' => ''], 'audience'],
    'contact name missing' => [fn () => ['contact_name' => ''], 'contact_name'],
    'contact phone missing' => [fn () => ['contact_phone' => ''], 'contact_phone'],
    'review period missing' => [fn () => ['review_period_days' => ''], 'review_period_days'],
    'title of 256 characters' => [fn () => ['title' => str_repeat('a', 256)], 'title'],
    'unknown category' => [fn () => ['category' => 'party'], 'category'],
    'unknown format' => [fn () => ['format' => 'virtual'], 'format'],
    'unknown audience' => [fn () => ['audience' => 'alumni'], 'audience'],
    'start in the past' => [fn () => [
        'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
        'ends_at' => now()->subDay()->addHours(2)->format('Y-m-d\TH:i'),
        'registration_closes_at' => now()->subDays(2)->format('Y-m-d\TH:i'),
    ], 'starts_at'],
    'end before start' => [fn () => ['ends_at' => now()->addDays(10)->setTime(12, 0)->format('Y-m-d\TH:i')], 'ends_at'],
    'registration close after start' => [fn () => ['registration_closes_at' => now()->addDays(10)->setTime(14, 0)->format('Y-m-d\TH:i')], 'registration_closes_at'],
    'registration close in the past' => [fn () => ['registration_closes_at' => now()->subHour()->format('Y-m-d\TH:i')], 'registration_closes_at'],
    'location missing for onsite' => [fn () => ['location' => ''], 'location'],
    'location missing for hybrid' => [fn () => ['format' => 'hybrid', 'location' => '', 'online_url' => 'https://meet.example.com/abc'], 'location'],
    'link missing for online' => [fn () => ['format' => 'online', 'location' => '', 'online_url' => ''], 'online_url'],
    'link missing for hybrid' => [fn () => ['format' => 'hybrid', 'online_url' => ''], 'online_url'],
    'http link' => [fn () => ['format' => 'online', 'online_url' => 'http://meet.example.com/abc'], 'online_url'],
    'quota 0' => [fn () => ['quota' => '0'], 'quota'],
    'quota 1001' => [fn () => ['quota' => '1001'], 'quota'],
    'review period 1' => [fn () => ['review_period_days' => '1'], 'review_period_days'],
    'review period 32' => [fn () => ['review_period_days' => '32'], 'review_period_days'],
    'landline phone' => [fn () => ['contact_phone' => '021-555-1234'], 'contact_phone'],
    'poster as PDF' => [fn () => ['poster' => UploadedFile::fake()->create('poster.pdf', 100, 'application/pdf')], 'poster'],
    'poster over 2 MB' => [fn () => ['poster' => UploadedFile::fake()->image('poster.jpg')->size(2049)], 'poster'],
]);

it('shows the Indonesian validation messages', function () {
    $this->actingAs(User::factory()->organizer()->create())
        ->post(route('manage.events.store'), eventForm([
            'title' => '',
            'ends_at' => now()->addDays(10)->setTime(12, 0)->format('Y-m-d\TH:i'),
            'location' => '',
            'contact_phone' => '021-555-1234',
        ]))
        ->assertSessionHasErrors([
            'title' => 'Kolom judul wajib diisi.',
            'ends_at' => 'Waktu selesai harus setelah waktu mulai.',
            'location' => 'Lokasi wajib diisi untuk kegiatan Onsite dan Hybrid.',
            'contact_phone' => 'Nomor kontak harus nomor ponsel Indonesia, misalnya 0812-3456-7890.',
        ]);
});

it('limits event creation to 10 a minute', function () {
    $organizer = User::factory()->organizer()->create();

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($organizer)->post(route('manage.events.store'), eventForm())->assertRedirect();
    }

    $this->actingAs($organizer)->post(route('manage.events.store'), eventForm())->assertTooManyRequests();

    expect(Event::count())->toBe(10);
});

// New event notification

it('sends the new event notification once to each eligible participant', function (string $audience, array $recipients) {
    $users = [
        'public' => User::factory()->publicParticipant()->create(),
        'staff' => User::factory()->staff()->create(),
        'student' => User::factory()->student()->create(),
        'organizer' => User::factory()->organizer()->create(),
        'admin' => User::factory()->admin()->create(),
        'unverified student' => User::factory()->student()->unverified()->create(),
        'deactivated student' => User::factory()->student()->create(['deactivated_at' => now()]),
    ];

    $this->actingAs($users['admin'])
        ->post(route('manage.events.store'), eventForm(['audience' => $audience]))
        ->assertSessionHasNoErrors();

    foreach ($users as $key => $user) {
        in_array($key, $recipients, true)
            ? Notification::assertSentToTimes($user, EventPublished::class, 1)
            : Notification::assertNotSentTo($user, EventPublished::class);
    }
})->with([
    'public' => ['public', ['public', 'staff', 'student']],
    'campus' => ['campus', ['staff', 'student']],
    'staff' => ['staff', ['staff']],
    'students' => ['students', ['student']],
]);

it('builds the new event email and in-app message with escaped user text', function () {
    $organizer = User::factory()->organizer()->create(['name' => 'UKM *Fotografi*']);
    $event = formEvent($organizer, [
        'title' => 'Seminar [x](https://evil.test)',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
    ]);
    $participant = User::factory()->create();

    $notification = new EventPublished($event);
    $mail = $notification->toMail($participant);
    $html = (string) $mail->render();

    expect($notification->via($participant))->toBe(['mail', 'database'])
        ->and($mail->subject)->toBe('Kegiatan baru: Seminar [x](https://evil.test)')
        ->and($mail->actionText)->toBe('Lihat kegiatan')
        ->and($mail->actionUrl)->toBe(route('events.show', $event))
        ->and($html)->not->toContain('href="https://evil.test"')
        ->and($html)->toContain('Seminar [x](https://evil.test)')
        ->and($html)->toContain('UKM *Fotografi* membuat kegiatan baru yang terbuka untuk Anda:')
        ->and($html)->toContain('Rabu, 16 Desember 2026 13.00–16.00 WIB')
        ->and($html)->toContain('Pendaftaran ditutup Selasa, 15 Desember 2026 23.59 WIB.')
        ->and($notification->toArray($participant))->toBe([
            'event_id' => $event->id,
            'message' => 'Kegiatan baru: Seminar [x](https://evil.test)',
        ]);
});

// Update

it('lets an admin update an event and tells registered and waitlisted participants only', function () {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer);
    $registered = Registration::factory()->for($event)->create()->user;
    $waitlisted = Registration::factory()->for($event)->create(['status' => 'waitlisted'])->user;
    $bystander = User::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['title' => 'Judul Baru', 'quota' => '40']))
        ->assertRedirect(route('manage.events.show', $event))
        ->assertSessionHas('success', 'Perubahan disimpan.');

    expect($event->fresh())
        ->title->toBe('Judul Baru')
        ->quota->toBe(40)
        ->organizer_id->toBe($organizer->id);

    foreach ([$registered, $waitlisted] as $participant) {
        Notification::assertSentToTimes($participant, EventChanged::class, 1);
        Notification::assertSentTo($participant, EventChanged::class, fn (EventChanged $notification) => $notification->toArray($participant)['message'] === 'Kegiatan diubah: Judul Baru (judul dan kuota berubah)');
    }

    Notification::assertNotSentTo($bystander, EventChanged::class);
    Notification::assertNotSentTo($organizer, EventChanged::class);
});

it('only widens the audience once someone registered or joined the waitlist', function (string $status) {
    $admin = User::factory()->admin()->create();
    $event = formEvent(User::factory()->organizer()->create(), ['audience' => 'campus']);
    $help = 'Sudah ada pendaftar atau antrean, jadi pilihan ini hanya bisa diperluas.';

    $this->actingAs($admin)->get(route('manage.events.edit', $event))->assertDontSee($help);

    Registration::factory()->for($event)->create(['status' => $status]);

    $html = $this->actingAs($admin)->get(route('manage.events.edit', $event))->assertSee($help)->getContent();

    foreach (['public' => false, 'campus' => false, 'staff' => true, 'students' => true] as $audience => $disabled) {
        preg_match('/<input type="radio" id="audience_'.$audience.'"[^>]*>/', $html, $input);
        expect(str_contains($input[0], 'disabled'))->toBe($disabled);
    }

    $this->actingAs($admin)
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['audience' => 'students']))
        ->assertSessionHasErrors(['audience' => 'Terbuka untuk hanya bisa diperluas, karena sudah ada pendaftar atau antrean.']);
    $this->actingAs($admin)
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['audience' => 'public']))
        ->assertSessionHasNoErrors();

    expect($event->fresh()->audience)->toBe('public');
})->with(['registered', 'waitlisted']);

it('checks the registrations again once the event is locked', function (array $changes, string $field) {
    $event = formEvent(User::factory()->organizer()->create(), ['audience' => 'campus', 'quota' => 30]);

    // Two participants register after the form was checked, just before the event is locked.
    app('events')->listen(TransactionBeginning::class, function () use ($event) {
        if (DB::table('registrations')->count() === 0) {
            DB::table('registrations')->insert(User::factory()->count(2)->make()->map(fn (User $user) => [
                'event_id' => $event->id,
                'user_id' => DB::table('users')->insertGetId([...$user->getAttributes(), 'password' => 'x']),
                'status' => 'registered',
            ])->all());
        }
    });

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, $changes))
        ->assertSessionHasErrors($field);

    expect($event->fresh())->quota->toBe(30)->audience->toBe('campus');
})->with([
    'quota below the registrations' => [['quota' => '1'], 'quota'],
    'narrower audience' => [['audience' => 'students'], 'audience'],
]);

it('does not mention registrations when an unknown audience is sent', function () {
    $event = formEvent(User::factory()->organizer()->create());

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['audience' => 'nobody']))
        ->assertSessionHasErrors('audience');

    expect(session('errors')->first('audience'))->not->toContain('diperluas');
});

it('sends nothing when nothing changed', function () {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer);
    Registration::factory()->for($event)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event))
        ->assertRedirect(route('manage.events.show', $event))
        ->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});

it('builds the event change email for a change', function () {
    $event = formEvent(User::factory()->organizer()->create(), [
        'title' => 'Seminar **Penting**',
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
    ]);
    $participant = User::factory()->create();

    $notification = new EventChanged($event, cancelled: false, fields: ['location', 'updated_at']);
    $mail = $notification->toMail($participant);
    $html = (string) $mail->render();

    expect($mail->subject)->toBe('Kegiatan diubah: Seminar **Penting** (lokasi berubah)')
        ->and($mail->actionText)->toBe('Lihat kegiatan')
        ->and($mail->actionUrl)->toBe(route('events.show', $event))
        ->and($html)->toContain('Penyelenggara mengubah informasi kegiatan berikut.')
        ->and($html)->toContain('Seminar **Penting**')
        ->and($html)->not->toContain('<strong>Penting</strong>')
        ->and($html)->toContain('Rabu, 16 Desember 2026 13.00–16.00 WIB')
        ->and($notification->toArray($participant))->toBe([
            'event_id' => $event->id,
            'message' => 'Kegiatan diubah: Seminar **Penting** (lokasi berubah)',
        ]);
});

it('says which fields of an event changed', function (array $fields, ?string $summary) {
    expect(EventChange::summary($fields))->toBe($summary);
})->with([
    'none of the form' => [['updated_at', 'waitlist_status'], null],
    'one' => [['audience'], 'pilihan Terbuka untuk berubah'],
    'two, in the order of the form' => [['ends_at', 'starts_at'], 'waktu mulai dan waktu selesai berubah'],
    'more' => [['title', 'quota', 'poster', 'updated_at'], '3 isian berubah'],
]);

it('does not mention registrants in the quota message when there are none', function () {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer);

    $this->actingAs($organizer)
        ->put(route('manage.events.update', $event), ['quota' => 0])
        ->assertSessionHasErrors(['quota' => 'Kolom kuota minimal bernilai 1.']);
});

it('keeps the quota at or above the registered count', function () {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer);
    Registration::factory()->count(3)->for($event)->create();
    Registration::factory()->for($event)->create(['status' => 'waitlisted']);

    $this->actingAs($organizer)
        ->get(route('manage.events.edit', $event))
        ->assertSee('min="3"', false)
        ->assertSee('Tidak boleh kurang dari jumlah pendaftar (3).');

    $this->actingAs($organizer)
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['quota' => '2']))
        ->assertSessionHasErrors(['quota' => 'Kuota tidak boleh kurang dari jumlah pendaftar (3).']);

    $this->actingAs($organizer)
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['quota' => '3']))
        ->assertSessionHasNoErrors();
});

it('forbids editing an event that has started', function (string $actor) {
    $organizer = User::factory()->organizer()->create();
    $startsAt = now()->subHour()->startOfMinute();
    $event = formEvent($organizer, [
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->copy()->addHours(3),
        'registration_closes_at' => $startsAt->copy()->subDay(),
    ]);
    $user = $actor === 'owner' ? $organizer : User::factory()->admin()->create();

    $this->actingAs($user)->get(route('manage.events.edit', $event))->assertForbidden();
    $this->actingAs($user)
        ->put(route('manage.events.update', $event), eventForm(['title' => 'Judul Baru']))
        ->assertForbidden();

    expect($event->fresh()->title)->not->toBe('Judul Baru');
})->with(['owner', 'admin']);

it('rejects moving the start into the past', function () {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer);

    $this->actingAs($organizer)
        ->put(route('manage.events.update', $event), eventFormFrom($event, [
            'starts_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'registration_closes_at' => now()->subDays(2)->format('Y-m-d\TH:i'),
        ]))
        ->assertSessionHasErrors(['starts_at' => 'Waktu mulai harus setelah saat ini.']);
});

it('replaces the poster and deletes the old file', function () {
    $organizer = User::factory()->organizer()->create();
    Storage::disk('public')->put('posters/old.jpg', 'old');
    $event = formEvent($organizer, ['poster' => 'posters/old.jpg']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.edit', $event))
        ->assertSee('Ganti poster (opsional)')
        ->assertSee('Hapus poster');

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['poster' => UploadedFile::fake()->image('new.png')]))
        ->assertSessionHasNoErrors();

    $poster = $event->fresh()->poster;

    expect($poster)->toStartWith('posters/')->not->toBe('posters/old.jpg');
    Storage::disk('public')->assertExists($poster);
    Storage::disk('public')->assertMissing('posters/old.jpg');
});

it('removes the poster when asked', function () {
    $organizer = User::factory()->organizer()->create();
    Storage::disk('public')->put('posters/old.jpg', 'old');
    $event = formEvent($organizer, ['poster' => 'posters/old.jpg']);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['remove_poster' => '1']))
        ->assertSessionHasNoErrors();

    expect($event->fresh()->poster)->toBeNull();
    Storage::disk('public')->assertMissing('posters/old.jpg');
});

it('keeps the poster when the edit form has no new one', function () {
    $organizer = User::factory()->organizer()->create();
    Storage::disk('public')->put('posters/old.jpg', 'old');
    $event = formEvent($organizer, ['poster' => 'posters/old.jpg']);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['title' => 'Judul Baru']))
        ->assertSessionHasNoErrors();

    expect($event->fresh()->poster)->toBe('posters/old.jpg');
    Storage::disk('public')->assertExists('posters/old.jpg');
});

it('forbids other organizers and participants from updating', function (string $state) {
    $event = formEvent(User::factory()->organizer()->create());

    $this->actingAs(User::factory()->{$state}()->create())
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['title' => 'Judul Baru']))
        ->assertForbidden();

    expect($event->fresh()->title)->not->toBe('Judul Baru');
})->with(['organizer', 'staff']);

it('limits event updates to 10 a minute', function () {
    $organizer = User::factory()->organizer()->create();
    $event = formEvent($organizer);

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($organizer)
            ->put(route('manage.events.update', $event), eventFormFrom($event, ['title' => "Judul {$i}"]))
            ->assertRedirect();
    }

    $this->actingAs($organizer)
        ->put(route('manage.events.update', $event), eventFormFrom($event, ['title' => 'Judul 10']))
        ->assertTooManyRequests();
});

// Dashboard

it('links Buat kegiatan on the dashboard to the create page', function () {
    $organizer = User::factory()->organizer()->create();

    $this->actingAs($organizer)
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSee('<a class="btn btn-primary" href="'.route('manage.events.create').'"><i class="bi bi-plus-lg" aria-hidden="true"></i> Buat kegiatan</a>', false);

    formEvent($organizer);

    $this->actingAs($organizer)
        ->get(route('manage.events.index'))
        ->assertSee('href="'.route('manage.events.create').'"', false)
        ->assertDontSee('Belum ada kegiatan');
});
