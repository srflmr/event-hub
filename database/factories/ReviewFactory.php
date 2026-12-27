<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attendance_id' => Attendance::factory(),
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->optional()->randomElement([
                'Materinya jelas dan mudah dipahami.',
                'Acaranya menarik, tetapi waktunya terlalu singkat.',
                'Pembicara menguasai materi dengan baik.',
                'Ruangannya nyaman dan acaranya tepat waktu.',
                'Semoga ada sesi lanjutan.',
            ]),
            'is_anonymous' => false,
        ];
    }
}
