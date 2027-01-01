<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\EventRequest;
use Illuminate\Support\Carbon;

/**
 * The event form as JSON. The rules are the same, but times may have an offset.
 *
 * The poster and the faculty, study program and batch year are set on the website. They stay as they are.
 */
class ApiEventRequest extends EventRequest
{
    private const array DATES = ['starts_at', 'ends_at', 'registration_closes_at'];

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (self::DATES as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => self::toFormTime($value)]);
            }
        }

        // The request replaces the event, so a field that is left out does not keep its old value.
        $this->mergeIfMissing(['requirements' => null, 'location' => null, 'online_url' => null]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['poster'], $rules['remove_poster'], $rules['target_faculty_id'], $rules['target_study_program_id'], $rules['target_batch_year']);

        foreach (self::DATES as $field) {
            $rules[$field] = ['bail', 'required', 'date_format:Y-m-d\TH:i', ...$rules[$field]];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            ...array_fill_keys(
                array_map(fn (string $field): string => $field.'.date_format', self::DATES),
                'Kolom :attribute harus berupa waktu ISO 8601, misalnya 2027-01-15T13:00:00+07:00.',
            ),
        ];
    }

    /**
     * Write an ISO 8601 time the way the form does: in the time zone of the application, without seconds.
     *
     * Anything else is returned as it is, and the validation refuses it.
     */
    private static function toFormTime(string $value): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d+)?)?(Z|[+-]\d{2}:\d{2})?$/', $value, $parts) !== 1
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $value;
        }

        return Carbon::parse($value, config('app.timezone'))->setTimezone(config('app.timezone'))->format('Y-m-d\TH:i');
    }
}
