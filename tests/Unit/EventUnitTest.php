<?php

use App\Models\Event;
use Illuminate\Support\Carbon;

/**
 * Build an event without a database.
 *
 * An explicit date format keeps the datetime casts from asking a database connection for one.
 */
function unitEvent(array $attributes = []): Event
{
    return (new Event)->setDateFormat('Y-m-d H:i:s')->forceFill([
        'starts_at' => '2026-12-16 13:00:00',
        'ends_at' => '2026-12-16 16:00:00',
        'cancelled_at' => null,
        'review_period_days' => 7,
        ...$attributes,
    ]);
}

afterEach(function () {
    Carbon::setTestNow();
});

it('derives the status, its label and its tone', function (string $now, ?string $cancelledAt, string $status, string $label, string $tone) {
    Carbon::setTestNow($now);

    $event = unitEvent(['cancelled_at' => $cancelledAt]);

    expect($event->status)->toBe($status)
        ->and($event->status_label)->toBe($label)
        ->and($event->status_tone)->toBe($tone);
})->with([
    'before the start' => ['2026-12-16 12:59:59', null, 'upcoming', 'Akan datang', 'info'],
    'at the start' => ['2026-12-16 13:00:00', null, 'ongoing', 'Berlangsung', 'peringatan'],
    'during' => ['2026-12-16 14:30:00', null, 'ongoing', 'Berlangsung', 'peringatan'],
    'at the end' => ['2026-12-16 16:00:00', null, 'finished', 'Selesai', 'netral'],
    'after the end' => ['2026-12-20 10:00:00', null, 'finished', 'Selesai', 'netral'],
    'cancelled before the start' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', 'cancelled', 'Dibatalkan', 'netral'],
    'cancelled after the end' => ['2026-12-20 10:00:00', '2026-12-09 10:00:00', 'cancelled', 'Dibatalkan', 'netral'],
]);

it('labels the category', function (string $category, string $label) {
    expect(unitEvent(['category' => $category])->category_label)->toBe($label);
})->with([
    ['seminar', 'Seminar'],
    ['workshop', 'Workshop'],
    ['competition', 'Kompetisi'],
    ['other', 'Kegiatan lainnya'],
]);

it('labels the format', function (string $format, string $label) {
    expect(unitEvent(['format' => $format])->format_label)->toBe($label);
})->with([
    ['offline', 'Onsite'],
    ['online', 'Online'],
    ['hybrid', 'Hybrid'],
]);

it('labels the audience', function (string $audience, string $label) {
    expect(unitEvent(['audience' => $audience])->audience_label)->toBe($label);
})->with([
    ['public', 'Umum'],
    ['campus', 'Warga kampus'],
    ['students', 'Mahasiswa saja'],
]);

it('formats the schedule', function () {
    expect(unitEvent()->schedule_label)->toBe('Rabu, 16 Desember 2026 13.00–16.00 WIB');
});

it('opens reviews 24 hours after the end and closes them after the review period', function () {
    $event = unitEvent();

    expect($event->review_opens_at->format('Y-m-d H:i:s'))->toBe('2026-12-17 16:00:00')
        ->and($event->review_closes_at->format('Y-m-d H:i:s'))->toBe('2026-12-24 16:00:00')
        ->and($event->ends_at->format('Y-m-d H:i:s'))->toBe('2026-12-16 16:00:00');
});

it('shows the contact phone in local form', function (string $phone, string $display) {
    expect(unitEvent(['contact_phone' => $phone])->contact_phone_display)->toBe($display);
})->with([
    '12 digits' => ['+6281322221111', '0813-2222-1111'],
    '11 digits' => ['+628123456789', '0812-3456-789'],
]);

it('links the contact phone with tel:', function () {
    expect(unitEvent(['contact_phone' => '+6281322221111'])->contact_phone_uri)->toBe('tel:+6281322221111');
});

it('knows whether the event has started', function (string $now, ?string $cancelledAt, bool $started) {
    Carbon::setTestNow($now);

    expect(unitEvent(['cancelled_at' => $cancelledAt])->hasStarted())->toBe($started);
})->with([
    'upcoming' => ['2026-12-16 12:00:00', null, false],
    'ongoing' => ['2026-12-16 14:00:00', null, true],
    'finished' => ['2026-12-17 10:00:00', null, true],
    'cancelled' => ['2026-12-17 10:00:00', '2026-12-09 10:00:00', false],
]);

it('formats an average rating with one decimal and a comma', function (?float $average, ?string $formatted) {
    expect(Event::formatRating($average))->toBe($formatted);
})->with([
    'no reviews' => [null, null],
    'rounded' => [4.55, '4,6'],
    'whole number' => [5.0, '5,0'],
]);

it('explains which management actions are not available', function (string $now, ?string $cancelledAt, bool $hasRegistrations, ?string $notice) {
    Carbon::setTestNow($now);

    expect(unitEvent(['cancelled_at' => $cancelledAt])->managementNotice($hasRegistrations))->toBe($notice);
})->with([
    'upcoming without registrations' => ['2026-12-10 10:00:00', null, false, null],
    'ongoing without registrations' => ['2026-12-16 14:00:00', null, false, null],
    'upcoming with registrations' => ['2026-12-10 10:00:00', null, true, 'Kegiatan yang sudah punya pendaftar atau antrean tidak bisa dihapus. Batalkan kegiatan jika tidak jadi diadakan; pendaftar dan antrean akan diberi tahu.'],
    'finished without registrations' => ['2026-12-20 10:00:00', null, false, 'Kegiatan sudah selesai, jadi tidak bisa dibatalkan atau dihapus.'],
    'finished with registrations' => ['2026-12-20 10:00:00', null, true, 'Kegiatan sudah selesai, jadi tidak bisa dibatalkan atau dihapus.'],
    'cancelled without registrations' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', false, 'Kegiatan sudah dibatalkan, jadi tidak bisa diubah atau dibatalkan lagi.'],
    'cancelled with registrations' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', true, 'Kegiatan sudah dibatalkan, jadi tidak bisa diubah atau dibatalkan lagi. Kegiatan yang punya pendaftar juga tidak bisa dihapus.'],
]);
