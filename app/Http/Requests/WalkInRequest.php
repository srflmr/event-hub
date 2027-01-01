<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WalkInRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('changeAttendance', $this->route('event'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request. A person without an account needs a name and a type.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['bail', 'nullable', 'string', 'max:255', 'email'],
            'name' => ['nullable', 'required_without:email', 'string', 'max:255'],
            'participant_type' => ['nullable', 'required_without:email', Rule::in(array_keys(User::PARTICIPANT_TYPES))],
            'institution' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required_without' => 'Isi nama lengkap jika orang ini tidak punya akun.',
            'participant_type.required_without' => 'Pilih jenis peserta jika orang ini tidak punya akun.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama lengkap',
            'participant_type' => 'jenis peserta',
            'institution' => 'instansi atau unit kerja',
        ];
    }

    /**
     * Get the validated input with every field present.
     *
     * @return array{email: ?string, name: ?string, participant_type: ?string, institution: ?string}
     */
    public function walkIn(): array
    {
        return [...array_fill_keys(['email', 'name', 'participant_type', 'institution'], null), ...$this->validated()];
    }
}
