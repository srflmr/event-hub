<?php

use App\Models\Event;
use App\Models\Registration;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->travelTo('2026-12-01 08:00:00');
});

/**
 * Create an approved event that starts on 16 December 2026.
 */
function apiEvent(array $attributes = []): Event
{
    return Event::factory()->create([
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'registration_closes_at' => '2026-12-15 23:59:00',
        ...$attributes,
    ]);
}

it('lists upcoming approved events without a token', function () {
    $later = apiEvent(['title' => 'Kedua', 'starts_at' => '2026-12-17 13:00:00', 'ends_at' => '2026-12-17 16:00:00']);
    $event = apiEvent(['title' => 'Pertama', 'quota' => 5, 'waitlist_status' => 'open', 'online_url' => 'https://meet.example.com/rahasia', 'format' => 'hybrid']);
    Registration::factory()->count(2)->for($event)->create();
    Registration::factory()->for($event)->create(['status' => 'waitlisted']);
    apiEvent()->forceFill(['approved_at' => null])->save();
    apiEvent()->forceFill(['cancelled_at' => now()])->save();

    $response = $this->getJson('/api/v1/events')->assertOk()
        ->assertJsonPath('data.*.id', [$event->id, $later->id])
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('meta.per_page', 15);

    expect($response->json('data.0'))->toBe([
        'id' => $event->id,
        'title' => 'Pertama',
        'category' => $event->category,
        'format' => 'hybrid',
        'location' => $event->location,
        'audience' => $event->audience,
        'audience_label' => $event->audience_label,
        'organizer' => ['id' => $event->organizer_id, 'name' => $event->organizer->name],
        'status' => 'upcoming',
        'starts_at' => '2026-12-16T13:00:00+07:00',
        'ends_at' => '2026-12-16T16:00:00+07:00',
        'registration_closes_at' => '2026-12-15T23:59:00+07:00',
        'registration_open' => true,
        'waitlist_open' => true,
        'quota' => 5,
        'registered_count' => 2,
        'waitlisted_count' => 1,
        'poster_url' => null,
        'url' => route('events.show', $event),
    ])->and($response->content())->not->toContain('rahasia');
});

it('uses the same search, filters and sort order as the website', function (string $query, array $titles) {
    apiEvent(['title' => 'Seminar Karier', 'category' => 'seminar', 'description' => 'Isi']);
    apiEvent(['title' => 'Workshop Laravel', 'category' => 'workshop', 'description' => 'Isi', 'starts_at' => '2026-12-20 09:00:00', 'ends_at' => '2026-12-20 10:00:00']);
    apiEvent(['title' => 'Sudah selesai', 'category' => 'seminar', 'description' => 'Isi', 'starts_at' => '2026-11-20 09:00:00', 'ends_at' => '2026-11-20 10:00:00']);

    $this->getJson('/api/v1/events?'.$query)->assertOk()->assertJsonPath('data.*.title', $titles);
})->with([
    ['search=laravel', ['Workshop Laravel']],
    ['category=seminar', ['Seminar Karier']],
    ['time=finished', ['Sudah selesai']],
    ['sort=farthest', ['Workshop Laravel', 'Seminar Karier']],
    ['per_page=1', ['Seminar Karier']],
    ['per_page=1&page=2', ['Workshop Laravel']],
]);

it('refuses unknown filters and more than 50 rows per page', function (string $query, string $field) {
    $this->getJson('/api/v1/events?'.$query)->assertUnprocessable()
        ->assertJsonPath('message', 'Data yang dikirim tidak valid.')
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonStructure(['message', 'code', 'errors' => [$field]]);
})->with([
    ['category=lain', 'category'],
    ['sort=quota', 'sort'],
    ['per_page=51', 'per_page'],
    ['per_page=0', 'per_page'],
]);

it('shows an approved event in any status with its details', function (?string $cancelledAt, string $status) {
    $event = apiEvent(['requirements' => 'Membawa laptop', 'contact_name' => 'Rani', 'contact_phone' => '+6281322221111', 'format' => 'online', 'location' => null, 'online_url' => 'https://meet.example.com/rahasia', 'attendance_code' => 'ABC234']);
    $event->forceFill(['cancelled_at' => $cancelledAt])->save();

    $response = $this->getJson("/api/v1/events/{$event->id}")->assertOk()
        ->assertJsonPath('data.status', $status)
        ->assertJsonPath('data.description', $event->description)
        ->assertJsonPath('data.requirements', 'Membawa laptop')
        ->assertJsonPath('data.contact_phone', '+6281322221111')
        ->assertJsonPath('data.registered_count', 0);

    expect($response->content())->not->toContain('rahasia')->not->toContain('ABC234')->not->toContain('approved_at');
})->with([
    [null, 'upcoming'],
    ['2026-12-01 07:00:00', 'cancelled'],
]);

it('answers unknown addresses and events without approval in the same way', function (Closure $path) {
    $this->getJson($path->call($this))->assertNotFound()
        ->assertExactJson(['message' => 'Data tidak ditemukan.', 'code' => 'not_found']);
})->with([
    'missing event' => fn () => '/api/v1/events/999999',
    'event without approval' => function () {
        $event = apiEvent();
        $event->forceFill(['approved_at' => null])->save();

        return "/api/v1/events/{$event->id}";
    },
    'not a number' => fn () => '/api/v1/events/1abc',
    'unknown address' => fn () => '/api/v1/unknown',
]);

it('answers in JSON without an Accept header, and never shows details of an error', function () {
    config(['app.debug' => true]);
    Route::middleware('api')->get('/api/broken', fn () => throw new RuntimeException('Rahasia di database'));

    $this->get('/api/broken')->assertInternalServerError()
        ->assertExactJson(['message' => 'Terjadi kesalahan pada server. Coba lagi beberapa saat lagi.', 'code' => 'server_error']);
    $this->put('/api/v1/events')->assertMethodNotAllowed()->assertJsonPath('code', 'method_not_allowed');
});

it('keeps the error pages of the website', function () {
    $this->get('/events/999999')->assertNotFound()->assertSee('Halaman tidak ditemukan');
});

it('allows 60 requests to read per minute for each address', function () {
    foreach (range(1, 60) as $request) {
        $this->getJson('/api/v1/events')->assertOk();
    }

    $this->getJson('/api/v1/events')->assertTooManyRequests()
        ->assertJsonPath('code', 'too_many_requests')
        ->assertHeader('Retry-After');
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->getJson('/api/v1/events')->assertOk();
});

it('gives browsers on other sites no permission', function () {
    $this->getJson('/api/v1/events', ['Origin' => 'https://example.com'])->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
});
