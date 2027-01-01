<?php

use App\Models\AuditLog;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\TeamInvitationReceived;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan Mahasiswa Informatika']);
    $this->participant = User::factory()->student()->create(['name' => 'Budi Santoso', 'email' => 'budi.santoso@student.dummyuniversity.ac.id']);
});

it('shows the team page only to organizer accounts', function (string $state, bool $allowed) {
    $user = User::factory()->{$state}()->create();
    $response = $this->actingAs($user)->get(route('team.index'));

    $allowed ? $response->assertOk()->assertSee('Belum ada Anggota tim') : $response->assertForbidden();
    expect(str_contains($this->get(route('home'))->getContent(), 'href="'.route('team.index').'"'))->toBe($allowed);
})->with([
    'organizer' => ['organizer', true],
    'admin' => ['admin', false],
    'participant' => ['student', false],
]);

it('redirects guests to the login page', function () {
    $this->get(route('team.index'))->assertRedirect(route('login'));
});

it('forbids an active team member from managing the team', function () {
    $membership = TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->participant->id]);

    $this->actingAs($this->participant)->get(route('team.index'))->assertForbidden();
    $this->actingAs($this->participant)->post(route('team.store'), ['email' => 'siti@example.com'])->assertForbidden();
    $this->actingAs($this->participant)->delete(route('team.destroy', $membership))->assertForbidden();
});

it('lists active members before open invitations, without other teams', function () {
    $this->travelTo('2026-12-20 19:30:00');
    TeamMember::factory()->create(['organizer_id' => $this->organizer->id, 'member_id' => User::factory()->staff()->create(['name' => 'Siti Rahma'])->id]);
    $this->travelTo('2026-12-02 10:00:00');
    TeamMember::factory()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->participant->id, 'accepted_at' => '2026-12-02 12:15:00']);
    TeamMember::factory()->create(['member_id' => User::factory()->create(['name' => 'Anggota Unit Lain'])->id]);

    $this->actingAs($this->organizer)
        ->get(route('team.index'))
        ->assertOk()
        ->assertSee('Anggota tim ikut mengelola kegiatan Himpunan Mahasiswa Informatika.')
        ->assertSee('Daftar anggota (2)')
        ->assertSeeInOrder(['Budi Santoso', 'Mahasiswa', 'Aktif', '2 Des 2026', '10.00 WIB', '12.15 WIB', 'Keluarkan', 'Siti Rahma', 'Dosen/Staf', 'Diundang', '20 Des 2026', '19.30 WIB', '–', 'Batalkan undangan'])
        ->assertSee('Keluarkan Budi Santoso?')
        ->assertSee('Batalkan undangan Siti Rahma?')
        ->assertDontSee('Anggota Unit Lain');
});

it('invites a participant by email', function () {
    $this->actingAs($this->organizer)
        ->post(route('team.store'), ['email' => '  Budi.Santoso@Student.DummyUniversity.ac.id '])
        ->assertRedirect(route('team.index'))
        ->assertSessionHas('success', 'Undangan dikirim ke budi.santoso@student.dummyuniversity.ac.id.');

    $invitation = TeamMember::sole();

    expect($invitation->organizer_id)->toBe($this->organizer->id)
        ->and($invitation->member_id)->toBe($this->participant->id)
        ->and($invitation->accepted_at)->toBeNull()
        ->and(AuditLog::sole()->only(['actor_id', 'action', 'subject_type', 'subject_id', 'details']))->toBe([
            'actor_id' => $this->organizer->id,
            'action' => 'team_member.invited',
            'subject_type' => 'team_member',
            'subject_id' => $invitation->id,
            'details' => ['member_id' => $this->participant->id],
        ]);

    Notification::assertSentTo($this->participant, TeamInvitationReceived::class, function (TeamInvitationReceived $notification) {
        $mail = $notification->toMail($this->participant);

        return $mail->subject === 'Undangan Anggota tim: Himpunan Mahasiswa Informatika'
            && $mail->actionUrl === route('profile.edit').'#team'
            && $notification->toArray($this->participant)['message'] === 'Undangan Anggota tim: Himpunan Mahasiswa Informatika';
    });
});

it('gives one message for every account that cannot be invited', function (string $email) {
    User::factory()->organizer()->create(['email' => 'bem@dummyuniversity.ac.id']);
    User::factory()->admin()->create(['email' => 'admin@dummyuniversity.ac.id']);
    User::factory()->unverified()->create(['email' => 'belum@example.com']);
    User::factory()->create(['email' => 'nonaktif@example.com'])->forceFill(['deactivated_at' => now()])->save();

    $this->actingAs($this->organizer)
        ->from(route('team.index'))
        ->post(route('team.store'), ['email' => $email])
        ->assertRedirect(route('team.index'))
        ->assertSessionHasErrors(['email' => 'Akun peserta dengan email ini tidak ditemukan.']);

    expect(TeamMember::count())->toBe(0);
    Notification::assertNothingSent();
})->with(['tidak.ada@example.com', 'bem@dummyuniversity.ac.id', 'admin@dummyuniversity.ac.id', 'belum@example.com', 'nonaktif@example.com']);

it('refuses a participant who is already invited or active', function (?string $acceptedAt, string $message) {
    TeamMember::factory()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->participant->id, 'accepted_at' => $acceptedAt]);

    $this->actingAs($this->organizer)
        ->post(route('team.store'), ['email' => $this->participant->email])
        ->assertSessionHasErrors(['email' => $message]);

    expect(TeamMember::count())->toBe(1);
    Notification::assertNothingSent();
})->with([
    'invited' => [null, 'Peserta ini sudah diundang.'],
    'active' => ['2026-12-02 12:15:00', 'Peserta ini sudah menjadi Anggota tim.'],
]);

it('validates the email', function (mixed $email) {
    $this->actingAs($this->organizer)->post(route('team.store'), ['email' => $email])->assertSessionHasErrors('email');
})->with(['empty' => [''], 'not an email' => ['budi'], 'array' => [['budi@example.com']]]);

it('removes an active member', function () {
    $membership = TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->participant->id]);

    $this->actingAs($this->organizer)
        ->delete(route('team.destroy', $membership))
        ->assertRedirect(route('team.index'))
        ->assertSessionHas('success', 'Budi Santoso dikeluarkan dari tim.');

    expect(TeamMember::count())->toBe(0)
        ->and(AuditLog::sole()->action)->toBe('team_member.removed');
});

it('cancels an invitation', function () {
    $invitation = TeamMember::factory()->create(['organizer_id' => $this->organizer->id, 'member_id' => $this->participant->id]);

    $this->actingAs($this->organizer)
        ->delete(route('team.destroy', $invitation))
        ->assertSessionHas('success', 'Undangan dibatalkan.');

    expect(TeamMember::count())->toBe(0)
        ->and(AuditLog::sole()->action)->toBe('team_member.invitation_cancelled');
});

it('forbids removing a member of another team', function () {
    $membership = TeamMember::factory()->accepted()->create();

    $this->actingAs($this->organizer)->delete(route('team.destroy', $membership))->assertForbidden();

    expect(TeamMember::count())->toBe(1);
});

it('limits invitations to ten requests a minute', function () {
    foreach (range(1, 10) as $i) {
        $this->actingAs($this->organizer)->post(route('team.store'), ['email' => "tidak{$i}@example.com"]);
    }

    $this->actingAs($this->organizer)->post(route('team.store'), ['email' => $this->participant->email])->assertTooManyRequests();
});

it('shows members whose account is deactivated', function () {
    $organizer = User::factory()->organizer()->create();
    $member = User::factory()->student()->create(['deactivated_at' => now()]);
    TeamMember::factory()->accepted()->create(['organizer_id' => $organizer->id, 'member_id' => $member->id]);

    $this->actingAs($organizer)->get(route('team.index'))->assertSee('Akun nonaktif')->assertDontSee('>Aktif<', false);
});
