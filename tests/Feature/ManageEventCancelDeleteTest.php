<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventChanged;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
});

/**
 * Create an event of the given status for the organizer.
 */
function managedEvent(User $organizer, string $status = 'upcoming', array $attributes = []): Event
{
    $factory = Event::factory()->for($organizer, 'organizer');

    return match ($status) {
        'upcoming' => $factory->upcoming()->create($attributes),
        'ongoing' => $factory->create(['starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), ...$attributes]),
        'finished' => $factory->past()->create($attributes),
        'cancelled' => $factory->upcoming()->cancelled()->create($attributes),
    };
}

// Cancel

it('cancels an event and tells registered and waitlisted participants', function (string $status) {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer, $status);
    $registered = Registration::factory()->for($event)->create()->user;
    $waitlisted = Registration::factory()->for($event)->create(['status' => 'waitlisted'])->user;
    $bystander = User::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('manage.events.cancel', $event))
        ->assertRedirect(route('manage.events.show', $event))
        ->assertSessionHas('success', 'Kegiatan dibatalkan.');

    expect($event->fresh()->cancelled_at)->not->toBeNull();

    foreach ([$registered, $waitlisted] as $participant) {
        Notification::assertSentToTimes($participant, EventChanged::class, 1);
        Notification::assertSentTo($participant, EventChanged::class, fn (EventChanged $notification) => $notification->cancelled === true);
    }

    Notification::assertNotSentTo($bystander, EventChanged::class);
})->with(['upcoming', 'ongoing']);

it('builds the event change email for a cancellation', function () {
    $event = managedEvent(User::factory()->organizer()->create(), 'upcoming', ['title' => 'Seminar Karier']);
    $participant = User::factory()->create();

    $notification = new EventChanged($event, cancelled: true);
    $mail = $notification->toMail($participant);

    expect($mail->subject)->toBe('Kegiatan dibatalkan: Seminar Karier')
        ->and((string) $mail->render())->toContain('Penyelenggara membatalkan kegiatan berikut. Pendaftaran dan antrean Anda tidak berlaku lagi.')
        ->and($notification->toArray($participant))->toBe([
            'event_id' => $event->id,
            'message' => 'Kegiatan dibatalkan: Seminar Karier',
        ]);
});

it('forbids cancelling finished and cancelled events', function (string $status) {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer, $status);
    $cancelledAt = $event->cancelled_at;

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('manage.events.cancel', $event))
        ->assertForbidden();

    expect($event->fresh()->cancelled_at?->toDateTimeString())->toBe($cancelledAt?->toDateTimeString());
    Notification::assertNothingSent();
})->with(['finished', 'cancelled']);

it('lets only admins cancel an event', function (string $state) {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer);

    $this->actingAs($state === 'owner' ? $organizer : User::factory()->{$state}()->create())
        ->post(route('manage.events.cancel', $event))
        ->assertForbidden();

    expect($event->fresh()->cancelled_at)->toBeNull();
})->with(['owner', 'organizer', 'staff']);

it('redirects guests away from cancel and delete', function () {
    $event = managedEvent(User::factory()->organizer()->create());

    $this->post(route('manage.events.cancel', $event))->assertRedirect(route('login'));
    $this->delete(route('manage.events.destroy', $event))->assertRedirect(route('login'));
});

it('limits cancelling to 10 a minute', function () {
    $admin = User::factory()->admin()->create();
    $events = Event::factory()->count(11)->upcoming()->create();

    foreach ($events->take(10) as $event) {
        $this->actingAs($admin)->post(route('manage.events.cancel', $event))->assertRedirect();
    }

    $this->actingAs($admin)
        ->post(route('manage.events.cancel', $events->last()))
        ->assertTooManyRequests();

    expect($events->last()->fresh()->cancelled_at)->toBeNull();
});

// Delete

it('deletes an event with its poster and returns to the event list', function () {
    $organizer = User::factory()->organizer()->create();
    Storage::disk('public')->put('posters/poster.jpg', 'poster');
    $event = managedEvent($organizer, 'upcoming', ['poster' => 'posters/poster.jpg']);

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('manage.events.destroy', $event))
        ->assertRedirect(route('manage.events.index'))
        ->assertSessionHas('success', 'Kegiatan dihapus.');

    $this->assertModelMissing($event);
    Storage::disk('public')->assertMissing('posters/poster.jpg');
});

it('returns an admin to Semua kegiatan after deleting', function () {
    $event = managedEvent(User::factory()->organizer()->create(), 'cancelled');

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('manage.events.destroy', $event))
        ->assertRedirect(route('manage.events.index'))
        ->assertSessionHas('success', 'Kegiatan dihapus.');

    $this->assertModelMissing($event);
});

it('forbids deleting an event with a registered or waitlisted participant', function (string $registrationStatus) {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer);
    Registration::factory()->for($event)->create(['status' => $registrationStatus]);

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('manage.events.destroy', $event))
        ->assertForbidden();

    $this->assertModelExists($event);
})->with(['registered', 'waitlisted']);

it('forbids deleting a finished event', function () {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer, 'finished');

    $this->actingAs(User::factory()->admin()->create())->delete(route('manage.events.destroy', $event))->assertForbidden();

    $this->assertModelExists($event);
});

it('forbids organizers from deleting an approved event', function (string $state) {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer);

    $this->actingAs($state === 'owner' ? $organizer : User::factory()->organizer()->create())
        ->delete(route('manage.events.destroy', $event))
        ->assertForbidden();

    $this->assertModelExists($event);
})->with(['owner', 'other organizer']);

// Show page actions

it('shows an admin the actions and notice that fit the event', function (string $status, bool $hasRegistrations, array $enabled, ?string $notice) {
    $event = managedEvent(User::factory()->organizer()->create(), $status);

    if ($hasRegistrations) {
        Registration::factory()->for($event)->create();
    }

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('manage.events.show', $event))->assertOk();

    $buttons = [
        'update' => [
            '<a class="btn btn-outline-primary" href="'.route('manage.events.edit', $event).'"><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</a>',
            '<button type="button" class="btn btn-outline-primary" disabled><i class="bi bi-pencil" aria-hidden="true"></i> Ubah</button>',
        ],
        'cancel' => [
            '<button type="button" class="btn btn-outline-danger d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#cancel-event-modal">Batalkan kegiatan</button>',
            '<button type="button" class="btn btn-outline-danger" disabled>Batalkan kegiatan</button>',
        ],
        'delete' => [
            '<button type="button" class="btn btn-danger d-none d-md-inline-block" data-bs-toggle="modal" data-bs-target="#delete-event-modal"><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>',
            '<button type="button" class="btn btn-danger" disabled><i class="bi bi-trash" aria-hidden="true"></i> Hapus</button>',
        ],
    ];

    foreach ($buttons as $ability => [$on, $off]) {
        $response->assertDontSee($off, false);
        in_array($ability, $enabled, true)
            ? $response->assertSee($on, false)
            : $response->assertDontSee($on, false);
    }

    $enabled === []
        ? $response->assertDontSee('eh-event-actions', false)
        : $response->assertSee('eh-event-actions', false);

    $menu = [
        'cancel' => '<button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#cancel-event-modal">Batalkan kegiatan</button>',
        'delete' => '<button type="button" class="dropdown-item text-danger" data-bs-toggle="modal" data-bs-target="#delete-event-modal">Hapus</button>',
    ];

    foreach ($menu as $ability => $item) {
        in_array($ability, $enabled, true)
            ? $response->assertSee($item, false)
            : $response->assertDontSee($item, false);
    }

    array_intersect(['cancel', 'delete'], $enabled) === []
        ? $response->assertDontSee('bi-three-dots', false)
        : $response->assertSee('<i class="bi bi-three-dots" aria-hidden="true"></i> Lainnya', false);

    in_array('cancel', $enabled, true)
        ? $response->assertSee('id="cancel-event-modal"', false)->assertSee('action="'.route('manage.events.cancel', $event).'"', false)
        : $response->assertDontSee('id="cancel-event-modal"', false);

    in_array('delete', $enabled, true)
        ? $response->assertSee('id="delete-event-modal"', false)->assertSee('action="'.route('manage.events.destroy', $event).'"', false)
        : $response->assertDontSee('id="delete-event-modal"', false);

    $notice === null
        ? $response->assertDontSee('<div class="alert alert-', false)
        : $response->assertSee('<div class="alert alert-', false)->assertSee($notice);
})->with([
    'upcoming without registrations' => ['upcoming', false, ['update', 'cancel', 'delete'], null],
    'upcoming with registrations' => ['upcoming', true, ['update', 'cancel'], 'Kegiatan ini sudah punya pendaftar atau antrean, jadi tidak bisa dihapus.'],
    'ongoing without registrations' => ['ongoing', false, ['cancel', 'delete'], null],
    'finished' => ['finished', false, [], 'Kegiatan sudah selesai, jadi tidak bisa diubah, dibatalkan, atau dihapus.'],
    'cancelled with registrations' => ['cancelled', true, [], 'Pendaftar dan peserta antrean sudah diberi tahu.'],
    'cancelled without registrations' => ['cancelled', false, ['delete'], 'Kegiatan dibatalkan pada '],
]);

it('names the event in the confirmation modals', function () {
    $organizer = User::factory()->organizer()->create();
    $event = managedEvent($organizer, 'upcoming', ['title' => 'Seminar Karier Digital']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.show', $event))
        ->assertSee('Batalkan kegiatan?')
        ->assertSee('Hapus kegiatan?')
        ->assertSee('aria-labelledby="cancel-event-modal-title"', false)
        ->assertSee('aria-labelledby="delete-event-modal-title"', false)
        ->assertSee('Seminar Karier Digital dan posternya dihapus permanen.')
        ->assertSee('name="_method" value="DELETE"', false);
});
