<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory()->organizer(),
            'action' => 'event.updated',
            'subject_type' => Event::class,
            'subject_id' => Event::factory(),
            'details' => null,
            'channel' => 'web',
        ];
    }
}
