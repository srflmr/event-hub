<?php

use App\Support\IndonesianDate;
use Illuminate\Support\Carbon;

it('formats the long date', function () {
    expect(IndonesianDate::long(Carbon::create(2026, 12, 16, 13, 0)))->toBe('Rabu, 16 Desember 2026');
});

it('formats the short date', function () {
    expect(IndonesianDate::short(Carbon::create(2026, 12, 16, 13, 0)))->toBe('16 Des 2026');
});

it('formats the time with a dot and WIB', function () {
    expect(IndonesianDate::time(Carbon::create(2026, 12, 16, 13, 0)))->toBe('13.00 WIB');
});

it('joins the long date and the time with a space', function () {
    expect(IndonesianDate::longWithTime(Carbon::create(2026, 12, 15, 23, 59)))->toBe('Selasa, 15 Desember 2026 23.59 WIB');
});

it('joins the short date and the time with a space', function () {
    expect(IndonesianDate::shortWithTime(Carbon::create(2026, 12, 20, 19, 30)))->toBe('20 Des 2026 19.30 WIB');
});

it('formats a range on one day with an en dash', function () {
    $start = Carbon::create(2026, 12, 16, 13, 0);
    $end = Carbon::create(2026, 12, 16, 16, 0);

    expect(IndonesianDate::range($start, $end))->toBe('Rabu, 16 Desember 2026 13.00–16.00 WIB');
});

it('formats a range over two days with "sampai"', function () {
    $start = Carbon::create(2026, 12, 5, 8, 0);
    $end = Carbon::create(2026, 12, 6, 12, 0);

    expect(IndonesianDate::range($start, $end))
        ->toBe('Sabtu, 5 Desember 2026 08.00 WIB sampai Minggu, 6 Desember 2026 12.00 WIB');
});

it('formats a time range on one day with an en dash', function () {
    $start = Carbon::create(2026, 12, 16, 13, 0);
    $end = Carbon::create(2026, 12, 16, 16, 0);

    expect(IndonesianDate::timeRange($start, $end))->toBe('13.00–16.00 WIB');
});

it('formats a time range over two days with the end date', function () {
    $start = Carbon::create(2026, 12, 16, 13, 0);
    $end = Carbon::create(2026, 12, 17, 12, 0);

    expect(IndonesianDate::timeRange($start, $end))->toBe('13.00 WIB sampai 17 Des 2026 12.00 WIB');
});

it('says how long ago something happened', function (string $date, string $text) {
    Carbon::setTestNow('2026-12-16 10:00:00');

    expect(IndonesianDate::ago(Carbon::parse($date)))->toBe($text);

    Carbon::setTestNow();
})->with([
    ['2026-12-16 09:59:01', 'Baru saja'],
    ['2026-12-16 09:59:00', '1 menit lalu'],
    ['2026-12-16 09:00:01', '59 menit lalu'],
    ['2026-12-16 09:00:00', '1 jam lalu'],
    ['2026-12-16 00:00:00', '10 jam lalu'],
    ['2026-12-15 23:59:59', 'Kemarin'],
    ['2026-12-15 00:00:00', 'Kemarin'],
    ['2026-12-14 23:59:59', '2 hari lalu'],
    ['2026-12-09 00:00:00', '7 hari lalu'],
    ['2026-12-08 23:59:59', '8 Des 2026'],
]);

it('formats the short month of the date block', function (int $month, string $label) {
    expect(IndonesianDate::shortMonth(Carbon::create(2026, $month, 16)))->toBe($label);
})->with([
    [1, 'Jan'],
    [5, 'Mei'],
    [8, 'Agt'],
    [12, 'Des'],
]);
