<?php

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Registration;
use App\Models\User;
use App\Support\SearchTerm;

beforeEach(function () {
    $this->organizer = User::factory()->organizer()->create(['name' => 'Himpunan']);
    $this->percent = Event::factory()->for($this->organizer, 'organizer')->create(['title' => 'Diskon 50% Buku', 'description' => 'Isi']);
    $this->plain = Event::factory()->for($this->organizer, 'organizer')->create(['title' => 'Diskon 500 Buku', 'description' => 'Isi']);
});

it('keeps %, _ and \ as plain characters in a pattern', function () {
    expect(SearchTerm::contains('50%'))->toBe('%50\%%')
        ->and(SearchTerm::contains('a_b'))->toBe('%a\_b%')
        ->and(SearchTerm::contains('a\b'))->toBe('%a\\\\b%');
});

it('finds only titles that contain the characters', function (string $route, string $as) {
    $user = $as === 'admin' ? User::factory()->admin()->create() : $this->organizer;

    foreach (['50%', '%'] as $search) {
        $this->actingAs($user)->get(route($route, ['search' => $search]))->assertOk()->assertSee('Diskon 50% Buku')->assertDontSee('Diskon 500 Buku');
    }

    $this->actingAs($user)->get(route($route, ['search' => '_']))->assertOk()->assertDontSee('Diskon 50% Buku')->assertDontSee('Diskon 500 Buku');
})->with([
    'home page' => ['home', 'organizer'],
    'managed events' => ['manage.events.index', 'organizer'],
    'all events' => ['manage.events.index', 'admin'],
]);

it('finds only submissions, registrants and accounts that contain the characters', function () {
    $admin = User::factory()->admin()->create();
    $budi = User::factory()->student()->create(['name' => 'Budi', 'email' => 'budi_s@example.com']);
    $citra = User::factory()->student()->create(['name' => 'Citra', 'email' => 'citra@example.com']);

    foreach ([$this->percent, $this->plain] as $event) {
        EventSubmission::factory()->for($event)->create(['type' => 'cancel']);
    }

    foreach ([$budi, $citra] as $user) {
        Registration::factory()->for($this->plain)->for($user)->create();
    }

    $this->actingAs($admin)->get(route('admin.event-submissions.index', ['search' => '%']))->assertOk()->assertSee('Diskon 50% Buku')->assertDontSee('Diskon 500 Buku');
    $this->actingAs($admin)->get(route('manage.events.registrations', [$this->plain, 'search' => '_']))->assertOk()->assertSee('Budi')->assertDontSee('Citra');
    $this->actingAs($admin)->get(route('admin.accounts.index', ['search' => '_']))->assertOk()->assertSee('Budi')->assertDontSee('Citra');
});
