<?php

use App\Models\Event;
use App\Models\Registration;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    $this->organizer = User::factory()->organizer()->create();
    $this->event = manageReviewEvent($this->organizer);
});

/**
 * Create a finished event for the Ulasan tab tests, ending 30 November 2026 at 12.00.
 */
function manageReviewEvent(User $organizer, array $attributes = []): Event
{
    return Event::factory()->for($organizer, 'organizer')->create([
        'title' => 'Seminar Karier',
        'starts_at' => '2026-11-30 09:00:00',
        'ends_at' => '2026-11-30 12:00:00',
        'registration_closes_at' => '2026-11-29 23:59:00',
        'review_period_days' => 7,
        'cancelled_at' => null,
        ...$attributes,
    ]);
}

/**
 * Create a review tied to a fresh attended registration for the given event.
 */
function addEventReview(Event $event, array $reviewAttributes = [], array $userAttributes = []): Review
{
    $user = User::factory()->student()->create($userAttributes);
    $registration = Registration::factory()
        ->for($event)
        ->for($user)
        ->attended($event->starts_at->copy()->addMinutes(15))->create();

    return Review::factory()->for($registration->findAttendance())->create($reviewAttributes);
}

it('shows the Ulasan tab to the event organizer and admins, and blocks others', function (string $actor, int $statusOrRedirect) {
    $route = route('manage.events.reviews', $this->event);

    if ($actor === 'guest') {
        $this->get($route)->assertRedirect(route('login'));

        return;
    }

    $user = match ($actor) {
        'owner' => $this->organizer,
        'admin' => User::factory()->admin()->create(),
        'other organizer' => User::factory()->organizer()->create(),
        'participant' => User::factory()->student()->create(),
    };

    $response = $this->actingAs($user)->get($route);

    if ($statusOrRedirect === 200) {
        $response->assertOk()
            ->assertViewIs('manage.reviews.index')
            ->assertSee('<title>Seminar Karier - Ulasan - Kelola kegiatan - Event Hub</title>', false);
    } else {
        $response->assertForbidden();
    }
})->with([
    'owner organizer' => ['owner', 200],
    'admin' => ['admin', 200],
    'other organizer' => ['other organizer', 403],
    'participant' => ['participant', 403],
    'guest' => ['guest', 302],
]);

it('shows the Ulasan tab link with its count on all four tabs and marks only the open tab', function (string $route, string $active) {
    foreach (range(1, 4) as $ignored) {
        addEventReview($this->event);
    }

    $response = $this->actingAs($this->organizer)->get(route($route, $this->event))->assertOk();

    preg_match('/<nav class="eh-tabs.*?<\/nav>/s', $response->getContent(), $tabs);
    preg_match_all('/<a class="active"\s+aria-current="page"[^>]*>([^<]+)<\/a>/', $tabs[0], $current);

    expect($tabs[0])->toContain('>Ringkasan</a>', '>Pendaftar (4)</a>', '>Kehadiran (4)</a>', '>Ulasan (4)</a>')
        ->and($current[1])->toBe([$active]);
})->with([
    'Ringkasan' => ['manage.events.show', 'Ringkasan'],
    'Pendaftar' => ['manage.events.registrations', 'Pendaftar (4)'],
    'Kehadiran' => ['manage.events.attendance', 'Kehadiran (4)'],
    'Ulasan' => ['manage.events.reviews', 'Ulasan (4)'],
]);

it('shows the rating summary, star count and distribution bars in order from 5 to 1', function () {
    foreach ([5, 5, 4, 3] as $rating) {
        addEventReview($this->event, ['rating' => $rating]);
    }

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('Ringkasan rating')
        ->assertSee('4,3 / 5')
        ->assertSee('dari 4 ulasan');

    $html = $response->getContent();
    preg_match('/<span class="eh-rating-stars eh-rating-stars-lg"[^>]*>(.*?)<\/span>/s', $html, $summaryStars);
    preg_match('/<ul class="list-unstyled mb-0 eh-rating-distribution">(.*?)<\/ul>/s', $html, $distList);
    preg_match_all('/<li>(.*?)<\/li>/s', $distList[1] ?? '', $distRows);

    $parsedRows = array_map(function (string $row) {
        preg_match('/<span class="eh-rating-label">(\d)<i class="bi bi-star-fill" aria-hidden="true"><\/i><span class="visually-hidden"> bintang<\/span><\/span>/', $row, $label);
        preg_match('/style="width:\s*(\d+%)"/', $row, $width);
        preg_match('/<span class="eh-rating-count fw-semibold">(\d+)<\/span>/', $row, $count);

        return [$label[1] ?? '', $width[1] ?? '', $count[1] ?? ''];
    }, $distRows[1]);

    expect(substr_count($summaryStars[1] ?? '', 'bi-star-fill'))->toBe(4)
        ->and(substr_count($summaryStars[1] ?? '', 'bi-star"'))->toBe(1)
        ->and($parsedRows)->toBe([
            ['5', '50%', '2'],
            ['4', '25%', '1'],
            ['3', '25%', '1'],
            ['2', '0%', '0'],
            ['1', '0%', '0'],
        ]);
});

it('does not count or list reviews of another event', function () {
    addEventReview($this->event, ['rating' => 5, 'comment' => 'Ulasan kegiatan ini']);
    $otherEvent = manageReviewEvent($this->organizer, ['title' => 'Kegiatan Lain']);
    addEventReview($otherEvent, ['rating' => 1, 'comment' => 'Ulasan acara lain']);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('Ulasan (1)')
        ->assertSee('dari 1 ulasan')
        ->assertSee('Ulasan kegiatan ini')
        ->assertDontSee('Ulasan acara lain');
});

it('paginates reviews at 15 per page with newest first and breaks timestamp ties by higher id', function () {
    $base = Carbon::parse('2026-12-01 10:00:00');

    foreach (range(1, 16) as $number) {
        $label = 'Ulasan '.str_pad((string) $number, 2, '0', STR_PAD_LEFT);
        $createdAt = $base->copy()->addMinutes($number);
        addEventReview($this->event, [
            'comment' => $label,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }

    $page1 = $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSeeInOrder(['Ulasan 16', 'Ulasan 15', 'Ulasan 02'])
        ->assertDontSee('Ulasan 01');

    expect(substr_count($page1->getContent(), '<div class="eh-review-head">'))->toBe(15);

    $page2 = $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', [$this->event, 'page' => 2]))
        ->assertOk()
        ->assertSee('Ulasan 01')
        ->assertDontSee('Ulasan 02');

    expect(substr_count($page2->getContent(), '<div class="eh-review-head">'))->toBe(1);

    $tieEvent = manageReviewEvent($this->organizer, ['title' => 'Ulasan Waktu Sama']);
    $sameTime = Carbon::parse('2026-12-03 10:00:00');
    addEventReview($tieEvent, ['comment' => 'Komentar pertama', 'created_at' => $sameTime, 'updated_at' => $sameTime]);
    addEventReview($tieEvent, ['comment' => 'Komentar kedua', 'created_at' => $sameTime, 'updated_at' => $sameTime]);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $tieEvent))
        ->assertOk()
        ->assertSeeInOrder(['Komentar kedua', 'Komentar pertama']);
});

it('shows the name of the reviewer', function () {
    addEventReview($this->event, ['created_at' => '2026-12-01 14:00:00'], ['name' => 'Siti <b>Rahma</b>', 'email' => 'siti@example.com']);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertSee('Siti &lt;b&gt;Rahma&lt;/b&gt;, <time', false)
        ->assertDontSee('siti@example.com')
        ->assertDontSee('Anonim');
});

it('hides the identity of an anonymous reviewer', function () {
    addEventReview(
        $this->event,
        ['is_anonymous' => true, 'created_at' => '2026-12-01 14:00:00', 'updated_at' => '2026-12-01 14:00:00'],
        ['name' => 'Rahasia Peserta', 'email' => 'rahasia.peserta@example.com'],
    );

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertDontSee('Rahasia Peserta')
        ->assertDontSee('rahasia.peserta@example.com')
        ->assertSee('Anonim, <time datetime="2026-12-01T14:00:00+07:00">1 Des 2026</time>', false);
});

it('never loads the name of an anonymous reviewer', function () {
    addEventReview($this->event, ['is_anonymous' => true]);

    $reviews = $this->actingAs(User::factory()->admin()->create())
        ->get(route('manage.events.reviews', $this->event))
        ->viewData('reviews');

    expect($reviews->sole()->getAttributes())->toMatchArray(['reviewer_name' => null])->not->toHaveKey('attendance_id');
});

it('escapes html in comments, keeps line breaks, and omits the paragraph when comment is null', function () {
    addEventReview($this->event, ['comment' => "<b>Bagus</b>\nBaris dua"]);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('&lt;b&gt;Bagus&lt;/b&gt;<br />'."\n".'Baris dua', false);

    $withoutCommentEvent = manageReviewEvent($this->organizer, ['title' => 'Tanpa Komentar']);
    addEventReview($withoutCommentEvent, ['comment' => null]);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $withoutCommentEvent))
        ->assertOk()
        ->assertDontSee('eh-long-text-comment', false);
});

it('clamps review comments', function () {
    addEventReview($this->event, ['comment' => 'Materinya jelas.']);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('<div class="eh-long-text eh-long-text-comment mt-2" data-long-text>', false)
        ->assertSee('<p class="eh-text-lines eh-long-text-body mb-0">Materinya jelas.</p>', false)
        ->assertSee(asset('js/long-text.js'), false);
});

it('renders an accessible rating label on each review item', function () {
    addEventReview($this->event, ['rating' => 4]);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('role="img" aria-label="4 dari 5 bintang"', false);
});

it('shows the matching empty state when an event has no reviews', function (array $eventAttributes, string $expectedHtml) {
    $event = manageReviewEvent($this->organizer, $eventAttributes);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $event))
        ->assertOk()
        ->assertSee('Belum ada ulasan')
        ->assertSee($expectedHtml, false)
        ->assertDontSee('Ringkasan rating');
})->with([
    'cancelled event' => [
        ['cancelled_at' => '2026-11-29 10:00:00'],
        'Kegiatan dibatalkan, jadi tidak ada ulasan.',
    ],
    'review period ended' => [
        ['starts_at' => '2026-11-20 09:00:00', 'ends_at' => '2026-11-20 12:00:00', 'registration_closes_at' => '2026-11-19 23:59:00', 'review_period_days' => 7],
        'Masa ulasan berakhir pada <time datetime="2026-11-27T23:59:59+07:00">Jumat, 27 November 2026 23.59 WIB</time>.',
    ],
    'upcoming event' => [
        ['starts_at' => '2026-12-16 13:00:00', 'ends_at' => '2026-12-16 16:00:00', 'registration_closes_at' => '2026-12-15 23:59:00', 'review_period_days' => 7],
        'Peserta yang tercatat hadir bisa memberi ulasan mulai <time datetime="2026-12-16T16:00:00+07:00">Rabu, 16 Desember 2026 16.00 WIB</time> sampai <time datetime="2026-12-23T23:59:59+07:00">Rabu, 23 Desember 2026 23.59 WIB</time>.',
    ],
]);

it('does not lazy load on the Ulasan tab', function () {
    addEventReview($this->event);
    addEventReview($this->event);

    $this->withoutExceptionHandling()
        ->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk();
});

it('loads the tab script on every Kelola kegiatan tab', function (string $route) {
    $this->actingAs($this->organizer)
        ->get(route($route, $this->event))
        ->assertOk()
        ->assertSee('js/tabs.js');
})->with([
    'manage.events.show',
    'manage.events.registrations',
    'manage.events.attendance',
    'manage.events.reviews',
]);

it('shows the Hapus button and dialog only to admins', function () {
    $review = addEventReview($this->event);
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('data-bs-target="#delete-review-'.$review->id.'"', false)
        ->assertSee('Hapus ulasan?')
        ->assertSee('Ulasan ini akan dihapus permanen dan tidak dihitung lagi dalam rata-rata rating.')
        ->assertSee('Kembali')
        ->assertSee('Hapus ulasan')
        ->assertSee('action="'.route('manage.events.reviews.destroy', [$this->event, $review]).'"', false);

    expect(substr_count($response->getContent(), 'id="delete-review-'.$review->id.'"'))->toBe(1);

    $this->actingAs($this->organizer)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertDontSee('delete-review-');
});

it('lets an admin delete a review', function () {
    $toDelete = addEventReview($this->event, ['rating' => 1]);
    $remaining = addEventReview($this->event, ['rating' => 5]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete(route('manage.events.reviews.destroy', [$this->event, $toDelete]))
        ->assertRedirect(route('manage.events.reviews', $this->event))
        ->assertSessionHas('success', 'Ulasan dihapus.');

    $this->assertModelMissing($toDelete);
    $this->assertModelExists($remaining);

    $this->actingAs($admin)
        ->get(route('manage.events.reviews', $this->event))
        ->assertOk()
        ->assertSee('Ulasan (1)')
        ->assertSee('5,0 / 5')
        ->assertSee('dari 1 ulasan');
});

it('forbids organizers and participants from deleting reviews', function (string $actor) {
    $review = addEventReview($this->event);
    $user = match ($actor) {
        'owner organizer' => $this->organizer,
        'other organizer' => User::factory()->organizer()->create(),
        'participant' => User::factory()->student()->create(),
    };

    $this->actingAs($user)
        ->delete(route('manage.events.reviews.destroy', [$this->event, $review]))
        ->assertForbidden();

    $this->assertModelExists($review);
})->with(['owner organizer', 'other organizer', 'participant']);

it('redirects guests to the login page when deleting', function () {
    $review = addEventReview($this->event);

    $this->delete(route('manage.events.reviews.destroy', [$this->event, $review]))
        ->assertRedirect(route('login'));

    $this->assertModelExists($review);
});

it('returns 404 for a review of another event', function () {
    $otherEvent = manageReviewEvent($this->organizer, ['title' => 'Kegiatan Lain']);
    $otherReview = addEventReview($otherEvent);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete(route('manage.events.reviews.destroy', [$this->event, $otherReview]))
        ->assertNotFound();

    $this->assertModelExists($otherReview);
});

it('lets the participant review again after an admin deletes the review', function () {
    $participant = User::factory()->student()->create();
    $registration = Registration::factory()->for($this->event)->for($participant)->attended($this->event->starts_at->copy()->addMinutes(15))->create();
    $review = Review::factory()->for($registration->findAttendance())->create(['rating' => 5]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->delete(route('manage.events.reviews.destroy', [$this->event, $review]))
        ->assertRedirect(route('manage.events.reviews', $this->event));

    $this->actingAs($participant)
        ->post(route('events.review.store', $this->event), ['rating' => 3])
        ->assertRedirect(route('events.show', $this->event))
        ->assertSessionHas('success', 'Terima kasih, ulasan Anda sudah tersimpan.');

    expect($registration->findAttendance()->review()->count())->toBe(1)
        ->and($registration->findAttendance()->review()->value('rating'))->toBe(3);
});

it('limits review deletions per minute', function () {
    $reviews = collect(range(1, 11))->map(fn () => addEventReview($this->event));
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    foreach ($reviews->take(10) as $review) {
        $this->delete(route('manage.events.reviews.destroy', [$this->event, $review]))
            ->assertRedirect(route('manage.events.reviews', $this->event));
    }

    $this->delete(route('manage.events.reviews.destroy', [$this->event, $reviews->last()]))
        ->assertTooManyRequests();

    $this->assertModelExists($reviews->last());
});
