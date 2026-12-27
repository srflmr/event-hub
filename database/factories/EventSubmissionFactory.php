<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventSubmission>
 */
class EventSubmissionFactory extends Factory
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
            'type' => 'create',
            'changes' => null,
            'status' => 'pending',
            'admin_note' => null,
            'submitted_by' => User::factory()->organizer(),
            'decided_by' => null,
            'decided_at' => null,
        ];
    }
}
