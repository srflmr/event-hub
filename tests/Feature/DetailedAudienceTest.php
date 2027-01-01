<?php

use App\Exceptions\RegistrationRefused;
use App\Models\Event;
use App\Models\Faculty;
use App\Models\Registration;
use App\Models\StudyProgram;
use App\Models\User;
use App\Services\RegistrationService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->faculty = Faculty::factory()->create(['name' => 'Fakultas Teknologi dan Desain']);
    $this->program = StudyProgram::factory()->for($this->faculty)->create(['name' => 'Informatika']);
});

/**
 * Get the limit columns of an event for a mix of faculty, program and year.
 *
 * @return array<string, int|null>
 */
function audienceLimits(array $limits): array
{
    return [
        'audience' => 'students',
        'target_faculty_id' => in_array('faculty', $limits, true) ? test()->faculty->id : null,
        'target_study_program_id' => in_array('program', $limits, true) ? test()->program->id : null,
        'target_batch_year' => in_array('year', $limits, true) ? 2024 : null,
    ];
}

it('accepts only students within the limits, in the check and in the query', function (array $limits, array $eligible) {
    $sibling = StudyProgram::factory()->for($this->faculty)->create();
    $students = [
        'Informatika 2024' => User::factory()->student()->create(['study_program_id' => $this->program->id, 'batch_year' => 2024]),
        'Informatika 2023' => User::factory()->student()->create(['study_program_id' => $this->program->id, 'batch_year' => 2023]),
        'same faculty 2024' => User::factory()->student()->create(['study_program_id' => $sibling->id, 'batch_year' => 2024]),
        'other faculty 2024' => User::factory()->student()->create(['batch_year' => 2024]),
    ];
    User::factory()->staff()->create();
    $event = Event::factory()->create(audienceLimits($limits))->fresh();

    expect(array_keys(array_filter($students, fn (User $student): bool => $student->fresh()->isEligibleFor($event))))->toBe($eligible)
        ->and(User::eligibleFor($event)->orderBy('id')->pluck('id')->all())->toBe(array_values(array_map(fn (string $name): int => $students[$name]->id, $eligible)));
})->with([
    'no limit' => [[], ['Informatika 2024', 'Informatika 2023', 'same faculty 2024', 'other faculty 2024']],
    'faculty' => [['faculty'], ['Informatika 2024', 'Informatika 2023', 'same faculty 2024']],
    'study program' => [['program'], ['Informatika 2024', 'Informatika 2023']],
    'batch year' => [['year'], ['Informatika 2024', 'same faculty 2024', 'other faculty 2024']],
    'study program and batch year' => [['program', 'year'], ['Informatika 2024']],
]);

it('names the limits in the label and the refusal', function (array $limits, string $label, string $refusal) {
    $event = Event::factory()->create(audienceLimits($limits));

    expect($event->audience_label)->toBe($label)
        ->and($event->audience_refusal)->toBe($refusal);
})->with([
    'none' => [[], 'Mahasiswa', 'Kegiatan ini khusus mahasiswa.'],
    'faculty' => [['faculty'], 'Mahasiswa Fakultas Teknologi dan Desain', 'Kegiatan ini khusus mahasiswa Fakultas Teknologi dan Desain.'],
    'study program and batch year' => [['program', 'year'], 'Mahasiswa Informatika angkatan 2024', 'Kegiatan ini khusus mahasiswa Informatika angkatan 2024.'],
    'batch year' => [['year'], 'Mahasiswa angkatan 2024', 'Kegiatan ini khusus mahasiswa angkatan 2024.'],
]);

it('shows the event to other students but refuses their registration', function () {
    $event = Event::factory()->upcoming()->create([...audienceLimits(['program']), 'title' => 'Kuliah Tamu Informatika']);
    $student = User::factory()->student()->create();

    $this->actingAs($student)->get(route('home'))->assertSee('Kuliah Tamu Informatika');
    $this->get(route('events.show', $event))
        ->assertSee('Kegiatan ini khusus mahasiswa Informatika.')
        ->assertDontSee('Daftar kegiatan</button>', false);

    expect(fn () => app(RegistrationService::class)->register($student, $event))->toThrow(RegistrationRefused::class, 'Kegiatan ini khusus mahasiswa Informatika.');
    expect(Registration::count())->toBe(0);
});
