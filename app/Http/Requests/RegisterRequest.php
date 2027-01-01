<?php

namespace App\Http\Requests;

use App\Models\User;
use Gregwar\Captcha\PhraseBuilder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize the email before validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * Only the fields of the participant type taken from the email domain
     * are validated, so fields of other types never reach validated().
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['bail', 'required', 'string', 'max:255', 'email', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'captcha' => ['required', 'string', 'max:10'],
        ];

        return array_merge($rules, match ($this->participantType()) {
            'student' => [
                'nim' => ['required', 'string', 'digits_between:8,20', 'unique:users,nim'],
                'study_program_id' => ['required', 'integer', 'exists:study_programs,id'],
                'batch_year' => ['required', 'integer', Rule::in(User::batchYearOptions(now()->year))],
            ],
            'staff' => [
                'work_unit' => ['required', 'string', 'max:255'],
            ],
            default => [
                'institution' => ['nullable', 'string', 'max:150'],
            ],
        });
    }

    /**
     * Get the Indonesian field names used in error messages.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama lengkap',
            'email' => 'email',
            'password' => 'kata sandi',
            'captcha' => 'kode CAPTCHA',
            'nim' => 'NIM',
            'study_program_id' => 'program studi',
            'batch_year' => 'angkatan',
            'work_unit' => 'unit kerja',
            'institution' => 'asal instansi',
        ];
    }

    /**
     * Get the checks that run after the validation rules.
     *
     * The CAPTCHA phrase is pulled from the session, so it works only once.
     * A wrong answer reports only the CAPTCHA error, so other errors such as
     * a taken email stay hidden until the CAPTCHA is solved.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (): void {
                $phrase = $this->session()->pull('register_captcha_phrase');
                $answer = $this->input('captcha');

                if (! is_string($phrase) || ! is_string($answer) || ! PhraseBuilder::comparePhrases($phrase, $answer)) {
                    throw ValidationException::withMessages([
                        'captcha' => 'Jawaban CAPTCHA salah.',
                    ]);
                }
            },
        ];
    }

    /**
     * Get the participant type from the email domain.
     */
    public function participantType(): string
    {
        return User::participantTypeFromEmail((string) $this->input('email'));
    }
}
