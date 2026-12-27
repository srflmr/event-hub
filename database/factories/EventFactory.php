<?php

namespace Database\Factories;

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $format = fake()->randomElement(['offline', 'online', 'hybrid']);

        return [
            'organizer_id' => User::factory()->organizer(),
            'title' => fake()->randomElement(['Seminar', 'Workshop', 'Pelatihan', 'Lomba']).' '.fake()->words(3, true),
            'description' => fake()->paragraph(),
            'category' => fake()->randomElement(['seminar', 'workshop', 'competition', 'other']),
            'poster' => null,
            'format' => $format,
            'location' => $format === 'online' ? null : fake()->randomElement([
                'Auditorium Utama',
                'Gedung A Lantai 3',
                'Aula Fakultas Ekonomi dan Bisnis',
                'Laboratorium Komputer 2',
            ]),
            'online_url' => $format === 'offline' ? null : 'https://meet.example.com/'.Str::lower(Str::random(10)),
            ...$this->schedule(fake()->numberBetween(3, 30)),
            'quota' => fake()->numberBetween(20, 200),
            'contact_name' => fake()->name(),
            'contact_phone' => '+628'.fake()->numerify('#########'),
            'requirements' => fake()->optional()->sentence(),
            'audience' => fake()->randomElement(['public', 'campus', 'students']),
            'target_faculty_id' => null,
            'target_study_program_id' => null,
            'target_batch_year' => null,
            'review_period_days' => 7,
            'waitlist_status' => 'off',
            'attendance_code' => null,
            'approved_at' => now(),
            'cancelled_at' => null,
            'late_attendance_reminder_sent_at' => null,
        ];
    }

    /**
     * Indicate that the event starts in the future.
     */
    public function upcoming(): static
    {
        return $this->state(fn (array $attributes) => $this->schedule(fake()->numberBetween(3, 30)));
    }

    /**
     * Indicate that the event ended more than 24 hours ago.
     */
    public function past(): static
    {
        return $this->state(fn (array $attributes) => $this->schedule(-fake()->numberBetween(3, 30)));
    }

    /**
     * Indicate that the event was submitted to the admin and is waiting, or got another answer than approval.
     */
    public function unapproved(string $status = 'pending', ?string $adminNote = null): static
    {
        return $this->state(['approved_at' => null])->afterCreating(function (Event $event) use ($status, $adminNote): void {
            EventSubmission::factory()->for($event)->create([
                'status' => $status,
                'admin_note' => $adminNote,
                'submitted_by' => $event->organizer_id,
                'decided_at' => $status === 'pending' ? null : now(),
            ]);
        });
    }

    /**
     * Indicate that the event was cancelled.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'cancelled_at' => now(),
        ]);
    }

    /**
     * Build consistent start, end and registration close times.
     *
     * @return array<string, Carbon>
     */
    private function schedule(int $daysFromNow): array
    {
        $startsAt = now()->addDays($daysFromNow)->setTime(fake()->numberBetween(8, 15), 0);

        return [
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(fake()->numberBetween(2, 4)),
            'registration_closes_at' => $startsAt->copy()->subDay(),
        ];
    }
}
