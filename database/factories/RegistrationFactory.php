<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Registration>
 */
class RegistrationFactory extends Factory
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
            'status' => 'registered',
            'attended_at' => null,
            'reminded_24h_at' => null,
            'reminded_1h_at' => null,
        ];
    }

    /**
     * Indicate that the participant attended the event.
     */
    public function attended(): static
    {
        return $this->afterMaking(function (Registration $registration) {
            $event = $registration->event;

            $registration->attended_at = fake()->dateTimeBetween($event->starts_at, $event->ends_at);
        });
    }
}
