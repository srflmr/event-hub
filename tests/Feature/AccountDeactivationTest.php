<?php

use App\Exceptions\RegistrationRefused;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\SeatReceived;
use App\Services\AccountService;
use App\Services\RegistrationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
    $this->participant = User::factory()->student()->create(['name' => 'Budi Santoso']);
});

/**
 * Create an open event that starts in the given number of hours.
 */
function eventStartingIn(int $hours, array $attributes = []): Event
{
    return Event::factory()->create([
        'audience' => 'public',
        'quota' => 10,
        'starts_at' => now()->addHours($hours),
        'ends_at' => now()->addHours($hours + 2),
        'registration_closes_at' => now()->addHours($hours)->subMinutes(30),
        ...$attributes,
    ]);
}

it('deactivates and activates an account of every role', function (string $state) {
    $account = User::factory()->{$state}()->create(['name' => 'Akun Contoh']);

    $this->actingAs($this->admin)
        ->from(route('admin.accounts.index', ['search' => 'Contoh']))
        ->post(route('admin.accounts.deactivate', $account))
        ->assertRedirect(route('admin.accounts.index', ['search' => 'Contoh']))
        ->assertSessionHas('success', 'Akun Akun Contoh dinonaktifkan.');
    expect($account->fresh()->account_status)->toBe('inactive');

    $this->post(route('admin.accounts.reactivate', $account))->assertSessionHas('success', 'Akun Akun Contoh diaktifkan.');
    expect($account->fresh()->account_status)->toBe('active');
})->with(['admin', 'organizer', 'student', 'staff', 'publicParticipant']);

it('lets only admins deactivate and activate accounts', function (string $state) {
    $inactive = User::factory()->create(['deactivated_at' => now()]);

    $this->actingAs(User::factory()->{$state}()->create());
    $this->post(route('admin.accounts.deactivate', $this->participant))->assertForbidden();
    $this->post(route('admin.accounts.reactivate', $inactive))->assertForbidden();

    expect($this->participant->fresh()->deactivated_at)->toBeNull()
        ->and($inactive->fresh()->deactivated_at)->not->toBeNull();
})->with(['organizer', 'student']);

it('refuses the own account and an account that already has the status', function () {
    $inactive = User::factory()->create(['deactivated_at' => now()]);

    $this->actingAs($this->admin);
    $this->post(route('admin.accounts.deactivate', $this->admin))->assertForbidden();
    $this->post(route('admin.accounts.deactivate', $inactive))->assertForbidden();
    $this->post(route('admin.accounts.reactivate', $this->participant))->assertForbidden();

    expect($this->admin->fresh()->deactivated_at)->toBeNull()
        ->and(AuditLog::count())->toBe(0);
});

it('checks the admin again, so two admins cannot deactivate each other', function () {
    $other = User::factory()->admin()->create();
    User::whereKey($this->admin->id)->update(['deactivated_at' => now()]);

    // This admin was read before the other one deactivated the account.
    expect(fn () => app(AccountService::class)->deactivate($this->admin, $other))->toThrow(AuthorizationException::class);
    expect($other->fresh()->deactivated_at)->toBeNull();
});

it('revokes the API tokens and the remembered logins', function () {
    $token = $this->participant->createToken('Portal', ['participant'], now()->addDay())->plainTextToken;
    $this->participant->forceFill(['remember_token' => 'old-token'])->save();

    app(AccountService::class)->deactivate($this->admin, $this->participant);

    $this->withToken($token)->getJson(route('api.v1.registrations.index'))->assertUnauthorized();
    expect($this->participant->tokens()->count())->toBe(0)
        ->and($this->participant->fresh()->remember_token)->not->toBe('old-token');
});

it('ends old sessions when the account is activated again', function () {
    $this->participant->forceFill(['deactivated_at' => now()])->save();
    $session = fn (string $id, User $user) => ['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp];
    DB::table('sessions')->insert([$session('participant', $this->participant), $session('admin', $this->admin)]);

    app(AccountService::class)->reactivate($this->admin, $this->participant);

    expect(DB::table('sessions')->pluck('id')->all())->toBe(['admin']);
});

it('withdraws only what the participant could still cancel', function () {
    $register = fn (Event $event, string $status = 'registered') => Registration::factory()->for($event)->for($this->participant)->create(['status' => $status]);
    $upcoming = $register(eventStartingIn(48));
    $waitlisted = $register(eventStartingIn(72), 'waitlisted');
    $waitlistClosed = $register(eventStartingIn(1, ['registration_closes_at' => now()->subHour()]), 'waitlisted');
    $kept = [
        'starts within the hour' => $register(eventStartingIn(1, ['starts_at' => now()->addMinutes(59)])),
        'cancelled event' => $register(eventStartingIn(96, ['cancelled_at' => now()])),
        'past event' => $register(eventStartingIn(-48)),
    ];
    Attendance::factory()->create(['event_id' => $kept['past event']->event_id, 'user_id' => $this->participant->id]);
    $other = Registration::factory()->for($upcoming->event)->create();

    app(AccountService::class)->deactivate($this->admin, $this->participant);

    expect($this->participant->registrations()->pluck('id')->all())->toEqualCanonicalizing(collect($kept)->pluck('id')->all())
        ->and($other->fresh())->not->toBeNull()
        ->and(Attendance::count())->toBe(1);

    $log = AuditLog::sole();
    expect($log->action)->toBe('user.deactivated')
        ->and($log->actor_id)->toBe($this->admin->id)
        ->and($log->subject_id)->toBe($this->participant->id)
        ->and($log->details)->toEqual([
            'cancelled_event_ids' => [$upcoming->event_id],
            'left_waitlist_event_ids' => [$waitlisted->event_id, $waitlistClosed->event_id],
        ]);
});

it('gives the free seat to the first person in the waitlist', function () {
    $event = eventStartingIn(48, ['quota' => 1, 'waitlist_status' => 'open']);
    Registration::factory()->for($event)->for($this->participant)->create();
    $next = Registration::factory()->for($event)->create(['status' => 'waitlisted']);

    app(AccountService::class)->deactivate($this->admin, $this->participant);

    expect($next->fresh()->status)->toBe('registered');
    Notification::assertSentTo($next->user, SeatReceived::class);
});

it('does not bring registrations back when the account is activated again', function () {
    Registration::factory()->for(eventStartingIn(48))->for($this->participant)->create();

    $accounts = app(AccountService::class);
    $accounts->deactivate($this->admin, $this->participant);
    $accounts->reactivate($this->admin, $this->participant);

    expect($this->participant->registrations()->count())->toBe(0)
        ->and(AuditLog::pluck('action')->all())->toBe(['user.deactivated', 'user.reactivated']);
});

it('refuses a registration that waited while the account was deactivated', function () {
    $event = eventStartingIn(48);
    $before = $this->participant->fresh();
    $this->participant->forceFill(['deactivated_at' => now()])->save();

    expect(fn () => app(RegistrationService::class)->register($before, $event))->toThrow(RegistrationRefused::class);
    expect(Registration::count())->toBe(0);
});

it('tells the admin in the dialog what is cancelled', function () {
    Registration::factory()->for(eventStartingIn(48))->for($this->participant)->create();
    Registration::factory()->for(eventStartingIn(72))->for($this->participant)->create();
    Registration::factory()->for(eventStartingIn(96))->for($this->participant)->create(['status' => 'waitlisted']);
    Registration::factory()->for(eventStartingIn(-48))->for($this->participant)->create();

    $this->actingAs($this->admin)
        ->get(route('admin.accounts.index', ['role' => 'participant', 'search' => 'Budi']))
        ->assertSee('Nonaktifkan akun Budi Santoso?')
        ->assertSee('2 pendaftaran dan 1 antrean kegiatan mendatang akan dibatalkan dan tidak dipulihkan saat akun diaktifkan lagi.')
        ->assertSee('Riwayat kegiatannya tetap tersimpan.')
        ->assertDontSee('Kegiatannya tetap berjalan');
});

it('offers each account only the actions that fit its status', function () {
    $organizer = User::factory()->organizer()->create(['name' => 'Pusat Karier']);
    $pending = User::factory()->organizer()->unverified()->create(['name' => 'UKM Fotografi', 'deactivated_at' => now()]);

    $this->actingAs($this->admin)
        ->get(route('admin.accounts.index'))
        ->assertSee('Kegiatannya tetap berjalan dan bisa dikelola Anggota tim atau admin.')
        ->assertSee(route('admin.accounts.deactivate', $organizer))
        ->assertDontSee(route('admin.accounts.reactivate', $organizer))
        ->assertSee(route('admin.accounts.reactivate', $pending))
        ->assertDontSee(route('admin.accounts.deactivate', $pending))
        ->assertDontSee(route('admin.accounts.setup-link', $pending))
        ->assertDontSee(route('admin.accounts.deactivate', $this->admin));

    $this->post(route('admin.accounts.setup-link', $pending))->assertForbidden();
});
