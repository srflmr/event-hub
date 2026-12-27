<?php

namespace Database\Factories;

use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => 'participant',
            'participant_type' => 'public',
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the user is an admin.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => fake()->unique()->userName().'@dummyuniversity.ac.id',
            'role' => 'admin',
            'participant_type' => null,
        ]);
    }

    /**
     * Indicate that the user is an organizer (a campus unit account).
     */
    public function organizer(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => fake()->randomElement([
                'Himpunan Mahasiswa Informatika',
                'Badan Eksekutif Mahasiswa',
                'Pusat Karier',
                'Unit Kegiatan Mahasiswa Fotografi',
                'Biro Kemahasiswaan',
            ]),
            'email' => fake()->unique()->userName().'@dummyuniversity.ac.id',
            'role' => 'organizer',
            'participant_type' => null,
            'work_unit' => null,
        ]);
    }

    /**
     * Indicate that the user is a student participant.
     */
    public function student(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => fake()->unique()->userName().'@student.dummyuniversity.ac.id',
            'role' => 'participant',
            'participant_type' => 'student',
            'nim' => fake()->unique()->numerify('##########'),
            'study_program_id' => StudyProgram::factory(),
            'batch_year' => fake()->numberBetween(now()->year - 5, now()->year - 1),
        ]);
    }

    /**
     * Indicate that the user is a staff participant.
     */
    public function staff(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => fake()->unique()->userName().'@dummyuniversity.ac.id',
            'role' => 'participant',
            'participant_type' => 'staff',
            'work_unit' => fake()->randomElement([
                'Fakultas Teknologi dan Desain',
                'Fakultas Ekonomi dan Bisnis',
                'Biro Akademik',
                'Perpustakaan',
            ]),
        ]);
    }

    /**
     * Indicate that the user is a public participant.
     */
    public function publicParticipant(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => fake()->unique()->userName().'@'.fake()->randomElement(['example.com', 'example.net', 'example.org']),
            'role' => 'participant',
            'participant_type' => 'public',
            'institution' => fake()->optional()->company(),
        ]);
    }
}
