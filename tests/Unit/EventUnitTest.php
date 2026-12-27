<?php

use App\Models\Event;
use App\Models\EventSubmission;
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
        'approved_at' => '2026-12-01 08:00:00',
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
    'at the start' => ['2026-12-16 13:00:00', null, 'ongoing', 'Berlangsung', 'warning'],
    'during' => ['2026-12-16 14:30:00', null, 'ongoing', 'Berlangsung', 'warning'],
    'at the end' => ['2026-12-16 16:00:00', null, 'finished', 'Selesai', 'neutral'],
    'after the end' => ['2026-12-20 10:00:00', null, 'finished', 'Selesai', 'neutral'],
    'cancelled before the start' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', 'cancelled', 'Dibatalkan', 'neutral'],
    'cancelled after the end' => ['2026-12-20 10:00:00', '2026-12-09 10:00:00', 'cancelled', 'Dibatalkan', 'neutral'],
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
    ['staff', 'Dosen/Staf'],
    ['students', 'Mahasiswa'],
]);

it('widens the audience only to groups that include the current one', function (string $audience, array $allowed) {
    expect(unitEvent(['audience' => $audience])->widerAudiences())->toBe($allowed);
})->with([
    ['public', ['public']],
    ['campus', ['public', 'campus']],
    ['staff', ['public', 'campus', 'staff']],
    ['students', ['public', 'campus', 'students']],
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

it('explains the state of an approved event', function (string $now, ?string $cancelledAt, bool $hasRegistrations, bool $isAdmin, ?string $notice) {
    Carbon::setTestNow($now);

    expect(unitEvent(['cancelled_at' => $cancelledAt])->managementNotice($hasRegistrations, $isAdmin)['text'] ?? null)->toBe($notice);
})->with([
    'upcoming without registrations' => ['2026-12-10 10:00:00', null, false, false, null],
    'upcoming with registrations' => ['2026-12-10 10:00:00', null, true, false, 'Kegiatan ini sudah punya pendaftar atau antrean, jadi tidak bisa dihapus.'],
    'ongoing for an organizer' => ['2026-12-16 14:00:00', null, false, false, 'Kegiatan sedang berlangsung dan tidak bisa diubah. Untuk membatalkan, hubungi admin.'],
    'ongoing for an admin' => ['2026-12-16 14:00:00', null, false, true, null],
    'finished' => ['2026-12-20 10:00:00', null, true, false, 'Kegiatan sudah selesai, jadi tidak bisa diubah, dibatalkan, atau dihapus.'],
    'cancelled without registrations' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', false, false, 'Kegiatan dibatalkan pada Rabu, 9 Desember 2026.'],
    'cancelled with registrations' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', true, false, 'Kegiatan dibatalkan pada Rabu, 9 Desember 2026. Pendaftar dan peserta antrean sudah diberi tahu.'],
]);

it('shows the approval status until the event is approved', function (string $status, string $label, string $tone, string $notice) {
    Carbon::setTestNow('2026-12-10 10:00:00');

    $submission = (new EventSubmission)->forceFill(['type' => 'create', 'status' => $status, 'admin_note' => 'Lengkapi syarat peserta.']);
    $event = unitEvent(['approved_at' => null])->setRelation('publicationSubmission', $submission);

    expect($event->approval_status)->toBe($status)
        ->and($event->listStatus())->toBe(['text' => $label, 'tone' => $tone])
        ->and($event->managementNotice(false)['text'])->toBe($notice)
        ->and($event->registrationOpen())->toBeFalse()
        ->and(unitEvent()->approval_status)->toBe('approved')
        ->and(unitEvent()->listStatus())->toBe(['text' => 'Akan datang', 'tone' => 'info']);
})->with([
    'pending' => ['pending', 'Menunggu persetujuan', 'warning', 'Kegiatan tampil untuk peserta setelah disetujui admin.'],
    'rejected' => ['rejected', 'Ditolak', 'error', 'Catatan admin: Lengkapi syarat peserta.'],
    'expired' => ['expired', 'Tidak diproses', 'neutral', 'Kegiatan belum disetujui sampai waktu mulainya. Ubah waktunya, lalu ajukan kembali.'],
    'withdrawn' => ['withdrawn', 'Ditarik', 'neutral', 'Pengajuan kegiatan ini sudah ditarik. Kegiatan bisa diajukan kembali.'],
]);

it('knows whether registration is open', function (string $now, ?string $cancelledAt, string $closesAt, bool $open) {
    Carbon::setTestNow($now);

    expect(unitEvent(['cancelled_at' => $cancelledAt, 'registration_closes_at' => $closesAt])->registrationOpen())->toBe($open);
})->with([
    'before the deadline' => ['2026-12-10 10:00:00', null, '2026-12-15 23:59:00', true],
    'at the deadline' => ['2026-12-15 23:59:00', null, '2026-12-15 23:59:00', false],
    'after the deadline' => ['2026-12-16 08:00:00', null, '2026-12-15 23:59:00', false],
    'deadline after the start' => ['2026-12-16 13:00:00', null, '2026-12-16 15:00:00', false],
    'cancelled' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', '2026-12-15 23:59:00', false],
]);

it('summarizes the seats of an event card', function (string $now, ?string $cancelledAt, int $registered, int $waitlisted, ?array $summary) {
    Carbon::setTestNow($now);

    $event = unitEvent([
        'cancelled_at' => $cancelledAt,
        'registration_closes_at' => '2026-12-15 23:59:00',
        'quota' => 20,
        'registered_count' => $registered,
        'waitlisted_count' => $waitlisted,
    ]);

    expect($event->seatSummary())->toBe($summary);
})->with([
    'plenty left' => ['2026-12-10 10:00:00', null, 4, 0, ['text' => '16 kursi tersisa', 'tone' => 'available']],
    '6 left' => ['2026-12-10 10:00:00', null, 14, 0, ['text' => '6 kursi tersisa', 'tone' => 'available']],
    '5 left' => ['2026-12-10 10:00:00', null, 15, 0, ['text' => '5 kursi tersisa', 'tone' => 'low']],
    '1 left' => ['2026-12-10 10:00:00', null, 19, 2, ['text' => '1 kursi tersisa', 'tone' => 'low']],
    'full' => ['2026-12-10 10:00:00', null, 20, 0, ['text' => 'Penuh', 'tone' => 'full']],
    'full with a waitlist' => ['2026-12-10 10:00:00', null, 20, 3, ['text' => 'Penuh, antrean 3', 'tone' => 'full']],
    'registration closed' => ['2026-12-16 08:00:00', null, 4, 0, ['text' => 'Pendaftaran ditutup', 'tone' => 'closed']],
    'ongoing' => ['2026-12-16 14:00:00', null, 4, 0, null],
    'finished' => ['2026-12-17 10:00:00', null, 4, 0, null],
    'cancelled' => ['2026-12-10 10:00:00', '2026-12-09 10:00:00', 4, 0, null],
]);

it('generates 6-character attendance codes from the readable alphabet', function () {
    for ($i = 0; $i < 50; $i++) {
        $code = Event::generateAttendanceCode();

        expect($code)->toHaveLength(6)
            ->and($code)->toMatch('/^['.Event::ATTENDANCE_CODE_ALPHABET.']{6}$/')
            ->and($code)->not->toMatch('/[0O1I]/');
    }
});

it('formats the attendance code with a dash for display', function (?string $code, ?string $display) {
    expect(unitEvent(['attendance_code' => $code])->attendance_code_display)->toBe($display);
})->with([
    'present' => ['K7Q2PX', 'K7Q-2PX'],
    'missing' => [null, null],
    'empty string' => ['', null],
]);

it('knows whether the review period has not started or has ended', function (string $now, bool $notStarted, bool $ended) {
    Carbon::setTestNow($now);

    $event = unitEvent();

    expect($event->reviewPeriodNotStarted())->toBe($notStarted)
        ->and($event->reviewPeriodEnded())->toBe($ended);
})->with([
    'one minute before opening' => ['2026-12-17 15:59:00', true, false],
    'at opening' => ['2026-12-17 16:00:00', false, false],
    'at closing' => ['2026-12-24 16:00:00', false, false],
    'one second after closing' => ['2026-12-24 16:00:01', false, true],
]);
