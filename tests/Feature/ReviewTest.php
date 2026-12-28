<?php

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\ReviewReceived;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->user = User::factory()->student()->create();
});

/**
 * Create a finished event whose review period is open on 6 December 2026.
 */
function reviewableEvent(array $attributes = []): Event
{
    return Event::factory()->create([
        'starts_at' => '2026-11-30 09:00:00',
        'ends_at' => '2026-11-30 12:00:00',
        'registration_closes_at' => '2026-11-29 23:59:00',
        'review_period_days' => 7,
        'cancelled_at' => null,
        ...$attributes,
    ]);
}

it('saves a review with a rating and comment from an attended participant', function () {
    $event = reviewableEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), [
            'rating' => 4,
            'comment' => 'Materinya sangat bermanfaat dan terstruktur.',
        ])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');

    $this->assertDatabaseCount('reviews', 1);
    $this->assertDatabaseHas('reviews', [
        'attendance_id' => $registration->findAttendance()->id,
        'rating' => 4,
        'comment' => 'Materinya sangat bermanfaat dan terstruktur.',
        'is_anonymous' => false,
    ]);
});

it('tells the organizer and its team about a new review once', function (bool $anonymous) {
    $event = reviewableEvent(['title' => 'Seminar Karier']);
    $member = TeamMember::factory()->for($event->organizer, 'organizer')->create(['accepted_at' => now()])->member;
    TeamMember::factory()->for($event->organizer, 'organizer')->for($this->user, 'member')->create(['accepted_at' => now()]);
    $this->user->update(['name' => '[Budi](https://example.com)']);
    Attendance::factory()->for($event)->for($this->user)->create();

    $this->actingAs($this->user)->post(route('events.review.store', $event), ['rating' => 1, 'comment' => 'Rahasia sekali', 'is_anonymous' => $anonymous]);
    $this->actingAs($this->user)->put(route('events.review.update', $event), ['rating' => 5]);

    Notification::assertCount(2);
    Notification::assertSentTo([$event->organizer, $member], function (ReviewReceived $notification, array $channels, User $recipient) use ($anonymous) {
        $html = (string) $notification->toMail($recipient)->render();

        return $notification->toArray($recipient)['message'] === 'Ulasan baru: Seminar Karier'
            && ! str_contains($html, 'Rahasia sekali')
            && ! str_contains($html, 'href="https://example.com"')
            && str_contains($html, 'Pengulas: Anonim') === $anonymous
            && str_contains(serialize($notification), 'Budi') !== $anonymous;
    });
})->with([false, true]);

it('keeps the reviewer anonymous only when they ask for it', function (array $input, bool $anonymous) {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->actingAs($this->user)->post(route('events.review.store', $event), ['rating' => 4, ...$input])->assertSessionHas('success');

    expect(Review::sole()->is_anonymous)->toBe($anonymous);
})->with([
    'not sent' => [[], false],
    'unchecked' => [['is_anonymous' => '0'], false],
    'checked' => [['is_anonymous' => '1'], true],
]);

it('shows an unchecked anonymous choice and keeps it after an error', function () {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();
    $boxes = function (string $html): array {
        preg_match_all('/<input type="checkbox"[^>]*name="is_anonymous"[^>]*>/s', $html, $found);

        return array_map(fn (string $box) => str_contains($box, 'checked>') || (bool) preg_match('/\schecked\s/', $box), $found[0]);
    };

    $page = $this->actingAs($this->user)->get(route('events.show', $event))
        ->assertSee('Kirim sebagai anonim')
        ->assertSee('Nama Anda tampil di ulasan, kecuali Anda memilih anonim.');
    expect($boxes($page->getContent()))->toBe([false, false]);

    $page = $this->actingAs($this->user)->from(route('events.show', $event))->followingRedirects()
        ->post(route('events.review.store', $event), ['comment' => 'Bagus', 'is_anonymous' => '1']);
    expect($boxes($page->getContent()))->toBe([true, true]);
});

it('saves a review without a comment or with an empty comment as null', function (array $payload) {
    $event = reviewableEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), $payload)
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');

    $review = $registration->findAttendance()->review()->first();
    expect($review)->not->toBeNull()
        ->and($review->rating)->toBe(5)
        ->and($review->comment)->toBeNull();
})->with([
    'omitted comment' => [['rating' => 5]],
    'empty comment' => [['rating' => 5, 'comment' => '']],
]);

it('rejects invalid rating or overly long comment inputs', function (array $payload, string $field) {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.review.store', $event), $payload)
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHasErrors($field);

    $this->assertDatabaseEmpty('reviews');
})->with([
    'missing rating' => [['comment' => 'Bagus'], 'rating'],
    'rating below range' => [['rating' => 0], 'rating'],
    'rating above range' => [['rating' => 6], 'rating'],
    'non-numeric rating' => [['rating' => 'abc'], 'rating'],
    'comment over 1000 chars' => [['rating' => 5, 'comment' => str_repeat('a', 1001)], 'comment'],
]);

it('accepts a comment of exactly 1000 characters', function () {
    $event = reviewableEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();
    $comment = str_repeat('a', 1000);

    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), [
            'rating' => 5,
            'comment' => $comment,
        ])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');

    $this->assertDatabaseHas('reviews', [
        'attendance_id' => $registration->findAttendance()->id,
        'comment' => $comment,
    ]);
});

it('forbids organizers and admins from submitting reviews', function (string $role) {
    $event = reviewableEvent();

    $this->actingAs(User::factory()->{$role}()->create())
        ->post(route('events.review.store', $event), ['rating' => 5])
        ->assertForbidden();

    $this->assertDatabaseEmpty('reviews');
})->with(['organizer', 'admin']);

it('redirects guests to login and unverified participants to verification notice', function (?string $actor, string $routeName) {
    $event = reviewableEvent();

    if ($actor !== null) {
        $this->actingAs(User::factory()->student()->unverified()->create());
    }

    $this->post(route('events.review.store', $event), ['rating' => 5])
        ->assertRedirect(route($routeName));

    $this->assertDatabaseEmpty('reviews');
})->with([
    'guest' => [null, 'login'],
    'unverified participant' => ['unverified', 'verification.notice'],
]);

it('refuses participants who are not registered', function (bool $waitlisted) {
    $event = reviewableEvent();

    if ($waitlisted) {
        Registration::factory()->for($event)->for($this->user)->create(['status' => 'waitlisted']);
    }

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.review.store', $event), ['rating' => 4])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error', 'Ulasan hanya bisa dikirim oleh peserta yang tercatat hadir.');

    $this->assertDatabaseEmpty('reviews');
})->with([
    'no registration' => [false],
    'waitlisted registration' => [true],
]);

it('refuses a review for a cancelled event', function () {
    $event = reviewableEvent(['cancelled_at' => '2026-11-29 10:00:00']);
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.review.store', $event), ['rating' => 4])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error', 'Kegiatan ini dibatalkan oleh penyelenggara.');

    $this->assertDatabaseEmpty('reviews');
});

it('refuses a review when the participant is not recorded as attended', function () {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->create();

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.review.store', $event), ['rating' => 4])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error', 'Ulasan hanya bisa dikirim oleh peserta yang tercatat hadir.');

    $this->assertDatabaseEmpty('reviews');
});

it('refuses a review while the event is ongoing and accepts one right when it ends', function () {
    $event = reviewableEvent(['starts_at' => '2026-12-06 09:00:00', 'ends_at' => '2026-12-06 12:00:00', 'registration_closes_at' => '2026-12-05 23:59:00']);
    Registration::factory()->for($event)->for($this->user)->attended('2026-12-06 09:15:00')->create();

    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), ['rating' => 5])
        ->assertSessionHas('error', 'Ulasan bisa dikirim mulai Minggu, 6 Desember 2026 12.00 WIB.');
    $this->assertDatabaseEmpty('reviews');

    $this->travelTo('2026-12-06 12:00:00');
    $this->actingAs($this->user)->get(route('events.show', $event))->assertSee('Kirim ulasan');
    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), ['rating' => 5])
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    $this->assertDatabaseCount('reviews', 1);
});

it('accepts a review until the end of the last day of the period', function () {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->travelTo('2026-12-08 00:00:00');
    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), ['rating' => 4])
        ->assertSessionHas('error', 'Masa ulasan sudah berakhir.');
    $this->assertDatabaseEmpty('reviews');

    $this->travelTo('2026-12-07 23:59:59');
    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), ['rating' => 4])
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    $this->assertDatabaseCount('reviews', 1);
});

it('raises a stored review period of one day to two', function () {
    $events = collect([1, 2, 31])->map(fn (int $days) => reviewableEvent(['review_period_days' => $days]));

    (require database_path('migrations/2026_12_28_090000_raise_one_day_review_periods_on_events_table.php'))->up();

    expect($events->map(fn (Event $event) => $event->fresh()->review_period_days)->all())->toBe([2, 2, 31]);
});

it('refuses a second review for the same registration', function () {
    $event = reviewableEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();
    Review::factory()->for($registration->findAttendance())->create(['rating' => 5]);

    $this->actingAs($this->user)
        ->from(route('events.show', $event))
        ->post(route('events.review.store', $event), ['rating' => 2])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('error', 'Anda sudah mengirim ulasan untuk kegiatan ini.');

    $this->assertDatabaseCount('reviews', 1);
    expect($registration->findAttendance()->review()->value('rating'))->toBe(5);
});

it('allows a new review after the previous review row is deleted while the period is open', function () {
    $event = reviewableEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();
    $review = Review::factory()->for($registration->findAttendance())->create(['rating' => 3]);
    $review->delete();

    $this->actingAs($this->user)
        ->post(route('events.review.store', $event), ['rating' => 5, 'comment' => 'Ulasan baru'])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');

    $this->assertDatabaseCount('reviews', 1);
    $this->assertDatabaseHas('reviews', [
        'attendance_id' => $registration->findAttendance()->id,
        'rating' => 5,
        'comment' => 'Ulasan baru',
    ]);
});

it('limits review submissions to 10 per minute', function () {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $this->actingAs($this->user)->from(route('events.show', $event));

    foreach (range(1, 10) as $ignored) {
        $this->post(route('events.review.store', $event), ['rating' => 0])
            ->assertRedirect(route('events.show', $event))
            ->assertSessionHasErrors('rating');
    }

    $this->post(route('events.review.store', $event), ['rating' => 5])
        ->assertTooManyRequests();

    $this->assertDatabaseEmpty('reviews');
});

it('shows the review form once for inline placement and without duplicate ids while open', function () {
    $event = reviewableEvent();
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();

    $response = $this->actingAs($this->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Beri ulasan')
        ->assertSee('Kirim ulasan')
        ->assertSee('maxlength="1000"', false)
        ->assertSee('Ulasan bisa dikirim sampai')
        ->assertSee('Senin, 7 Desember 2026 23.59 WIB');

    $html = $response->getContent();
    preg_match_all('/\bid="([^"]+)"/', $html, $matches);

    expect(substr_count($html, 'id="ulasan"'))->toBe(1)
        ->and($matches[1])->toContain('review-rating-top-1', 'review-rating-inline-1', 'ulasan', 'ulasan-atas')
        ->and(count($matches[1]))->toBe(count(array_unique($matches[1])));
});

it('shows the submitted confirmation on the event detail page after reviewing', function () {
    $event = reviewableEvent();
    $registration = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create();
    Review::factory()->for($registration->findAttendance())->create();

    $this->actingAs($this->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Anda tercatat hadir di kegiatan ini.')
        ->assertSee('Terima kasih, ulasan Anda sudah tersimpan.')
        ->assertDontSee('Kirim ulasan');
});

it('changes a review in place and keeps its date', function () {
    $event = reviewableEvent();
    $attendance = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create()->findAttendance();
    $review = Review::factory()->for($attendance)->create(['rating' => 2, 'comment' => 'Kurang <b>jelas</b>.', 'is_anonymous' => true, 'created_at' => '2026-12-01 08:00:00']);

    $this->actingAs($this->user)->get(route('events.show', $event))
        ->assertSee('Kurang &lt;b&gt;jelas&lt;/b&gt;.', false)
        ->assertSee('2 dari 5 bintang')
        ->assertSee('Dikirim sebagai anonim.')
        ->assertSee('Ubah ulasan')
        ->assertSee('Hapus ulasan?');
    $this->actingAs($this->user)->get(route('events.show', [$event, 'review' => 'edit']))
        ->assertSee('Simpan perubahan')
        ->assertSee('Batal')
        ->assertSee('id="review-rating-inline-2" checked', false)
        ->assertSee('id="review-anonymous-inline" checked', false)
        ->assertSee('Kurang &lt;b&gt;jelas&lt;/b&gt;.</textarea>', false)
        ->assertDontSee('Terima kasih, ulasan Anda sudah tersimpan.');

    $this->actingAs($this->user)
        ->put(route('events.review.update', $event), ['rating' => 5, 'comment' => '', 'is_anonymous' => '0'])
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Perubahan disimpan.');

    expect($review->fresh())->rating->toBe(5)->comment->toBeNull()->is_anonymous->toBeFalse()
        ->created_at->toDateTimeString()->toBe('2026-12-01 08:00:00');
    $this->assertDatabaseEmpty('audit_logs');
});

it('keeps what was typed when a change is not valid', function () {
    $event = reviewableEvent();
    $attendance = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create()->findAttendance();
    $review = Review::factory()->for($attendance)->create(['rating' => 2, 'is_anonymous' => true]);

    $this->actingAs($this->user)
        ->from(route('events.show', [$event, 'review' => 'edit']))
        ->followingRedirects()
        ->put(route('events.review.update', $event), ['rating' => 9, 'comment' => 'Diketik ulang', 'is_anonymous' => '0'])
        ->assertSee('Simpan perubahan')
        ->assertSee('Diketik ulang</textarea>', false)
        ->assertDontSee('id="review-anonymous-inline" checked', false);

    expect($review->fresh()->rating)->toBe(2);
});

it('deletes a review, after which a new one can be sent', function () {
    $event = reviewableEvent();
    $attendance = Registration::factory()->for($event)->for($this->user)->attended('2026-11-30 09:15:00')->create()->findAttendance();
    Review::factory()->for($attendance)->create();
    $other = Review::factory()->for(Attendance::factory()->for($event))->create();

    $this->actingAs($this->user)
        ->delete(route('events.review.destroy', $event))
        ->assertRedirect(route('events.show', $event))
        ->assertSessionHas('success', 'Ulasan dihapus.');

    expect(Review::sole()->is($other))->toBeTrue();
    $this->actingAs($this->user)->get(route('events.show', $event))->assertSee('Kirim ulasan');
    $this->actingAs($this->user)->post(route('events.review.store', $event), ['rating' => 3])->assertSessionHas('success');
    expect(Review::count())->toBe(2);
});

it('refuses to change or delete a review that is not there or closed', function (string $case, string $message) {
    $event = reviewableEvent();
    $attendance = Attendance::factory()->for($event)->for($this->user)->create();
    $other = Review::factory()->for(Attendance::factory()->for($event))->create(['rating' => 1]);

    match ($case) {
        'no review' => null,
        'not attended' => $attendance->delete(),
        'period ended' => [Review::factory()->for($attendance)->create(['rating' => 1]), $this->travelTo('2026-12-08 00:00:00')],
    };
    $count = Review::count();

    $this->actingAs($this->user)->put(route('events.review.update', $event), ['rating' => 5])
        ->assertRedirect(route('events.show', $event))->assertSessionHas('error', $message);
    $this->actingAs($this->user)->delete(route('events.review.destroy', $event))
        ->assertRedirect(route('events.show', $event))->assertSessionHas('error', $message);

    expect(Review::where('rating', 1)->count())->toBe($count)->and($other->fresh()->rating)->toBe(1);
})->with([
    'no review' => ['no review', 'Anda belum mengirim ulasan untuk kegiatan ini.'],
    'not attended' => ['not attended', 'Ulasan hanya bisa dikirim oleh peserta yang tercatat hadir.'],
    'period ended' => ['period ended', 'Masa ulasan sudah berakhir.'],
]);

it('shows a sent review without buttons after the period, also when the edit form is asked for', function () {
    $event = reviewableEvent();
    $attendance = Attendance::factory()->for($event)->for($this->user)->create();
    Review::factory()->for($attendance)->create(['comment' => 'Materinya jelas.']);
    $this->travelTo('2026-12-08 00:00:00');

    $this->actingAs($this->user)->get(route('events.show', [$event, 'review' => 'edit']))
        ->assertSee('Materinya jelas.')
        ->assertDontSee('Ubah ulasan')
        ->assertDontSee('Hapus ulasan')
        ->assertDontSee('Simpan perubahan');
});

it('keeps guests, organizers and admins from changing or deleting reviews', function () {
    $event = reviewableEvent();
    $this->put(route('events.review.update', $event), ['rating' => 5])->assertRedirect(route('login'));
    $this->delete(route('events.review.destroy', $event))->assertRedirect(route('login'));

    foreach (['organizer', 'admin'] as $role) {
        $user = User::factory()->{$role}()->create();
        $this->actingAs($user)->put(route('events.review.update', $event), ['rating' => 5])->assertForbidden();
        $this->actingAs($user)->delete(route('events.review.destroy', $event))->assertForbidden();
    }
});

it('shows the closed review state without a form after the review period ends', function () {
    $event = reviewableEvent([
        'starts_at' => '2026-11-20 09:00:00',
        'ends_at' => '2026-11-20 12:00:00',
        'registration_closes_at' => '2026-11-19 23:59:00',
    ]);
    Registration::factory()->for($event)->for($this->user)->attended('2026-11-20 09:15:00')->create();

    $this->actingAs($this->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('Kehadiran tercatat')
        ->assertSee('Masa ulasan sudah berakhir.')
        ->assertDontSee('Kirim ulasan')
        ->assertDontSee(route('events.review.store', $event));
});

it('keeps the online link visible to attended participants across review states', function (array $eventAttributes, string $attendedAt, bool $reviewed) {
    $event = reviewableEvent([
        'format' => 'online',
        'location' => null,
        'online_url' => 'https://meet.example.com/sesi-review',
        ...$eventAttributes,
    ]);
    $registration = Registration::factory()->for($event)->for($this->user)->attended($attendedAt)->create();

    if ($reviewed) {
        Review::factory()->for($registration->findAttendance())->create();
    }

    $this->actingAs($this->user)
        ->get(route('events.show', $event))
        ->assertOk()
        ->assertSee('https://meet.example.com/sesi-review')
        ->assertDontSee('Tautan kegiatan dibagikan kepada peserta terdaftar.');
})->with([
    'review open' => [[], '2026-11-30 09:15:00', false],
    'reviewed' => [[], '2026-11-30 09:15:00', true],
    'review closed' => [['starts_at' => '2026-11-20 09:00:00', 'ends_at' => '2026-11-20 12:00:00'], '2026-11-20 09:15:00', false],
]);
