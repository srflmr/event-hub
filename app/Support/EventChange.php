<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shows the changed fields of an event submission in the UI.
 *
 * Values are raw column values, as saved in event_submissions.changes.
 */
final class EventChange
{
    /**
     * The labels of the event form, in the order of the form.
     */
    public const LABELS = [
        'title' => 'Judul',
        'category' => 'Kategori',
        'description' => 'Deskripsi',
        'requirements' => 'Syarat peserta',
        'starts_at' => 'Mulai',
        'ends_at' => 'Selesai',
        'registration_closes_at' => 'Batas pendaftaran',
        'format' => 'Bentuk kegiatan',
        'location' => 'Lokasi',
        'online_url' => 'Tautan online',
        'quota' => 'Kuota',
        'audience' => 'Terbuka untuk',
        'contact_name' => 'Nama kontak',
        'contact_phone' => 'Nomor kontak',
        'review_period_days' => 'Masa ulasan',
        'poster' => 'Poster',
    ];

    /**
     * Names that read well inside a sentence, where the label does not.
     */
    private const NAMES = [
        'starts_at' => 'waktu mulai',
        'ends_at' => 'waktu selesai',
        'audience' => 'pilihan Terbuka untuk',
    ];

    private const DATES = ['starts_at', 'ends_at', 'registration_closes_at'];

    /**
     * Get the changes for the API: times as ISO 8601 and a poster as its address.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function forApi(array $changes): array
    {
        $values = [];

        foreach (self::fields($changes) as $field) {
            foreach (['old', 'new'] as $side) {
                $value = $changes[$field][$side];
                $values[$field][$side] = match (true) {
                    $value === null => null,
                    in_array($field, self::DATES, true) => Carbon::parse($value)->toAtomString(),
                    $field === 'poster' => Storage::disk('public')->url($value),
                    default => $value,
                };
            }
        }

        return $values;
    }

    /**
     * Get one short line per changed field, such as "Kuota: 40 → 60".
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     * @return list<string>
     */
    public static function lines(array $changes): array
    {
        return array_values(array_map(
            fn (string $field): string => self::LABELS[$field].': '.self::line($field, $changes[$field]['old'], $changes[$field]['new']),
            self::fields($changes),
        ));
    }

    /**
     * Get the full old and new value per changed field, for the admin.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    public static function rows(array $changes): array
    {
        return array_values(array_map(fn (string $field): array => [
            'field' => $field,
            'label' => self::LABELS[$field],
            'old' => self::value($field, $changes[$field]['old']),
            'new' => self::value($field, $changes[$field]['new']),
        ], self::fields($changes)));
    }

    /**
     * Get the changed fields in the order of the form.
     *
     * @param  array<string, mixed>  $changes
     * @return list<string>
     */
    public static function fields(array $changes): array
    {
        return array_values(array_intersect(array_keys(self::LABELS), array_keys($changes)));
    }

    /**
     * Say which fields changed, such as "lokasi dan kuota berubah", or how many when there are more than two.
     *
     * Columns that are not on the event form are left out, so nothing may remain.
     *
     * @param  list<string>  $fields
     */
    public static function summary(array $fields): ?string
    {
        $names = array_map(fn (string $field): string => self::NAMES[$field] ?? lcfirst(self::LABELS[$field]), self::fields(array_flip($fields)));

        return match (true) {
            $names === [] => null,
            count($names) > 2 => count($names).' isian berubah',
            default => implode(' dan ', $names).' berubah',
        };
    }

    private static function line(string $field, mixed $old, mixed $new): string
    {
        if ($field === 'poster') {
            return match (true) {
                $old === null => 'ditambahkan',
                $new === null => 'dihapus',
                default => 'diganti',
            };
        }

        if (in_array($field, self::DATES, true)) {
            [$from, $to] = [Carbon::parse($old), Carbon::parse($new)];

            return $from->isSameDay($to)
                ? $from->format('H.i').' → '.IndonesianDate::time($to)
                : IndonesianDate::shortWithTime($from).' → '.IndonesianDate::shortWithTime($to);
        }

        return Str::limit(self::value($field, $old), 60).' → '.Str::limit(self::value($field, $new), 60);
    }

    private static function value(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        if (in_array($field, self::DATES, true)) {
            return IndonesianDate::longWithTime(Carbon::parse($value));
        }

        return match ($field) {
            'category' => (new Event(['category' => $value]))->category_label ?? $value,
            'format' => (new Event(['format' => $value]))->format_label ?? $value,
            'audience' => (new Event(['audience' => $value]))->audience_label ?? $value,
            'contact_phone' => PhoneNumber::display($value),
            'review_period_days' => $value.' hari',
            default => (string) $value,
        };
    }
}
