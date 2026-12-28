<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ReviewRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'is_anonymous' => ['boolean'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['rating' => 'rating', 'comment' => 'komentar', 'is_anonymous' => 'pilihan anonim'];
    }

    /**
     * Get the review as ReviewService expects it.
     *
     * @return array{rating: int, comment: ?string, is_anonymous: bool}
     */
    public function review(): array
    {
        return [
            'rating' => (int) $this->validated('rating'),
            'comment' => $this->validated('comment'),
            'is_anonymous' => $this->boolean('is_anonymous'),
        ];
    }
}
