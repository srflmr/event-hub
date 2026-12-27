<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\SeatReceived;
use App\Notifications\WaitlistEmptied;
use App\Services\EventSubmissionService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-06 10:00:00');
    $this->organizer = User::factory()->organizer()->create();
    $this->event = waitlistEvent($this->organizer);
});

/**
 * Create an event of the organizer on 16 December 2026 with an open waitlist.
 */
function waitlistEvent(User $organizer, array $attributes = []): Event
{
    return Event::factory()->for($organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'quota' => 1,
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        'waitlist_status' => 'open',
        ...$attributes,
    ]);
}

/**
 * Fill the event and put people in its waitlist.
 */
function fillWaitlist(Event $event, int $people): void
{
    Registration::factory()->for($event)->create();
    Registration::factory()->count($people)->for($event)->create(['status' => 'waitlisted']);
}

it('turns the waitlist on and off at once and records it', function (string $actor) {
    $event = waitlistEvent($this->organizer, ['waitlist_status' => 'off']);
    $user = match ($actor) {
        'organizer' => $this->organizer,
        'admin' => User::factory()->admin()->create(),
        'team member' => TeamMember::factory()->for($this->organizer, 'organizer')->create(['accepted_at' => now()])->member,
    };

    $this->actingAs($user)->get(route('manage.events.show', $event))
        ->assertSee('Nonaktif')
        ->assertSee('Peserta tidak bisa ikut antrean saat kuota penuh.')
        ->assertSee('Aktifkan antrean');
    $this->actingAs($user)->post(route('manage.events.waitlist.store', $event))
        ->assertRedirect(route('manage.events.show', $event))
        ->assertSessionHas('success', 'Antrean diaktifkan.');
    expect($event->fresh()->waitlist_status)->toBe('open')
        ->and(EventSubmission::count())->toBe(0)
        ->and(AuditLog::latest('id')->first())
        ->action->toBe('event.updated')
        ->details->toBe(['changes' => ['waitlist_status' => ['new' => 'open', 'old' => 'off']]]);

    $this->actingAs($user)->delete(route('manage.events.waitlist.destroy', $event))->assertSessionHas('success', 'Antrean dinonaktifkan.');
    expect($event->fresh()->waitlist_status)->toBe('off');
    Notification::assertNothingSent();
})->with(['organizer', 'admin', 'team member']);

it('closes a waitlist with people in it and keeps their places', function () {
    fillWaitlist($this->event, 2);

    $this->actingAs($this->organizer)->get(route('manage.events.show', $this->event))
        ->assertSee('2 peserta dalam antrean.')
        ->assertSee('Antrean berisi 2 peserta.')
        ->assertSee('Tutup antrean. Peserta yang sudah ada tetap di antrean.')
        ->assertSee('Kosongkan antrean. Semua peserta dikeluarkan dan diberi tahu.');
    $this->actingAs($this->organizer)->delete(route('manage.events.waitlist.destroy', $this->event), ['people' => 'keep'])
        ->assertSessionHas('success', 'Antrean ditutup.');

    expect($this->event->fresh()->waitlist_status)->toBe('closed')
        ->and($this->event->registrations()->where('status', 'waitlisted')->count())->toBe(2);
    Notification::assertNothingSent();

    $this->actingAs($this->organizer)->get(route('manage.events.show', $this->event))
        ->assertSee('Ditutup')
        ->assertSee('Aktifkan antrean')
        ->assertDontSee('stop-waitlist-modal');
});

it('empties a waitlist and tells the people in it', function () {
    fillWaitlist($this->event, 2);
    $people = $this->event->registrations()->waitlisted()->with('user')->get()->pluck('user');

    $this->actingAs($this->organizer)->delete(route('manage.events.waitlist.destroy', $this->event), ['people' => 'remove'])
        ->assertSessionHas('success', 'Antrean dinonaktifkan.');

    expect($this->event->fresh()->waitlist_status)->toBe('off')
        ->and($this->event->registrations()->pluck('status')->all())->toBe(['registered']);
    Notification::assertSentTo($people, WaitlistEmptied::class, fn (WaitlistEmptied $notification) => ! $notification->deadlinePassed);
    Notification::assertCount(2);
});

it('asks what happens to the people when someone joined meanwhile', function (array $data, string $message) {
    fillWaitlist($this->event, 1);

    $this->actingAs($this->organizer)
        ->from(route('manage.events.show', $this->event))
        ->followingRedirects()
        ->delete(route('manage.events.waitlist.destroy', $this->event), $data)
        ->assertSee($message);

    expect($this->event->fresh()->waitlist_status)->toBe('open');
})->with([
    'no choice' => [[], 'Antrean sudah berisi peserta. Pilih tutup atau kosongkan antrean.'],
    'unknown choice' => [['people' => 'all'], 'Antrean yang dipilih tidak valid.'],
]);

it('forbids setting the waitlist of others and of events that started or were not approved', function (string $case) {
    [$user, $event] = match ($case) {
        'participant' => [User::factory()->student()->create(), $this->event],
        'other organizer' => [User::factory()->organizer()->create(), $this->event],
        'started' => [$this->organizer, waitlistEvent($this->organizer, ['starts_at' => '2026-12-06 09:00:00', 'registration_closes_at' => '2026-12-05 09:00:00'])],
        'not approved' => [$this->organizer, waitlistEvent($this->organizer, ['approved_at' => null])],
    };

    $this->actingAs($user)->post(route('manage.events.waitlist.store', $event))->assertForbidden();
    $this->actingAs($user)->delete(route('manage.events.waitlist.destroy', $event))->assertForbidden();
})->with(['participant', 'other organizer', 'started', 'not approved']);

it('hides the waitlist card once the event has started', function () {
    $this->travelTo('2026-12-16 13:00:00');

    $this->actingAs($this->organizer)->get(route('manage.events.show', $this->event))->assertDontSee('event-waitlist-title');
});

it('sets the waitlist in the form until the event is approved', function () {
    $this->actingAs($this->organizer)->get(route('manage.events.create'))->assertSee('Aktifkan antrean saat kuota penuh')->assertDontSee('Antrean diatur di tab Ringkasan.');
    $this->actingAs($this->organizer)->get(route('manage.events.edit', $this->event))->assertDontSee('Aktifkan antrean saat kuota penuh')->assertSee('Antrean diatur di tab Ringkasan.');

    $new = waitlistEvent($this->organizer, ['approved_at' => null, 'format' => 'offline', 'location' => 'Aula', 'contact_phone' => '+6281234567890']);
    EventSubmission::factory()->for($new)->create(['type' => 'create']);
    $form = [
        ...$new->only(['title', 'category', 'description', 'format', 'location', 'quota', 'audience', 'contact_name', 'contact_phone', 'review_period_days']),
        'starts_at' => '2026-12-16T13:00',
        'ends_at' => '2026-12-16T16:00',
        'registration_closes_at' => '2026-12-15T23:59',
    ];

    $this->actingAs($this->organizer)->get(route('manage.events.edit', $new))->assertSeeInOrder(['id="waitlist"', 'checked', 'Aktifkan antrean saat kuota penuh'], false);
    $this->actingAs($this->organizer)->put(route('manage.events.update', $new), $form)->assertSessionHas('success', 'Perubahan disimpan.');
    expect($new->fresh()->waitlist_status)->toBe('off');

    $this->actingAs($this->organizer)->post(route('manage.events.store'), [...$form, 'waitlist' => '1'])->assertSessionHas('success', 'Kegiatan diajukan.');
    expect(Event::latest('id')->first()->waitlist_status)->toBe('open');
});

it('ignores the waitlist of a form that was opened before the approval', function () {
    $result = app(EventSubmissionService::class)->save($this->organizer, $this->event, ['quota' => 1, 'waitlist_status' => 'off']);

    expect($result)->toBe('unchanged')->and($this->event->fresh()->waitlist_status)->toBe('open');
});

it('empties waitlists every minute once registration has closed', function () {
    $scheduled = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains($event->command, 'waitlists:empty-expired'));
    expect($scheduled?->expression)->toBe('* * * * *');

    $cancelled = waitlistEvent($this->organizer, ['cancelled_at' => '2026-12-06 09:00:00']);
    $later = waitlistEvent($this->organizer, ['registration_closes_at' => '2026-12-16 10:00:00']);

    foreach ([$this->event, $cancelled, $later] as $event) {
        fillWaitlist($event, 1);
    }

    $person = $this->event->registrations()->waitlisted()->first()->user;

    $this->artisan('waitlists:empty-expired')->expectsOutput('Emptied waitlists: 0')->assertSuccessful();
    $this->travelTo('2026-12-15 23:59:00');
    $this->artisan('waitlists:empty-expired')->expectsOutput('Emptied waitlists: 1')->assertSuccessful();
    $this->artisan('waitlists:empty-expired')->expectsOutput('Emptied waitlists: 0')->assertSuccessful();

    expect($this->event->registrations()->pluck('status')->all())->toBe(['registered'])
        ->and($cancelled->registrations()->count())->toBe(2)
        ->and($later->registrations()->count())->toBe(2);
    Notification::assertCount(1);
    Notification::assertSentTo($person, WaitlistEmptied::class, fn (WaitlistEmptied $notification) => $notification->deadlinePassed);
});

it('gives free seats when registration opens again before the waitlist was emptied', function () {
    fillWaitlist($this->event, 1);
    $person = $this->event->registrations()->waitlisted()->first()->user;
    $this->event->registrations()->where('status', 'registered')->delete();
    $this->travelTo('2026-12-15 23:59:30');

    app(EventSubmissionService::class)->save(User::factory()->admin()->create(), $this->event, [
        'quota' => 1,
        'audience' => $this->event->audience,
        'registration_closes_at' => '2026-12-16 10:00:00',
    ]);

    Notification::assertSentTo($person, SeatReceived::class);
});

it('says why the waitlist was emptied', function (bool $deadlinePassed, string $reason) {
    $event = waitlistEvent($this->organizer, ['title' => 'Seminar [Karier](https://example.com)']);
    $notification = new WaitlistEmptied($event, $deadlinePassed);
    $user = User::factory()->create();
    $mail = $notification->toMail($user);

    expect($mail->subject)->toBe('Antrean dikosongkan: Seminar [Karier](https://example.com)')
        ->and($notification->toArray($user))->toBe(['event_id' => $event->id, 'message' => $mail->subject])
        ->and($mail->introLines[0])->toBe($reason)
        ->and((string) $mail->render())->toContain('Anda tidak mendapat kursi di kegiatan ini.')
        ->not->toContain('href="https://example.com"');
})->with([
    'by a manager' => [false, 'Penyelenggara mengosongkan antrean kegiatan berikut.'],
    'after the deadline' => [true, 'Batas pendaftaran kegiatan berikut sudah lewat, jadi antreannya dikosongkan.'],
]);
