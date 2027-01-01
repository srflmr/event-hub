<?php

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Registration;
use App\Models\StudyProgram;
use App\Models\TeamMember;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo('2027-01-05 09:00:00');
    $this->organizer = User::factory()->organizer()->create();
    $this->event = Event::factory()->for($this->organizer, 'organizer')->create(['title' => 'Seminar Karier: Siap Kerja']);
});

/**
 * Register a user at the given time.
 */
function registeredForExport(User $user, string $at, string $status = 'registered'): Registration
{
    return Registration::factory()->for(test()->event)->for($user)->create(['created_at' => $at, 'status' => $status]);
}

/**
 * Read the rows of a downloaded file, without the byte order mark.
 *
 * @return list<list<string>>
 */
function exportedRows(TestResponse $response): array
{
    $lines = explode("\r\n", rtrim(substr($response->streamedContent(), 3), "\r\n"));

    return array_map(fn (string $line): array => str_getcsv($line, ';', escape: ''), $lines);
}

it('downloads every registered participant with attendance, without the waitlist', function () {
    $program = StudyProgram::factory()->create(['name' => 'Informatika']);
    $student = User::factory()->student()->create(['name' => 'Budi; Santoso "B"', 'email' => 'budi@student.dummyuniversity.ac.id', 'nim' => '0706012510001', 'study_program_id' => $program->id, 'batch_year' => 2023]);
    $staff = User::factory()->staff()->create(['name' => 'Rina Wulandari', 'email' => 'rina@dummyuniversity.ac.id', 'work_unit' => 'Biro Akademik']);
    $public = User::factory()->publicParticipant()->create(['name' => 'Ándi Pratama', 'email' => 'andi@example.com', 'institution' => 'SMA Negeri 5']);
    registeredForExport($staff, '2027-01-02 10:30:00');
    registeredForExport($student, '2027-01-01 08:05:00');
    registeredForExport($public, '2027-01-03 23:59:00');
    registeredForExport(User::factory()->create(), '2027-01-01 07:00:00', 'waitlisted');
    Registration::factory()->create();
    Attendance::factory()->create(['event_id' => $this->event->id, 'user_id' => $staff->id]);

    $response = $this->actingAs($this->organizer)
        ->get(route('manage.events.registrations.export', $this->event))
        ->assertOk()
        ->assertDownload('pendaftar-seminar-karier-siap-kerja-2027-01-05.csv')
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

    expect($response->streamedContent())->toStartWith("\u{FEFF}Nama;Email;")
        ->and(exportedRows($response))->toBe([
            ['Nama', 'Email', 'Jenis peserta', 'NIM', 'Program studi', 'Angkatan', 'Unit kerja atau instansi', 'Terdaftar pada', 'Kehadiran'],
            ['Budi; Santoso "B"', 'budi@student.dummyuniversity.ac.id', 'Mahasiswa', '="0706012510001"', 'Informatika', '2023', '', '2027-01-01 08:05', 'Belum tercatat'],
            ['Rina Wulandari', 'rina@dummyuniversity.ac.id', 'Dosen/Staf', '', '', '', 'Biro Akademik', '2027-01-02 10:30', 'Hadir'],
            ['Ándi Pratama', 'andi@example.com', 'Umum', '', '', '', 'SMA Negeri 5', '2027-01-03 23:59', 'Belum tercatat'],
        ]);
});

it('keeps a spreadsheet from running text as a formula', function (string $name) {
    registeredForExport(User::factory()->publicParticipant()->create(['name' => $name]), '2027-01-02 10:30:00');

    $response = $this->actingAs($this->organizer)->get(route('manage.events.registrations.export', $this->event));

    expect(exportedRows($response)[1][0])->toBe("'".$name);
})->with(['=HYPERLINK("https://example.com")', '+1+1', '-1+1', '@SUM(1)', "\t=1+1"]);

it('writes only digits as a NIM formula', function () {
    registeredForExport(User::factory()->student()->create(['nim' => '1"&CMD()&"']), '2027-01-02 10:30:00');
    registeredForExport(User::factory()->student()->create(['nim' => '=1+1']), '2027-01-02 10:31:00');

    $rows = exportedRows($this->actingAs($this->organizer)->get(route('manage.events.registrations.export', $this->event)));

    expect(array_column($rows, 3))->toBe(['NIM', '1"&CMD()&"', "'=1+1"]);
});

it('records who downloaded the file and how many rows, but no names', function () {
    registeredForExport(User::factory()->create(), '2027-01-02 10:30:00');

    $this->actingAs($this->organizer)->get(route('manage.events.registrations.export', $this->event));

    $log = AuditLog::sole();
    expect($log->action)->toBe('event.registrants_exported')
        ->and($log->actor_id)->toBe($this->organizer->id)
        ->and($log->subject_id)->toBe($this->event->id)
        ->and($log->details)->toBe(['rows' => 1]);
});

it('is only for the managers of the event', function () {
    $url = route('manage.events.registrations.export', $this->event);
    $this->get($url)->assertRedirect(route('login'));

    $member = TeamMember::factory()->accepted()->create(['organizer_id' => $this->organizer->id])->member;
    $this->actingAs($member)->get($url)->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
    $this->actingAs(User::factory()->organizer()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->student()->create())->get($url)->assertForbidden();

    expect(AuditLog::count())->toBe(2);
});

it('offers the download only when someone is registered', function () {
    $url = route('manage.events.registrations.export', $this->event);
    registeredForExport(User::factory()->create(), '2027-01-02 10:30:00', 'waitlisted');

    $this->actingAs($this->organizer)->get(route('manage.events.registrations', $this->event))->assertDontSee($url);

    registeredForExport(User::factory()->create(), '2027-01-02 10:30:00');
    $this->get(route('manage.events.registrations', $this->event))
        ->assertSee($url)
        ->assertSee('Unduh CSV')
        ->assertSee('Berisi semua peserta terdaftar, tanpa antrean.');
});
