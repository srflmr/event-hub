<?php

use App\Models\Faculty;
use App\Models\StudyProgram;
use Database\Seeders\FacultySeeder;
use Illuminate\Support\Facades\Cache;

it('groups study programs by faculty, both sorted by name', function () {
    $teknik = Faculty::factory()->create(['name' => 'Fakultas Teknik']);
    $ekonomi = Faculty::factory()->create(['name' => 'Fakultas Ekonomi']);
    $sistemInformasi = StudyProgram::factory()->for($teknik)->create(['name' => 'Sistem Informasi']);
    $informatika = StudyProgram::factory()->for($teknik)->create(['name' => 'Informatika']);
    $manajemen = StudyProgram::factory()->for($ekonomi)->create(['name' => 'Manajemen']);

    expect(Faculty::studyProgramOptions())->toBe([
        ['id' => $manajemen->faculty_id, 'name' => 'Fakultas Ekonomi', 'study_programs' => [
            ['id' => $manajemen->id, 'name' => 'Manajemen'],
        ]],
        ['id' => $informatika->faculty_id, 'name' => 'Fakultas Teknik', 'study_programs' => [
            ['id' => $informatika->id, 'name' => 'Informatika'],
            ['id' => $sistemInformasi->id, 'name' => 'Sistem Informasi'],
        ]],
    ]);
});

it('serves the study program options from the cache until the seeder clears it', function () {
    $faculty = Faculty::factory()->create(['name' => 'Fakultas Teknik']);
    StudyProgram::factory()->for($faculty)->create(['name' => 'Informatika']);

    Faculty::studyProgramOptions();
    StudyProgram::factory()->for($faculty)->create(['name' => 'Sistem Informasi']);

    expect(Faculty::studyProgramOptions()[0]['study_programs'])->toHaveCount(1);

    $this->seed(FacultySeeder::class);

    expect(Cache::has(Faculty::STUDY_PROGRAM_OPTIONS_CACHE_KEY))->toBeFalse();
});
