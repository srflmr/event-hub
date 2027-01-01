<?php

use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\TeamInvitationDeclined;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2026-12-20 19:30:00');
    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan Mahasiswa Informatika']);
    $this->participant = User::factory()->student()->create(['name' => 'Budi Santoso']);
    $this->invitation = TeamMember::factory()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->participant->id]);
});

it('shows invitations and active teams on the profile page', function () {
    $second = User::factory()->organizer()->create(['name' => 'UKM Fotografi']);
    TeamMember::factory()->create(['organizer_id' => $second->id, 'member_id' => $this->participant->id, 'accepted_at' => '2026-12-02 12:15:00']);

    $this->actingAs($this->participant)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Kelola data diri, kata sandi, dan keanggotaan tim.')
        ->assertSeeInOrder([
            'Tim penyelenggara', 'Undangan (1)', 'Himpunan Mahasiswa Informatika', '20 Des 2026 19.30 WIB', 'Terima undangan', 'Tolak undangan',
            'Anggota tim aktif (1)', 'UKM Fotografi', '2 Des 2026 12.15 WIB', 'Kegiatan yang dikelola',
        ])
        ->assertSee('href="'.route('manage.events.index', ['organizer' => $second->id]).'"', false);
});

it('hides the team section without an invitation or team', function (string $state) {
    $this->actingAs(User::factory()->{$state}()->create())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Kelola data diri dan kata sandi akun Anda.')
        ->assertDontSee('Tim penyelenggara');
})->with(['student', 'organizer', 'admin']);

it('accepts an invitation and opens event management', function () {
    $this->actingAs($this->participant)
        ->post(route('team-invitations.accept', $this->invitation))
        ->assertRedirect(route('profile.edit').'#team')
        ->assertSessionHas('success', 'Undangan diterima. Anda sekarang Anggota tim Himpunan Mahasiswa Informatika.');

    expect($this->invitation->fresh()->accepted_at->toDateTimeString())->toBe('2026-12-20 19:30:00');

    $this->actingAs($this->participant->fresh())->get(route('manage.events.index'))->assertOk();
    Notification::assertNothingSent();
});

it('declines an invitation, tells the organizer and allows a new invitation', function () {
    $this->actingAs($this->participant)
        ->delete(route('team-invitations.decline', $this->invitation))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('success', 'Undangan ditolak.');

    expect(TeamMember::count())->toBe(0);

    Notification::assertSentTo($this->organizer, TeamInvitationDeclined::class, function (TeamInvitationDeclined $notification) {
        return $notification->toMail($this->organizer)->subject === 'Undangan ditolak: Budi Santoso'
            && $notification->toArray($this->organizer) === ['participant_id' => $this->participant->id, 'message' => 'Undangan ditolak: Budi Santoso'];
    });

    $this->actingAs($this->organizer)->post(route('team.store'), ['email' => $this->participant->email])->assertSessionHas('success');
});

it('lets only the invited participant answer', function (string $method, string $route) {
    foreach ([User::factory()->student()->create(), $this->organizer, User::factory()->admin()->create()] as $user) {
        $this->actingAs($user)->{$method}(route($route, $this->invitation))->assertForbidden();
    }

    expect($this->invitation->fresh()->accepted_at)->toBeNull();
})->with([
    'accept' => ['post', 'team-invitations.accept'],
    'decline' => ['delete', 'team-invitations.decline'],
]);

it('refuses a second answer after accepting', function (string $method, string $route) {
    $this->invitation->forceFill(['accepted_at' => now()])->save();

    $this->actingAs($this->participant)->{$method}(route($route, $this->invitation))->assertForbidden();

    expect($this->invitation->fresh())->not->toBeNull();
})->with([
    'accept' => ['post', 'team-invitations.accept'],
    'decline' => ['delete', 'team-invitations.decline'],
]);

it('shows a not found page for a cancelled invitation', function () {
    $this->invitation->delete();

    $this->actingAs($this->participant)->post(route('team-invitations.accept', $this->invitation->id))->assertNotFound();
});

it('redirects guests to the login page', function () {
    $this->post(route('team-invitations.accept', $this->invitation))->assertRedirect(route('login'));
});

it('hides and refuses an invitation while the organizer is deactivated', function () {
    $this->organizer->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($this->participant);

    $this->get(route('profile.edit'))->assertOk()->assertDontSee('Tim penyelenggara');
    $this->post(route('team-invitations.accept', $this->invitation))->assertForbidden();
    $this->delete(route('team-invitations.decline', $this->invitation))->assertForbidden();

    $this->organizer->forceFill(['deactivated_at' => null])->save();
    $this->get(route('profile.edit'))->assertSee('Undangan (1)');
});
