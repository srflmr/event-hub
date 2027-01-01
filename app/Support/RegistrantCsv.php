<?php

namespace App\Support;

use App\Models\Registration;

/**
 * Writes the registered participants of an event as CSV.
 *
 * The semicolon and the byte order mark make Excel with Indonesian settings open the file with the right columns and letters.
 */
final class RegistrantCsv
{
    private const HEADINGS = [
        'Nama', 'Email', 'Jenis peserta', 'NIM', 'Program studi', 'Angkatan', 'Unit kerja atau instansi', 'Terdaftar pada', 'Kehadiran',
    ];

    /**
     * Write the whole file. Load the registrations with user.studyProgram and Registration::withAttendedAt().
     *
     * @param  iterable<Registration>  $registrations
     * @param  resource  $stream
     */
    public static function write(iterable $registrations, $stream): void
    {
        fwrite($stream, "\u{FEFF}");
        self::row($stream, self::HEADINGS);

        foreach ($registrations as $registration) {
            $user = $registration->user;

            self::row($stream, [
                self::withoutFormula($user->name),
                self::withoutFormula($user->email),
                $user->participant_type_label,
                self::digitsAsText($user->nim),
                self::withoutFormula((string) $user->studyProgram?->name),
                $user->batch_year,
                self::withoutFormula((string) ($user->work_unit ?? $user->institution)),
                $registration->created_at->format('Y-m-d H:i'),
                $registration->attended_at === null ? 'Belum tercatat' : 'Hadir',
            ]);
        }
    }

    /**
     * @param  resource  $stream
     * @param  list<int|string|null>  $cells
     */
    private static function row($stream, array $cells): void
    {
        fputcsv($stream, $cells, ';', escape: '', eol: "\r\n");
    }

    /**
     * Put an apostrophe before text that a spreadsheet would run as a formula.
     */
    private static function withoutFormula(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r\n]/', $cell) === 1 ? "'".$cell : $cell;
    }

    /**
     * Write a NIM as ="0706012510001". A spreadsheet would read it as a number, and lose its first zero and the digits after the 15th.
     */
    private static function digitsAsText(?string $nim): string
    {
        return $nim !== null && ctype_digit($nim) ? '="'.$nim.'"' : self::withoutFormula((string) $nim);
    }
}
