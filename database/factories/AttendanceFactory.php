<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Attendance>
 */
class AttendanceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'user_id' => User::factory(),
            'name' => null,
            'participant_type' => null,
            'institution' => null,
            'source' => 'code',
            'recorded_by' => null,
            'attended_at' => now(),
        ];
    }

    /**
     * Indicate a person without an account, added by hand.
     */
    public function walkIn(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'name' => fake()->name(),
            'participant_type' => fake()->randomElement(['student', 'staff', 'public']),
            'source' => 'manual',
        ]);
    }
}
