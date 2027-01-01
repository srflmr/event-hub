<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\RegistrationReceived;
use App\Services\RegistrationService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan Mahasiswa Informatika']);
    $this->member = User::factory()->student()->create();
    TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->member->id]);
    $this->event = Event::factory()->for($this->organizer, 'organizer')->upcoming()->create(['title' => 'Seminar Karier']);
});

/**
 * Build a valid submission of the create event form.
 *
 * @return array<string, mixed>
 */
function teamEventForm(array $overrides = []): array
{
    $event = Event::factory()->upcoming()->make(['title' => 'Workshop Tim']);

    return [
        ...$event->only(['title', 'category', 'description', 'requirements', 'format', 'location', 'online_url', 'quota', 'audience', 'contact_name', 'contact_phone', 'review_period_days']),
        'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
        'registration_closes_at' => $event->registration_closes_at->format('Y-m-d\TH:i'),
        ...$overrides,
    ];
}

it('lets an active team member open every section of an event', function (string $route) {
    $this->actingAs($this->member)->get(route($route, $this->event))->assertOk();
})->with(['manage.events.show', 'manage.events.registrations', 'manage.events.attendance', 'manage.events.reviews', 'manage.events.edit']);

it('lets an active team member ask for a cancellation and logs the member', function () {
    $this->actingAs($this->member)
        ->post(route('manage.events.submissions.store', $this->event), ['type' => 'cancel'])
        ->assertRedirect(route('manage.events.show', $this->event));

    expect(EventSubmission::sole()->submitted_by)->toBe($this->member->id)
        ->and(AuditLog::sole()->actor_id)->toBe($this->member->id);
});

it('forbids invited participants, members of other teams and removed members', function (string $state) {
    $user = match ($state) {
        'invited' => TeamMember::factory()->create(['organizer_id' => $this->organizer->id])->member,
        'member of another team' => TeamMember::factory()->accepted()->create()->member,
        'removed member' => $this->member,
    };

    if ($state === 'removed member') {
        TeamMember::where('member_id', $this->member->id)->delete();
    }

    $this->actingAs($user)->get(route('manage.events.show', $this->event))->assertForbidden();
    $this->actingAs($user)->post(route('manage.events.cancel', $this->event))->assertForbidden();
    $this->actingAs($user)->get(route('manage.events.index', ['organizer' => $this->organizer->id]))->assertForbidden();
    $this->actingAs($user)->post(route('manage.events.store'), teamEventForm(['organizer' => $this->organizer->id]))->assertForbidden();

    expect($this->event->fresh()->cancelled_at)->toBeNull()
        ->and(Event::count())->toBe(1);
})->with(['invited', 'member of another team', 'removed member']);

it('hides the event list from participants without a team', function () {
    $participant = User::factory()->student()->create();

    $this->actingAs($participant)->get(route('manage.events.index'))->assertForbidden();
    $this->actingAs($participant)->get(route('home'))->assertDontSee('Kegiatan yang dikelola');
    $this->actingAs($this->member)->get(route('home'))->assertSee('Kegiatan yang dikelola')->assertSee('Kegiatan saya');
});

it('lists only the events of the organizer and shows no picker for one team', function () {
    Event::factory()->upcoming()->create(['title' => 'Kegiatan Unit Lain']);

    $this->actingAs($this->member)
        ->get(route('manage.events.index'))
        ->assertOk()
        ->assertSee('Akun penyelenggara: Himpunan Mahasiswa Informatika')
        ->assertSee('Seminar Karier')
        ->assertDontSee('Kegiatan Unit Lain')
        ->assertDontSee('organizer-picker')
        ->assertSee('href="'.route('manage.events.create', ['organizer' => $this->organizer->id]).'"', false);
});

it('lets a member of two teams pick the organizer', function () {
    $second = User::factory()->organizer()->create(['name' => 'UKM Fotografi']);
    TeamMember::factory()->accepted()->create(['organizer_id' => $second->id, 'member_id' => $this->member->id]);
    Event::factory()->for($second, 'organizer')->upcoming()->create(['title' => 'Lomba Foto']);

    // Without a choice the first organizer by name is shown.
    $this->actingAs($this->member)
        ->get(route('manage.events.index'))
        ->assertSee('organizer-picker')
        ->assertSee('Seminar Karier')
        ->assertDontSee('Lomba Foto');

    $this->actingAs($this->member)
        ->get(route('manage.events.index', ['organizer' => $second->id, 'search' => 'foto']))
        ->assertSee('Akun penyelenggara: UKM Fotografi')
        ->assertSee('Lomba Foto')
        ->assertDontSee('Seminar Karier')
        ->assertSee('<input type="hidden" name="organizer" value="'.$second->id.'">', false)
        ->assertSee('href="'.route('manage.events.index', ['organizer' => $second->id]).'">Hapus filter</a>', false);
});

it('creates an event for the chosen organizer', function () {
    $second = User::factory()->organizer()->create(['name' => 'UKM Fotografi']);
    TeamMember::factory()->accepted()->create(['organizer_id' => $second->id, 'member_id' => $this->member->id]);

    $this->actingAs($this->member)
        ->get(route('manage.events.create', ['organizer' => $second->id]))
        ->assertOk()
        ->assertSee('Akun penyelenggara: UKM Fotografi. Kolom bertanda * wajib diisi.')
        ->assertSee('<input type="hidden" name="organizer" value="'.$second->id.'">', false);

    $this->actingAs($this->member)
        ->post(route('manage.events.store'), teamEventForm(['organizer' => $second->id]))
        ->assertSessionHas('success');

    $event = Event::where('title', 'Workshop Tim')->sole();

    expect($event->organizer_id)->toBe($second->id)
        ->and(AuditLog::pluck('actor_id')->unique()->all())->toBe([$this->member->id]);
});

it('ignores a chosen organizer from an organizer account', function () {
    $other = User::factory()->organizer()->create();

    $this->actingAs($this->organizer)->post(route('manage.events.store'), teamEventForm(['organizer' => $other->id]));

    expect(Event::where('title', 'Workshop Tim')->sole()->organizer_id)->toBe($this->organizer->id);
});

it('leads a team member back to the list of the right organizer', function () {
    $list = route('manage.events.index', ['organizer' => $this->organizer->id]);

    $this->actingAs($this->member)->get(route('manage.events.show', $this->event))->assertSee('<a href="'.$list.'">Kegiatan yang dikelola</a>', false);
    $this->event->forceFill(['approved_at' => null])->save();
    $this->actingAs($this->member)->delete(route('manage.events.destroy', $this->event))->assertRedirect($list);
});

it('tells the organizer and its active team about a new registration', function () {
    $invited = TeamMember::factory()->create(['organizer_id' => $this->organizer->id])->member;
    $otherMember = TeamMember::factory()->accepted()->create()->member;

    app(RegistrationService::class)->register(User::factory()->student()->create(), $this->event);

    Notification::assertSentTo([$this->organizer, $this->member], RegistrationReceived::class);
    Notification::assertNotSentTo([$invited, $otherMember], RegistrationReceived::class);
});

it('lets a team member register for an event of the own organizer', function () {
    $this->actingAs($this->member)->post(route('events.registration.store', $this->event))->assertSessionHas('success');

    expect(Registration::sole()->user_id)->toBe($this->member->id);
});

it('lets team members manage and submit events while the organizer is deactivated', function () {
    $this->organizer->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($this->member);

    $this->get(route('manage.events.show', $this->event))->assertOk();
    $this->post(route('manage.events.store'), teamEventForm(['organizer' => $this->organizer->id]))->assertSessionHasNoErrors();

    $event = Event::where('title', 'Workshop Tim')->sole();
    expect($event->organizer_id)->toBe($this->organizer->id);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('admin.event-submissions.show', $event))->assertSee('Himpunan Mahasiswa Informatika <span class="eh-status eh-status-neutral">Akun nonaktif</span>', false);

    $this->organizer->forceFill(['deactivated_at' => null])->save();
    $this->get(route('admin.event-submissions.show', $event))->assertDontSee('Himpunan Mahasiswa Informatika <span class="eh-status eh-status-neutral">Akun nonaktif</span>', false);
});
