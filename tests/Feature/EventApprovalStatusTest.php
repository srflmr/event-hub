<?php

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\TeamMember;
use App\Models\User;

beforeEach(function () {
    $this->organizer = User::factory()->organizer()->create();
    $this->event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved()->create(['title' => 'Seminar Tertunda', 'audience' => 'public']);
});

it('shows an unapproved event only to its managers', function () {
    $member = TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id])->member;

    $this->get(route('events.show', $this->event))->assertNotFound();
    $this->actingAs(User::factory()->student()->create())->get(route('events.show', $this->event))->assertNotFound();
    $this->actingAs(User::factory()->organizer()->create())->get(route('events.show', $this->event))->assertNotFound();

    foreach ([$this->organizer, $member, User::factory()->admin()->create()] as $manager) {
        $this->actingAs($manager)
            ->get(route('events.show', $this->event))
            ->assertOk()
            ->assertSee('Menunggu persetujuan admin')
            ->assertSee('Peserta belum bisa melihat kegiatan ini.');
    }
});

it('does not call an event waiting after its submission ended', function (string $status) {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved($status, 'Ruangan sudah dipakai.')->create();

    $this->actingAs($this->organizer)
        ->get(route('events.show', $event))
        ->assertSee('Belum disetujui')
        ->assertDontSee('Menunggu persetujuan admin');
})->with(['rejected', 'withdrawn', 'expired']);

it('leaves unapproved events out of Beranda', function (string $time, string $state) {
    Event::factory()->{$state}()->unapproved('rejected')->create(['title' => 'Kegiatan Ditolak']);
    Event::factory()->{$state}()->create(['title' => 'Kegiatan Terbit']);

    $this->get(route('home', ['time' => $time]))
        ->assertSee('Kegiatan Terbit')
        ->assertDontSee('Kegiatan Ditolak')
        ->assertDontSee('Seminar Tertunda');
})->with([['upcoming', 'upcoming'], ['finished', 'past']]);

it('refuses registrations for an unapproved event', function () {
    $this->actingAs(User::factory()->student()->create())
        ->post(route('events.registration.store', $this->event))
        ->assertSessionHas('error', 'Pendaftaran sudah ditutup.');

    expect(Registration::count())->toBe(0);
});

it('shows and filters the approval status in the event list', function (string $status, string $title, string $label) {
    Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved('rejected', 'Lengkapi syarat.')->create(['title' => 'Seminar Ditolak']);
    Event::factory()->for($this->organizer, 'organizer')->upcoming()->create(['title' => 'Seminar Terbit']);

    $response = $this->actingAs($this->organizer)->get(route('manage.events.index', ['status' => $status]))->assertOk();

    foreach (['Seminar Tertunda', 'Seminar Ditolak', 'Seminar Terbit'] as $other) {
        $other === $title ? $response->assertSee($other) : $response->assertDontSee($other);
    }

    $response->assertSee('">'.$label.'</span>', false);
})->with([
    'pending' => ['pending', 'Seminar Tertunda', 'Menunggu persetujuan'],
    'rejected' => ['rejected', 'Seminar Ditolak', 'Ditolak'],
    'upcoming' => ['upcoming', 'Seminar Terbit', 'Akan datang'],
]);

it('uses the latest answer after an event was submitted again', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->unapproved('rejected', 'Lengkapi syarat.')->create();
    EventSubmission::factory()->for($event)->create();

    expect($event->fresh()->approval_status)->toBe('pending')
        ->and(Event::query()->status('rejected')->count())->toBe(0);
});

it('shows the note of a rejected event and lets it be edited or deleted', function () {
    $event = Event::factory()->for($this->organizer, 'organizer')->past()->unapproved('rejected', 'Lengkapi syarat peserta.')->create();

    $this->actingAs($this->organizer)
        ->get(route('manage.events.show', $event))
        ->assertSee('Catatan admin: Lengkapi syarat peserta.')
        ->assertSee(route('manage.events.edit', $event))
        ->assertSee('id="delete-event-modal"', false)
        ->assertDontSee('id="cancel-event-modal"', false)
        ->assertDontSee('">Disetujui</span>', false);

    $this->actingAs($this->organizer)->get(route('manage.events.edit', $event))->assertOk();
    $this->actingAs($this->organizer)->post(route('manage.events.cancel', $event))->assertForbidden();
    $this->actingAs($this->organizer)->post(route('manage.events.attendance-code', $event))->assertForbidden();
    $this->actingAs($this->organizer)->delete(route('manage.events.destroy', $event))->assertSessionHas('success');

    $this->assertModelMissing($event);
});

it('counts only approved events as upcoming for admins', function () {
    Event::factory()->upcoming()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.index'))
        ->assertViewHas('summary', fn (array $summary) => $summary['events'] === 2 && $summary['upcoming'] === 1);
});
