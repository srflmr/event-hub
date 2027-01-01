<?php

namespace App\Http\Requests;

use App\Models\Event;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EventRequest extends FormRequest
{
    /**
     * Controllers authorize with Gate::authorize(), so the request allows everyone.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Store the contact phone as +62 and line breaks as \n before they are validated.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('contact_phone'))) {
            $this->merge(['contact_phone' => PhoneNumber::normalize(trim($this->input('contact_phone')))]);
        }

        foreach (['description', 'requirements'] as $field) {
            if (! is_string($this->input($field))) {
                continue;
            }

            // Browsers send line breaks as \r\n. Text that differs only in its line breaks is not a change.
            $text = str_replace("\r\n", "\n", $this->input($field));
            $saved = $this->route('event')?->{$field};
            $this->merge([$field => $saved !== null && str_replace("\r\n", "\n", $saved) === $text ? $saved : $text]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Event|null $event */
        $event = $this->route('event');
        $closesChanged = $event !== null && $this->input('registration_closes_at') !== $event->registration_closes_at->format('Y-m-d\TH:i');

        return self::rulesFor($event, $closesChanged);
    }

    /**
     * Get the rules for the values of an event. An approval checks submitted values with the same rules.
     *
     * @return array<string, mixed>
     */
    public static function rulesFor(?Event $event, bool $closesChanged): array
    {
        // The registration deadline of a published event may be over, so it stays valid as long as it is not changed.
        $checkCloses = $event?->approved_at === null || $closesChanged;
        $minQuota = max(1, $event?->registrations()->where('status', 'registered')->count() ?? 0);

        return [
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(['seminar', 'workshop', 'competition', 'other'])],
            'description' => ['required', 'string', 'max:5000'],
            'poster' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_poster' => ['nullable', 'boolean'],
            'requirements' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'registration_closes_at' => array_values(array_filter(['required', 'date', 'before_or_equal:starts_at', $checkCloses ? 'after:now' : null])),
            'format' => ['required', Rule::in(['offline', 'online', 'hybrid'])],
            'location' => ['nullable', 'required_if:format,offline,hybrid', 'string', 'max:200'],
            'online_url' => ['nullable', 'required_if:format,online,hybrid', 'url:https', 'max:500'],
            'quota' => ['required', 'integer', 'min:'.$minQuota, 'max:1000'],
            'audience' => ['required', Rule::in($event?->registrations()->exists() ? $event->widerAudiences() : array_keys(Event::AUDIENCES))],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_phone' => ['required', 'string', 'regex:/^\+628\d{7,11}$/'],
            'review_period_days' => ['required', 'integer', 'between:2,31'],
            'waitlist' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Get the custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::messagesFor($this->route('event'));
    }

    /**
     * Get the messages that belong to rulesFor().
     *
     * @return array<string, string>
     */
    public static function messagesFor(?Event $event): array
    {
        $messages = [
            'starts_at.after' => 'Waktu mulai harus setelah saat ini.',
            'registration_closes_at.after' => 'Batas pendaftaran harus setelah saat ini.',
            'registration_closes_at.before_or_equal' => 'Batas pendaftaran tidak boleh melewati waktu mulai.',
            'ends_at.after' => 'Waktu selesai harus setelah waktu mulai.',
            'location.required_if' => 'Lokasi wajib diisi untuk kegiatan Onsite dan Hybrid.',
            'online_url.required_if' => 'Tautan online wajib diisi untuk kegiatan Online dan Hybrid.',
            'contact_phone.regex' => 'Nomor kontak harus nomor ponsel Indonesia, misalnya 0812-3456-7890.',
        ];

        if ($event !== null) {
            if ($event->registrations()->exists()) {
                $messages['audience.in'] = 'Terbuka untuk hanya bisa diperluas, karena sudah ada pendaftar atau antrean.';
            }

            if ($event->registrations()->where('status', 'registered')->exists()) {
                $messages['quota.min'] = 'Kuota tidak boleh kurang dari jumlah pendaftar (:min).';
            }
        }

        return $messages;
    }

    /**
     * Get the Indonesian field names used in error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'judul',
            'category' => 'kategori',
            'description' => 'deskripsi',
            'poster' => 'poster',
            'requirements' => 'syarat peserta',
            'starts_at' => 'waktu mulai',
            'ends_at' => 'waktu selesai',
            'registration_closes_at' => 'batas pendaftaran',
            'format' => 'bentuk kegiatan',
            'location' => 'lokasi',
            'online_url' => 'tautan online',
            'quota' => 'kuota',
            'audience' => 'Terbuka untuk',
            'contact_name' => 'nama kontak',
            'contact_phone' => 'nomor kontak',
            'review_period_days' => 'masa ulasan',
            'waitlist' => 'antrean',
        ];
    }

    /**
     * Get the validated event columns, without the poster upload fields and the checkbox of the waitlist.
     *
     * @return array<string, mixed>
     */
    public function eventData(): array
    {
        $data = self::withoutUnusedPlace(collect($this->validated())->except(['poster', 'remove_poster', 'waitlist'])->all());
        $event = $this->route('event');

        // The form has no waitlist choice for an approved event, which sets it in Ringkasan.
        if ($event?->approved_at === null) {
            $data['waitlist_status'] = $this->boolean('waitlist') ? 'open' : 'off';
        }

        // The detailed audience fields are not built yet, so they stay empty.
        $data['target_faculty_id'] = null;
        $data['target_study_program_id'] = null;
        $data['target_batch_year'] = null;

        return $data;
    }

    /**
     * Empty the link or the place left over from another format, so it is not shown.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutUnusedPlace(array $data): array
    {
        return match ($data['format']) {
            'offline' => [...$data, 'online_url' => null],
            'online' => [...$data, 'location' => null],
            default => $data,
        };
    }
}
