<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    /**
     * Organizers cannot edit their data, because the name is managed by the admin.
     */
    public function authorize(): bool
    {
        return $this->user()->role !== 'organizer';
    }

    /**
     * Get the rules for the user's own account type, the same as RegisterRequest.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();

        $rules = [
            'name' => ['required', 'string', 'max:255'],
        ];

        // The role is checked first, because an admin has no participant type.
        if ($user->role !== 'participant') {
            return $rules;
        }

        return array_merge($rules, match ($user->participant_type) {
            'student' => [
                'study_program_id' => ['required', 'integer', 'exists:study_programs,id'],
                'batch_year' => ['required', 'integer', 'between:2000,'.now()->year],
            ],
            'staff' => [
                'unit' => ['required', 'string', 'max:255'],
            ],
            default => [
                'institution' => ['nullable', 'string', 'max:255'],
            ],
        });
    }
}
