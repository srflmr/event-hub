<?php

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\EventChanged;
use App\Notifications\EventPublished;
use App\Notifications\EventSubmissionDecided;
use App\Notifications\EventSubmissionOvertaken;
use App\Notifications\EventSubmissionsClosed;
use App\Notifications\EventSubmitted;
use App\Notifications\LateAttendanceDecided;
use App\Notifications\LateAttendanceReminder;
use App\Notifications\LateAttendanceSubmitted;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationReceived;
use App\Notifications\ReviewDeleted;
use App\Notifications\ReviewReceived;
use App\Notifications\SeatReceived;
use App\Notifications\TeamInvitationDeclined;
use App\Notifications\TeamInvitationReceived;
use App\Notifications\WaitlistEmptied;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-16 10:00:00');
    $this->user = User::factory()->student()->create();
});

/**
 * Store an in-app notification without sending an email.
 */
function storedNotification(User $user, string $type, array $data): DatabaseNotification
{
    return $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'data' => $data]);
}

it('lists the notifications of the user, latest first', function () {
    $other = User::factory()->create();
    storedNotification($other, EventPublished::class, ['message' => 'Kegiatan baru: Milik orang lain']);
    $read = storedNotification($this->user, EventPublished::class, ['message' => 'Kegiatan baru: Seminar <b>Lama</b>']);
    $read->forceFill(['created_at' => '2026-12-14 08:00:00', 'read_at' => now()])->save();
    $unread = storedNotification($this->user, EventPublished::class, ['message' => 'Kegiatan baru: Seminar Karier']);
    $unread->forceFill(['created_at' => '2026-12-16 09:55:00'])->save();

    $response = $this->actingAs($this->user)->get(route('notifications.index'))
        ->assertOk()
        ->assertSee('Pemberitahuan juga dikirim ke email Anda.')
        ->assertSee('Tandai semua sudah dibaca')
        ->assertDontSee('Milik orang lain');

    $response->assertSeeInOrder(['Belum dibaca:', 'Kegiatan baru: Seminar Karier', '5 menit lalu', 'Seminar &lt;b&gt;Lama&lt;/b&gt;', '2 hari lalu'], false);
});

it('explains an empty list', function () {
    $this->actingAs($this->user)->get(route('notifications.index'))
        ->assertSee('Belum ada notifikasi')
        ->assertDontSee('Tandai semua sudah dibaca');
});

it('shows 20 notifications per page', function () {
    foreach (range(1, 21) as $number) {
        storedNotification($this->user, EventPublished::class, ['message' => "Kegiatan baru: Nomor {$number}"]);
    }

    expect($this->actingAs($this->user)->get(route('notifications.index'))->viewData('notifications'))->toHaveCount(20)
        ->and($this->actingAs($this->user)->get(route('notifications.index', ['page' => 2]))->viewData('notifications'))->toHaveCount(1);
});

it('sends guests to the login page', function () {
    $notification = storedNotification($this->user, EventPublished::class, ['message' => 'Kegiatan baru']);

    $this->get(route('notifications.index'))->assertRedirect(route('login'));
    $this->put(route('notifications.read-all'))->assertRedirect(route('login'));
    $this->put(route('notifications.open', $notification->id))->assertRedirect(route('login'));
    expect($notification->fresh()->read_at)->toBeNull();
});

it('marks a notification as read and opens its page', function (string $type, string $route) {
    $event = Event::factory()->create();
    $user = match (Str::before($route, '.')) {
        'manage' => $event->organizer,
        'admin' => User::factory()->admin()->create(),
        default => $this->user,
    };
    EventSubmission::factory()->for($event)->create();
    $notification = storedNotification($user, $type, ['event_id' => $event->id, 'message' => 'Pesan']);

    $this->actingAs($user)->put(route('notifications.open', $notification->id))->assertRedirect(route($route, $event));
    $this->get(route($route, $event))->assertOk();

    expect($notification->fresh()->read_at)->not->toBeNull();
})->with([
    [EventPublished::class, 'events.show'],
    [EventChanged::class, 'events.show'],
    [RegistrationConfirmed::class, 'events.show'],
    [SeatReceived::class, 'events.show'],
    [WaitlistEmptied::class, 'events.show'],
    [LateAttendanceDecided::class, 'events.show'],
    [ReviewDeleted::class, 'events.show'],
    [RegistrationReceived::class, 'manage.events.registrations'],
    [LateAttendanceSubmitted::class, 'manage.events.late-attendance'],
    [LateAttendanceReminder::class, 'manage.events.late-attendance'],
    [ReviewReceived::class, 'manage.events.reviews'],
    [EventSubmissionDecided::class, 'manage.events.show'],
    [EventSubmissionOvertaken::class, 'manage.events.submissions'],
    [EventSubmissionsClosed::class, 'manage.events.submissions'],
    [EventSubmitted::class, 'admin.event-submissions.show'],
]);

it('opens the page of a team notification', function () {
    $received = storedNotification($this->user, TeamInvitationReceived::class, ['organizer_id' => 1, 'message' => 'Undangan']);
    $declined = storedNotification($this->user, TeamInvitationDeclined::class, ['participant_id' => 1, 'message' => 'Undangan ditolak']);

    $this->actingAs($this->user)->put(route('notifications.open', $received->id))->assertRedirect(route('profile.edit').'#team');
    $this->actingAs($this->user)->put(route('notifications.open', $declined->id))->assertRedirect(route('team.index'));
});

it('stays on the list when there is no page to open', function (array $data, ?string $error) {
    $notification = storedNotification($this->user, AccountCreated::class, $data);

    $this->actingAs($this->user)->put(route('notifications.open', $notification->id))
        ->assertRedirect(route('notifications.index'));
    expect(session('error'))->toBe($error)
        ->and($notification->fresh()->read_at)->not->toBeNull();
})->with([
    'no event' => [['message' => 'Akun Anda dibuat oleh admin Event Hub.'], null],
    'deleted event' => [['event_id' => 999, 'message' => 'Kegiatan baru: Seminar'], 'Kegiatan ini sudah tidak ada.'],
]);

it('stays on the list when the user can no longer open the page', function (string $type, bool $approved) {
    $event = Event::factory()->create();
    $event->forceFill(['approved_at' => $approved ? now() : null])->save();
    $notification = storedNotification($this->user, $type, ['event_id' => $event->id, 'message' => 'Pesan']);

    $this->actingAs($this->user)->put(route('notifications.open', $notification->id))
        ->assertRedirect(route('notifications.index'))
        ->assertSessionHas('error', 'Anda tidak punya akses lagi ke halaman ini.');
    expect($notification->fresh()->read_at)->not->toBeNull();
})->with([
    'left the team' => [RegistrationReceived::class, true],
    'not an admin' => [EventSubmitted::class, true],
    'event without approval' => [EventPublished::class, false],
]);

it('does not open or read a notification of someone else', function () {
    $notification = storedNotification(User::factory()->create(), EventPublished::class, ['message' => 'Pesan']);

    $this->actingAs($this->user)->put(route('notifications.open', $notification->id))->assertNotFound();
    expect($notification->fresh()->read_at)->toBeNull();
});

it('marks only the notifications of the user as read', function () {
    storedNotification($this->user, EventPublished::class, ['message' => 'Satu']);
    storedNotification($this->user, EventPublished::class, ['message' => 'Dua']);
    $other = storedNotification(User::factory()->create(), EventPublished::class, ['message' => 'Lain']);
    expect($this->user->unreadNotificationsCount())->toBe(2);

    $this->actingAs($this->user)->put(route('notifications.read-all'))
        ->assertRedirect(route('notifications.index'))
        ->assertSessionHas('success', 'Semua notifikasi ditandai sudah dibaca.');

    expect($this->user->unreadNotificationsCount())->toBe(0)
        ->and($other->fresh()->read_at)->toBeNull();
});

it('keeps the number of unread notifications until one arrives or is read', function () {
    expect($this->user->unreadNotificationsCount())->toBe(0);

    $notification = storedNotification($this->user, EventPublished::class, ['message' => 'Satu']);
    expect($this->user->unreadNotificationsCount())->toBe(1)
        ->and(Cache::get("unread-notifications:{$this->user->id}"))->toBe(1);

    $notification->markAsRead();
    expect($this->user->unreadNotificationsCount())->toBe(0);

    $this->user->notify(new TeamInvitationReceived(TeamMember::factory()->create()->organizer));
    expect($this->user->unreadNotificationsCount())->toBe(1);
});

it('shows the bell with the unread notifications in the navbar', function (int $unread, string $label, ?string $badge) {
    storedNotification($this->user, EventPublished::class, ['message' => 'Kegiatan baru: Sudah dibaca'])->markAsRead();

    for ($i = 1; $i <= $unread; $i++) {
        storedNotification($this->user, EventPublished::class, ['message' => "Kegiatan baru: Nomor {$i}"]);
    }

    $html = $this->actingAs($this->user)->get(route('home'))
        ->assertSee('aria-label="'.$label.'"', false)
        ->assertSee('Lihat semua notifikasi')
        ->getContent();

    expect(substr_count($html, 'eh-notification-compact'))->toBe(min($unread + 1, 10));
    $badge === null
        ? expect($html)->not->toContain('eh-bell-count')
        : expect($html)->toContain('<span class="eh-bell-count" aria-hidden="true">'.$badge.'</span>');
})->with([
    'none' => [0, 'Notifikasi', null],
    'nine' => [9, 'Notifikasi, 9 belum dibaca', '9'],
    'ten' => [10, 'Notifikasi, 10 belum dibaca', '9+'],
]);

it('explains an empty bell and hides it from guests', function () {
    $this->get(route('home'))->assertDontSee('eh-bell');
    $this->actingAs($this->user)->get(route('home'))->assertSee('Belum ada notifikasi.');
});

it('sends the plain text version of an email without backslashes', function () {
    $event = Event::factory()->make(['id' => 7, 'title' => 'Seminar (AI) & Data #1: 50% \ gratis!']);
    $mail = (new EventPublished($event->setRelation('organizer', User::factory()->organizer()->make(['name' => 'UKM Foto-Video']))))->toMail($this->user);

    $text = (string) app(Markdown::class)->renderText($mail->markdown, $mail->data());

    expect($text)->toContain('Seminar (AI) & Data #1: 50% \ gratis!')
        ->toContain('UKM Foto-Video')
        ->toContain(route('events.show', $event))
        ->not->toContain('\(');
});

it('drops a waiting notification about an event that was deleted', function () {
    config(['queue.default' => 'database']);
    $user = User::factory()->student()->create();
    $event = Event::factory()->create();
    $user->notify(new EventPublished($event));
    expect(DB::table('jobs')->count())->toBe(2);

    $event->delete();
    $this->artisan('queue:work', ['--stop-when-empty' => true, '--tries' => 1])->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and($user->notifications()->count())->toBe(0);
});

it('marks every notification that holds an event', function () {
    foreach (File::files(app_path('Notifications')) as $file) {
        $class = new ReflectionClass('App\\Notifications\\'.$file->getFilenameWithoutExtension());
        $holdsEvent = collect($class->getConstructor()?->getParameters())->contains(fn (ReflectionParameter $parameter): bool => (string) $parameter->getType() === Event::class);

        expect($class->getAttributes(DeleteWhenMissingModels::class) !== [])->toBe($holdsEvent, $class->getName());
    }
});
