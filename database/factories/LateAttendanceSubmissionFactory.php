<?php

namespace Database\Factories;

use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<LateAttendanceSubmission>
 */
class LateAttendanceSubmissionFactory extends Factory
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
            'decision_note' => null,
            'decided_by' => null,
            'decided_at' => null,
        ];
    }
}
