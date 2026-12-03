<?php

namespace Database\Factories;

use App\Models\AttendanceRequest;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AttendanceRequest>
 */
class AttendanceRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'registration_id' => Registration::factory(),
            'proof_path' => 'attendance-proofs/'.Str::random(40).'.jpg',
            'status' => 'pending',
            'review_note' => null,
            'reviewed_at' => null,
        ];
    }
}
