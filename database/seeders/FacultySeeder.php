<?php

namespace Database\Seeders;

use App\Models\Faculty;
use Illuminate\Database\Seeder;

class FacultySeeder extends Seeder
{
    /**
     * Seed the faculties and study programs of Dummy University.
     */
    public function run(): void
    {
        $faculties = [
            'Fakultas Teknologi dan Desain' => ['Informatika', 'Sistem Informasi', 'Desain Komunikasi Visual'],
            'Fakultas Ekonomi dan Bisnis' => ['Manajemen', 'Akuntansi'],
            'Fakultas Ilmu Sosial dan Humaniora' => ['Ilmu Komunikasi', 'Psikologi'],
            'Fakultas Sains dan Kesehatan' => ['Biologi', 'Farmasi'],
        ];

        foreach ($faculties as $facultyName => $programs) {
            $faculty = Faculty::create(['name' => $facultyName]);

            foreach ($programs as $programName) {
                $faculty->studyPrograms()->create(['name' => $programName]);
            }
        }
    }
}
