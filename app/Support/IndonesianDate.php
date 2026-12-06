<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Formats dates the way AGENTS.md describes, in one place.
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
