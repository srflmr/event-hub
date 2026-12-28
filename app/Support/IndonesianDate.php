<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Formats dates for the UI in one place.
 *
 * The locale is set here, so the output does not depend on the app locale.
 */
final class IndonesianDate
{
    /**
     * Detail pages, forms and email: "Rabu, 16 Desember 2026".
     */
    public static function long(CarbonInterface $date): string
    {
        return $date->copy()->locale('id')->translatedFormat('l, j F Y');
    }

    /**
     * Cards, tables and notifications: "16 Des 2026".
     */
    public static function short(CarbonInterface $date): string
    {
        return $date->copy()->locale('id')->translatedFormat('j M Y');
    }

    /**
     * "13.00 WIB".
     */
    public static function time(CarbonInterface $date): string
    {
        return $date->format('H.i').' WIB';
    }

    /**
     * "Selasa, 15 Desember 2026 23.59 WIB".
     */
    public static function longWithTime(CarbonInterface $date): string
    {
        return self::long($date).' '.self::time($date);
    }

    /**
     * Lists where the date and time share a line: "20 Des 2026 19.30 WIB".
     */
    public static function shortWithTime(CarbonInterface $date): string
    {
        return self::short($date).' '.self::time($date);
    }

    /**
     * Notifications: "Baru saja", "5 menit lalu", "3 jam lalu", "Kemarin", "2 hari lalu", and the date after a week.
     */
    public static function ago(CarbonInterface $date): string
    {
        $minutes = (int) $date->diffInMinutes(now(), absolute: true);
        $days = (int) $date->copy()->startOfDay()->diffInDays(now()->startOfDay(), absolute: true);

        return match (true) {
            $minutes < 1 => 'Baru saja',
            $minutes < 60 => "{$minutes} menit lalu",
            $days === 0 => intdiv($minutes, 60).' jam lalu',
            $days === 1 => 'Kemarin',
            $days <= 7 => "{$days} hari lalu",
            default => self::short($date),
        };
    }

    /**
     * Month of the date block on posters: "Des".
     */
    public static function shortMonth(CarbonInterface $date): string
    {
        return $date->copy()->locale('id')->translatedFormat('M');
    }

    /**
     * Cards and the detail page: "13.00–16.00 WIB" on one day, otherwise
     * "13.00 WIB sampai 17 Des 2026 12.00 WIB".
     */
    public static function timeRange(CarbonInterface $start, CarbonInterface $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->format('H.i').'–'.$end->format('H.i').' WIB';
        }

        return self::time($start).' sampai '.self::short($end).' '.self::time($end);
    }

    /**
     * "Sabtu, 5 Desember 2026 08.00–20.00 WIB" on one day, otherwise
     * "Sabtu, 5 Desember 2026 08.00 WIB sampai Minggu, 6 Desember 2026 12.00 WIB".
     */
    public static function range(CarbonInterface $start, CarbonInterface $end): string
    {
        if ($start->isSameDay($end)) {
            return self::long($start).' '.$start->format('H.i').'–'.$end->format('H.i').' WIB';
        }

        return self::longWithTime($start).' sampai '.self::longWithTime($end);
    }
}
