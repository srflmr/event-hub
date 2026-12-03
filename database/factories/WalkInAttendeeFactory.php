<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\WalkInAttendee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WalkInAttendee>
 */
class WalkInAttendeeFactory extends Factory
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
            'name' => fake()->name(),
        ];
    }
}
