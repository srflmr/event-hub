<?php

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Faculty;
use App\Models\Registration;
use App\Models\StudyProgram;
use App\Models\User;
use App\Notifications\EventSubmissionOvertaken;
use App\Support\EventChange;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo('2027-01-05 09:00:00');
    $this->faculty = Faculty::factory()->create(['name' => 'Fakultas Teknologi dan Desain']);
    $this->program = StudyProgram::factory()->for($this->faculty)->create(['name' => 'Informatika']);
    $this->otherProgram = StudyProgram::factory()->for(Faculty::factory()->create(['name' => 'Fakultas Sains']))->create(['name' => 'Biologi']);
    $this->admin = User::factory()->admin()->create();
    $this->organizer = User::factory()->organizer()->create();
});

/**
 * Create a published event for students with the given limits.
 */
function studentEvent(array $limits = []): Event
{
    return Event::factory()->for(test()->organizer, 'organizer')->upcoming()->create([
        'audience' => 'students', 'format' => 'offline', 'location' => 'Aula', 'online_url' => null, 'poster' => null, 'contact_phone' => '+6281234567890', ...$limits,
    ]);
}

/**
 * Send the edit form of an event with another audience.
 */
function saveAudience(User $user, Event $event, array $changes)
{
    return test()->actingAs($user)->put(route('manage.events.update', $event), [
        ...$event->only(['title', 'category', 'description', 'requirements', 'format', 'location', 'audience', 'contact_name', 'contact_phone', 'quota', 'review_period_days']),
        'starts_at' => $event->starts_at->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at->format('Y-m-d\TH:i'),
        'registration_closes_at' => $event->registration_closes_at->format('Y-m-d\TH:i'),
        'target' => '',
        'target_batch_year' => '',
        ...$changes,
    ]);
}

it('saves the chosen limits and empties them for another audience', function (array $form, array $saved) {
    $event = studentEvent(['target_study_program_id' => $this->otherProgram->id, 'target_batch_year' => 2023]);
    $form = array_map(fn (string $value): string => str_replace(['F', 'P'], [$this->faculty->id, $this->program->id], $value), $form);

    saveAudience($this->admin, $event, $form)->assertSessionHasNoErrors();

    expect($event->fresh()->only(Event::AUDIENCE_FIELDS))->toBe([
        'audience' => $form['audience'] ?? 'students',
        'target_faculty_id' => ($saved['faculty'] ?? false) ? $this->faculty->id : null,
        'target_study_program_id' => ($saved['program'] ?? false) ? $this->program->id : null,
        'target_batch_year' => $saved['year'] ?? null,
    ]);
})->with([
    'faculty' => [['target' => 'faculty-F'], ['faculty' => true]],
    'study program and batch year' => [['target' => 'program-P', 'target_batch_year' => '2024'], ['program' => true, 'year' => 2024]],
    'no limit' => [['target' => '', 'target_batch_year' => ''], []],
    'another audience' => [['audience' => 'public', 'target' => 'program-P', 'target_batch_year' => '2024'], []],
]);

it('refuses a choice that is not in the lists', function (array $form, string $field) {
    saveAudience($this->admin, studentEvent(), $form)->assertSessionHasErrors($field);
})->with([
    'unknown faculty' => [['target' => 'faculty-999999'], 'target_faculty_id'],
    'unknown study program' => [['target' => 'program-999999'], 'target_study_program_id'],
    'unknown kind' => [['target' => 'semua'], 'target_faculty_id'],
    'batch year in the future' => [['target_batch_year' => '2028'], 'target_batch_year'],
    'batch year too long ago' => [['target_batch_year' => '2019'], 'target_batch_year'],
]);

it('shows the saved limits in the form and keeps an old batch year as a choice', function () {
    $event = studentEvent(['target_study_program_id' => $this->program->id, 'target_batch_year' => 2018]);

    $html = preg_replace('/\s+/', ' ', $this->actingAs($this->admin)->get(route('manage.events.edit', $event))->assertOk()->getContent());

    expect($html)->toContain('<option value="program-'.$this->program->id.'" selected >Informatika</option>')
        ->toContain('<option value="2018" selected >2018</option>')
        ->toContain('<option value="faculty-'.$this->faculty->id.'" >Fakultas Teknologi dan Desain (semua prodi)</option>');

    saveAudience($this->admin, $event, ['target' => 'program-'.$this->program->id, 'target_batch_year' => '2018', 'quota' => 90])->assertSessionHasNoErrors();
});

it('only widens the limits once someone registered', function () {
    $event = studentEvent(['target_study_program_id' => $this->program->id, 'target_batch_year' => 2024]);
    Registration::factory()->for($event)->create();
    $message = 'Terbuka untuk hanya bisa diperluas, karena sudah ada pendaftar atau antrean.';
    $same = ['target' => 'program-'.$this->program->id, 'target_batch_year' => '2024'];

    $html = preg_replace('/\s+/', ' ', $this->actingAs($this->admin)->get(route('manage.events.edit', $event))->getContent());
    expect($html)->toContain('<option value="program-'.$this->otherProgram->id.'" disabled>')
        ->toContain('<option value="faculty-'.$this->faculty->id.'" >')
        ->toContain('<option value="2023" disabled>');

    saveAudience($this->admin, $event, [...$same, 'target' => 'program-'.$this->otherProgram->id])->assertSessionHasErrors(['target_study_program_id' => $message]);
    saveAudience($this->admin, $event, [...$same, 'target' => 'faculty-'.$this->otherProgram->faculty_id])->assertSessionHasErrors(['target_faculty_id' => $message]);
    saveAudience($this->admin, $event, [...$same, 'target_batch_year' => '2023'])->assertSessionHasErrors(['target_batch_year' => $message]);

    foreach ([$same, [...$same, 'target' => 'faculty-'.$this->faculty->id], ['target' => 'faculty-'.$this->faculty->id], [], ['audience' => 'campus']] as $wider) {
        saveAudience($this->admin, $event->refresh(), $wider)->assertSessionHasNoErrors();
    }

    expect($event->fresh()->audience_label)->toBe('Warga kampus');
});

it('does not limit an event for all students once someone registered', function () {
    $event = studentEvent();
    Registration::factory()->for($event)->create(['status' => 'waitlisted']);

    saveAudience($this->admin, $event, ['target' => 'faculty-'.$this->faculty->id, 'target_batch_year' => '2024'])
        ->assertSessionHasErrors(['target_faculty_id', 'target_batch_year']);
});

it('submits the audience and its limits as one change', function () {
    $event = studentEvent(['target_batch_year' => 2023]);

    saveAudience($this->organizer, $event, ['target' => 'program-'.$this->program->id, 'target_batch_year' => '2023'])->assertSessionHas('success', 'Perubahan diajukan.');

    $submission = EventSubmission::sole();
    expect(array_keys($submission->changes))->toEqualCanonicalizing(Event::AUDIENCE_FIELDS)
        ->and(EventChange::lines($submission->changes))->toBe(['Terbuka untuk: Mahasiswa angkatan 2023 → Mahasiswa Informatika angkatan 2023'])
        ->and(EventChange::forApi($submission->changes))->toBe([
            'audience' => ['old' => 'students', 'new' => 'students'],
            'audience_label' => ['old' => 'Mahasiswa angkatan 2023', 'new' => 'Mahasiswa Informatika angkatan 2023'],
        ]);

    $this->actingAs($this->admin)
        ->post(route('admin.event-submissions.approve', $event), ['submissions' => [$submission->id => $submission->version()]])
        ->assertSessionHas('success');

    expect($event->fresh()->audience_label)->toBe('Mahasiswa Informatika angkatan 2023');
});

it('replaces the whole audience of an older submission', function () {
    $event = studentEvent();
    saveAudience($this->organizer, $event, ['target' => 'program-'.$this->program->id, 'quota' => 90]);
    $older = EventSubmission::sole();

    saveAudience($this->organizer, $event, ['target_batch_year' => '2024']);

    expect(array_keys($older->fresh()->changes))->toBe(['quota'])
        ->and(EventChange::lines(EventSubmission::latest('id')->first()->changes))->toBe(['Terbuka untuk: Mahasiswa → Mahasiswa angkatan 2024']);

    saveAudience($this->admin, $event, ['target_batch_year' => '2022']);

    expect(EventSubmission::latest('id')->first()->status)->toBe('superseded');
    Notification::assertSentTo($this->organizer, EventSubmissionOvertaken::class, fn (EventSubmissionOvertaken $notification): bool => $notification->byAdmin && $notification->fields === ['Terbuka untuk']);
});
