<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use DateTimeInterface;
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
            'reminded_24h_at' => null,
            'reminded_1h_at' => null,
        ];
    }

    /**
     * Record the participant as present with the attendance code, at the given time or at a random time during the event.
     */
    public function attended(DateTimeInterface|string|null $at = null): static
    {
        return $this->afterCreating(function (Registration $registration) use ($at) {
            $event = $registration->event;

            Attendance::factory()->create([
                'event_id' => $registration->event_id,
                'user_id' => $registration->user_id,
                'attended_at' => $at ?? fake()->dateTimeBetween($event->starts_at, $event->ends_at),
            ]);
        });
    }
}
