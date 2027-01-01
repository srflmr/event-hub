<?php

namespace Database\Seeders;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\Faculty;
use App\Models\LateAttendanceSubmission;
use App\Models\Registration;
use App\Models\Review;
use App\Models\StudyProgram;
use App\Models\TeamMember;
use App\Models\User;
use App\Notifications\EventChanged;
use App\Notifications\EventPublished;
use App\Notifications\EventSubmitted;
use App\Notifications\LateAttendanceSubmitted;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\ReviewReceived;
use App\Notifications\TeamInvitationReceived;
use App\Services\AuditLogService;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    /**
     * Shared password of every demo account.
     */
    private const PASSWORD = 'EventHubDemo2026!';

    /**
     * The account that decides on the submissions.
     */
    private User $admin;

    /**
     * Seed demo accounts, teams, events, submissions, registrations, late attendance, reviews, notifications and an API token.
     *
     * Every event falls on a different day, so no participant has two
     * registrations whose event times overlap. The one exception overlaps
     * another event on purpose and has no registrations. One event is in
     * progress for three hours after seeding.
     */
    public function run(): void
    {
        $password = Hash::make(self::PASSWORD);
        $joinedAt = now()->subDays(90);
        $account = fn (array $attributes) => [
            'password' => $password,
            'email_verified_at' => $joinedAt,
            'created_at' => $joinedAt,
            'updated_at' => $joinedAt,
            ...$attributes,
        ];
        $programs = StudyProgram::pluck('id', 'name');

        $this->admin = User::factory()->admin()->create($account([
            'name' => 'Admin Kemahasiswaan',
            'email' => 'admin@dummyuniversity.ac.id',
        ]));

        $hmif = User::factory()->organizer()->create($account([
            'name' => 'Himpunan Mahasiswa Informatika',
            'email' => 'hmif@dummyuniversity.ac.id',
        ]));
        $bem = User::factory()->organizer()->create($account([
            'name' => 'Badan Eksekutif Mahasiswa',
            'email' => 'bem@dummyuniversity.ac.id',
        ]));
        $career = User::factory()->organizer()->create($account([
            'name' => 'Pusat Karier',
            'email' => 'karier@dummyuniversity.ac.id',
        ]));

        // Made by the admin but no password set yet, so Kelola akun shows
        // the "Belum membuat kata sandi" status in the demo.
        User::factory()->organizer()->unverified()->create([
            'name' => 'UKM Fotografi',
            'email' => 'ukm.fotografi@dummyuniversity.ac.id',
            'password' => Str::random(64),
        ]);

        $budi = User::factory()->student()->create($account([
            'name' => 'Budi Santoso',
            'email' => 'budi.santoso@student.dummyuniversity.ac.id',
            'nim' => '0706012410001',
            'study_program_id' => $programs['Informatika'],
            'batch_year' => 2024,
        ]));
        $siti = User::factory()->student()->create($account([
            'name' => 'Siti Rahma',
            'email' => 'siti.rahma@student.dummyuniversity.ac.id',
            'nim' => '0706022310014',
            'study_program_id' => $programs['Sistem Informasi'],
            'batch_year' => 2023,
        ]));
        $agus = User::factory()->student()->create($account([
            'name' => 'Agus Wijaya',
            'email' => 'agus.wijaya@student.dummyuniversity.ac.id',
            'nim' => '0206012510022',
            'study_program_id' => $programs['Manajemen'],
            'batch_year' => 2025,
        ]));
        $nadia = User::factory()->student()->create($account([
            'name' => 'Nadia Putri',
            'email' => 'nadia.putri@student.dummyuniversity.ac.id',
            'nim' => '0706032410007',
            'study_program_id' => $programs['Desain Komunikasi Visual'],
            'batch_year' => 2024,
        ]));

        $rina = User::factory()->staff()->create($account([
            'name' => 'Rina Wulandari',
            'email' => 'rina.wulandari@dummyuniversity.ac.id',
            'work_unit' => 'Fakultas Teknologi dan Desain',
        ]));

        $andi = User::factory()->publicParticipant()->create($account([
            'name' => 'Andi Pratama',
            'email' => 'andi.pratama@example.com',
            'institution' => 'SMA Negeri 1 Dummy',
        ]));
        $maya = User::factory()->publicParticipant()->create($account([
            'name' => 'Maya Kusuma',
            'email' => 'maya.kusuma@example.net',
            'institution' => null,
            'deactivated_at' => now()->subHours(2),
        ]));

        User::factory()->publicParticipant()->create($account([
            'name' => 'Dewi Anggraini',
            'email' => 'dewi.anggraini@example.com',
            'institution' => null,
            'email_verified_at' => null,
        ]));

        // Nobody knows the value of this token, so it only fills the list. Make a new one to use the API.
        $budi->createToken('Aplikasi portal kampus', ['participant'], now()->addDays(30));

        // Rina is in two teams, so she can pick the organizer. Siti has an open invitation to answer.
        foreach ([$hmif, $bem] as $days => $organizer) {
            TeamMember::factory()->create([
                'organizer_id' => $organizer->id,
                'member_id' => $rina->id,
                'created_at' => now()->subDays(60 - $days),
                'accepted_at' => now()->subDays(59 - $days),
            ]);
        }

        TeamMember::factory()->create([
            'organizer_id' => $hmif->id,
            'member_id' => $siti->id,
            'created_at' => now()->subDay(),
        ]);

        // Upcoming events.
        $careerSeminar = $this->event($career, 7, 9, 3, [
            'title' => 'Seminar Karier: Siap Kerja di Era Digital',
            'description' => 'Seminar tentang keterampilan yang dicari perusahaan dan cara menyiapkan CV serta wawancara kerja.',
            'category' => 'seminar',
            'format' => 'hybrid',
            'location' => 'Auditorium Utama',
            'online_url' => 'https://meet.example.com/seminar-karier',
            'quota' => 100,
            'audience' => 'public',
        ]);
        $this->register($careerSeminar, [$budi, $rina, $andi]);

        // Maya was registered too, until the admin deactivated the account.
        $this->log($this->admin, 'user.deactivated', $maya, $maya->deactivated_at, [
            'cancelled_event_ids' => [$careerSeminar->id],
            'left_waitlist_event_ids' => [],
        ]);

        // Pusat Karier took this change back before the admin answered.
        $this->submit($careerSeminar, $career, 'update', now()->subDays(5), 'withdrawn', now()->subDays(4), [
            'quota' => ['old' => $careerSeminar->quota, 'new' => 150],
        ]);

        // Overlaps the seminar above, so its participants see the schedule
        // conflict. Nobody is registered, because the app would refuse that.
        $this->event($hmif, 7, 10, 2, [
            'title' => 'Kuliah Umum Kecerdasan Buatan',
            'description' => 'Kuliah umum tentang cara kerja kecerdasan buatan dan penerapannya di kehidupan sehari-hari.',
            'category' => 'seminar',
            'format' => 'offline',
            'location' => 'Gedung Inovasi',
            'quota' => 60,
            'audience' => 'public',
        ]);

        $laravelWorkshop = $this->event($hmif, 10, 13, 3, [
            'title' => 'Workshop Laravel untuk Pemula',
            'description' => 'Praktik langsung membangun aplikasi web sederhana dengan Laravel.',
            'category' => 'workshop',
            'format' => 'offline',
            'location' => 'Laboratorium Komputer 2',
            'quota' => 3,
            'audience' => 'students',
            'requirements' => 'Membawa laptop dengan PHP dan Composer terpasang.',
            'waitlist_status' => 'open',
        ]);
        $this->register($laravelWorkshop, [$budi, $siti, $agus]);

        // The workshop is full. Nadia gets a seat when someone cancels.
        $joinedAt = $this->between(Carbon::parse($laravelWorkshop->registrations()->max('created_at')), now());
        Registration::factory()->for($laravelWorkshop)->for($nadia)->create([
            'status' => 'waitlisted',
            'created_at' => $joinedAt,
            'updated_at' => $joinedAt,
        ]);

        $photoContest = $this->event($bem, 14, 8, 8, [
            'title' => 'Lomba Fotografi Kampus',
            'description' => 'Lomba foto bertema kehidupan kampus untuk mahasiswa dan staf.',
            'category' => 'competition',
            'format' => 'offline',
            'location' => 'Gedung A Lantai 3',
            'quota' => 50,
            'audience' => 'campus',
        ]);
        $this->register($photoContest, [$siti, $nadia]);

        $webinar = $this->event($bem, 5, 19, 2, [
            'title' => 'Webinar Kewirausahaan Mahasiswa',
            'description' => 'Diskusi daring tentang memulai usaha sejak kuliah.',
            'category' => 'seminar',
            'format' => 'online',
            'online_url' => 'https://meet.example.com/webinar-kewirausahaan',
            'quota' => 200,
            'audience' => 'public',
            'cancelled_at' => now()->subDay(),
        ]);
        $this->register($webinar, [$budi, $agus, $andi]);

        // More upcoming events, so Beranda has a second page.
        // Five or fewer seats left.
        $mentalHealth = $this->event($bem, 4, 13, 3, [
            'title' => 'Seminar Kesehatan Mental Mahasiswa',
            'description' => 'Diskusi bersama psikolog kampus tentang mengelola stres selama kuliah.',
            'category' => 'seminar',
            'format' => 'offline',
            'location' => 'Aula Fakultas Ekonomi dan Bisnis',
            'quota' => 7,
            'audience' => 'students',
        ]);
        $this->register($mentalHealth, [$budi, $siti, $agus, $nadia]);

        // Registration has closed, but the event has not started.
        $motherDayPoster = $this->event($bem, 6, 9, 6, [
            'title' => 'Lomba Desain Poster Kampus Hijau',
            'description' => 'Lomba desain poster digital bertema kampus ramah lingkungan. Karya dikirim dan dinilai secara daring.',
            'category' => 'competition',
            'format' => 'online',
            'online_url' => 'https://meet.example.com/lomba-poster-kampus-hijau',
            'quota' => 40,
            'audience' => 'campus',
            'registration_closes_at' => now()->subDay(),
        ]);
        $this->register($motherDayPoster, [$nadia, $rina]);

        $this->event($bem, 9, 7, 8, [
            'title' => 'Bakti Sosial Mahasiswa',
            'description' => 'Kegiatan bersih lingkungan dan pembagian sembako bersama warga sekitar kampus.',
            'category' => 'other',
            'format' => 'offline',
            'location' => 'Balai Warga Kelurahan Sukamaju',
            'quota' => 30,
            'audience' => 'students',
        ]);

        // Full without a waitlist.
        $uiWorkshop = $this->event($hmif, 12, 9, 4, [
            'title' => 'Workshop UI/UX dengan Figma',
            'description' => 'Praktik merancang tampilan aplikasi seluler, dari wireframe sampai prototipe interaktif di Figma.',
            'category' => 'workshop',
            'format' => 'offline',
            'location' => 'Laboratorium Komputer 2',
            'quota' => 4,
            'audience' => 'campus',
            'requirements' => "Membawa laptop.\nSudah membuat akun Figma.",
        ]);
        $this->register($uiWorkshop, [$budi, $siti, $agus, $rina]);

        $bloodDrive = $this->event($bem, 16, 8, 6, [
            'title' => 'Donor Darah Kampus',
            'description' => 'Donor darah bekerja sama dengan Palang Merah Indonesia. Terbuka untuk warga kampus dan masyarakat umum.',
            'category' => 'other',
            'format' => 'offline',
            'location' => 'Lobi Gedung A',
            'quota' => 120,
            'audience' => 'public',
            'requirements' => 'Berusia 17 sampai 60 tahun dan dalam kondisi sehat.',
        ]);

        // Only for one faculty. Of the demo students, only Agus can register.
        $this->event($career, 18, 8, 9, [
            'title' => 'Lomba Karya Tulis Ilmiah',
            'description' => 'Lomba karya tulis ilmiah bertema inovasi untuk pembangunan berkelanjutan. Presentasi final dilakukan secara daring.',
            'category' => 'competition',
            'format' => 'online',
            'online_url' => 'https://meet.example.com/lomba-karya-tulis',
            'quota' => 60,
            'audience' => 'students',
            'target_faculty_id' => Faculty::where('name', 'Fakultas Ekonomi dan Bisnis')->value('id'),
            'requirements' => 'Tim terdiri dari dua sampai tiga mahasiswa aktif.',
        ]);

        $gitClass = $this->event($hmif, 21, 19, 2, [
            'title' => 'Kelas Git untuk Pemula',
            'description' => 'Belajar dasar Git: commit, branch, merge, dan bekerja sama lewat GitHub.',
            'category' => 'workshop',
            'format' => 'online',
            'online_url' => 'https://meet.example.com/kelas-git',
            'quota' => 50,
            'audience' => 'public',
        ]);

        // Only for one study program and one batch year. Of the demo students, only Budi can register.
        $this->event($hmif, 30, 8, 8, [
            'title' => 'Kompetisi Pemrograman Angkatan 2024',
            'description' => 'Kompetisi menyelesaikan soal algoritma secara beregu dalam lima jam.',
            'category' => 'competition',
            'format' => 'offline',
            'location' => 'Laboratorium Komputer 1',
            'quota' => 45,
            'audience' => 'students',
            'target_study_program_id' => $programs['Informatika'],
            'target_batch_year' => 2024,
            'requirements' => 'Tim terdiri dari tiga mahasiswa.',
        ]);

        $this->event($bem, 35, 13, 4, [
            'title' => 'Pelatihan Pertolongan Pertama',
            'description' => 'Pelatihan pertolongan pertama pada kecelakaan ringan dan resusitasi jantung paru.',
            'category' => 'workshop',
            'format' => 'offline',
            'location' => 'Gedung A Lantai 3',
            'quota' => 35,
            'audience' => 'staff',
        ]);

        // The newer title of Rina replaced this one.
        $this->submit($gitClass, $hmif, 'update', now()->subDays(4), 'superseded', now()->subDay(), [
            'title' => ['old' => $gitClass->title, 'new' => 'Kelas Git Dasar'],
        ]);
        // Submissions that wait for the admin: two changes of one event, a cancellation and a new event.
        $this->submit($gitClass, $hmif, 'update', now()->subDays(3), changes: [
            'quota' => ['old' => $gitClass->quota, 'new' => 80],
            'registration_closes_at' => [
                'old' => $gitClass->registration_closes_at->toDateTimeString(),
                'new' => $gitClass->starts_at->copy()->subHours(2)->toDateTimeString(),
            ],
        ]);
        $this->submit($gitClass, $rina, 'update', now()->subDay(), changes: [
            'title' => ['old' => $gitClass->title, 'new' => 'Kelas Git dan GitHub untuk Pemula'],
        ]);
        $this->submit($bloodDrive, $bem, 'cancel', now()->subDays(2));

        $this->event($hmif, 20, 13, 2, [
            'title' => 'Seminar Keamanan Data Pribadi',
            'description' => 'Seminar tentang pelindungan data pribadi di layanan kampus dan kewajiban pengelola data.',
            'category' => 'seminar',
            'format' => 'offline',
            'location' => 'Gedung Inovasi',
            'quota' => 60,
            'audience' => 'campus',
        ], approval: 'pending', submitter: $rina);

        // Rejected, so its organizer can improve it and submit it again.
        $this->event($bem, 28, 18, 4, [
            'title' => 'Pentas Seni Mahasiswa',
            'description' => 'Pertunjukan musik, tari dan teater dari unit kegiatan mahasiswa.',
            'category' => 'other',
            'format' => 'offline',
            'location' => 'Auditorium Utama',
            'quota' => 150,
            'audience' => 'public',
        ], approval: 'rejected');

        // Past events.
        $securitySeminar = $this->event($hmif, -20, 9, 3, [
            'title' => 'Seminar Keamanan Siber',
            'description' => 'Pengenalan ancaman siber yang umum dan cara melindungi akun pribadi.',
            'category' => 'seminar',
            'format' => 'offline',
            'location' => 'Auditorium Utama',
            'quota' => 80,
            'audience' => 'public',
            'attendance_code' => Event::generateAttendanceCode(),
        ]);
        $this->register($securitySeminar, [$budi, $siti, $agus, $rina, $andi, $maya], attended: [$budi, $siti, $rina, $andi], reviewed: [$budi, $rina, $andi], anonymous: [$rina]);

        // Nobody answered this change before the event started.
        $this->submit($securitySeminar, $hmif, 'update', $securitySeminar->starts_at->copy()->subDay(), 'expired', $securitySeminar->starts_at, [
            'location' => ['old' => $securitySeminar->location, 'new' => 'Gedung Inovasi'],
        ]);

        $publicSpeaking = $this->event($bem, -10, 13, 3, [
            'title' => 'Workshop Public Speaking',
            'description' => 'Latihan berbicara di depan umum dengan umpan balik langsung dari pelatih.',
            'category' => 'workshop',
            'format' => 'hybrid',
            'location' => 'Aula Fakultas Ekonomi dan Bisnis',
            'online_url' => 'https://meet.example.com/public-speaking',
            'quota' => 40,
            'audience' => 'campus',
            'attendance_code' => Event::generateAttendanceCode(),
        ]);
        $this->register($publicSpeaking, [$budi, $siti, $agus, $nadia, $rina], attended: [$siti, $agus, $rina], reviewed: [$siti, $agus], anonymous: [$agus]);

        $posterContest = $this->event($hmif, -5, 13, 3, [
            'title' => 'Kompetisi Desain Poster',
            'description' => 'Kompetisi desain poster bertema teknologi untuk mahasiswa.',
            'category' => 'competition',
            'format' => 'offline',
            'location' => 'Gedung A Lantai 3',
            'quota' => 30,
            'audience' => 'students',
            'attendance_code' => Event::generateAttendanceCode(),
        ]);
        $this->register($posterContest, [$budi, $siti, $nadia], attended: [$budi, $nadia], reviewed: [$budi]);
        $this->walkIn($posterContest, $rina, ['user_id' => $agus->id]);

        // Siti waits for an answer on her late attendance. Agus was approved and Nadia was rejected.
        $this->submitLate($posterContest, $siti);
        $this->submitLate($securitySeminar, $agus, approved: true);
        $this->submitLate($publicSpeaking, $nadia, 'Foto tidak menunjukkan lokasi kegiatan.');

        // Finished yesterday, so Budi can submit late attendance until the end of the day of seeding.
        $careerTalk = $this->event($career, -1, 9, 2, [
            'title' => 'Bincang Alumni: Karier di Bidang Teknologi',
            'description' => 'Alumni bercerita tentang pekerjaan pertama mereka di bidang teknologi.',
            'category' => 'other',
            'format' => 'online',
            'online_url' => 'https://meet.example.com/bincang-alumni',
            'quota' => 100,
            'audience' => 'public',
            'attendance_code' => Event::generateAttendanceCode(),
        ]);
        $this->register($careerTalk, [$budi, $agus, $maya], attended: [$agus, $maya]);

        // In progress from one hour before seeding until three hours after it, so the attendance code can be tried by hand.
        $startsAt = now()->subHour()->startOfMinute();
        $dockerWorkshop = $this->event($hmif, 0, 0, 4, [
            'title' => 'Workshop Docker untuk Pemula',
            'description' => 'Pengenalan Docker untuk menjalankan aplikasi web di komputer sendiri: image, container, dan volume.',
            'category' => 'workshop',
            'format' => 'offline',
            'location' => 'Lab Komputer 2, Gedung B',
            'quota' => 40,
            'audience' => 'campus',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(4),
            'registration_closes_at' => $startsAt->copy()->subDay(),
            'attendance_code' => Event::generateAttendanceCode(),
        ]);
        $this->register($dockerWorkshop, [$budi, $siti, $agus], attended: [$siti]);
        $this->walkIn($dockerWorkshop, $rina, ['name' => 'Hartono', 'participant_type' => 'staff', 'institution' => 'Fakultas Teknik']);

        // A few in-app notifications, some of them read. No email is sent for them.
        $this->notify($budi, new RegistrationConfirmed($careerSeminar), now()->subDays(6), read: true);
        $this->notify($budi, new EventChanged($careerSeminar, cancelled: false, fields: ['location']), now()->subDays(2), read: true);
        $this->notify($budi, new EventPublished($gitClass), now()->subHours(20));
        $this->notify($budi, new EventPublished($bloodDrive), now()->subMinutes(40));
        $this->notify($siti, new TeamInvitationReceived($hmif), now()->subDay());
        $this->notify($hmif, new LateAttendanceSubmitted($posterContest, $siti), now()->subDays(3), read: true);
        $this->notify($hmif, new ReviewReceived($posterContest, $budi->name), now()->subHours(3));
        $this->notify($this->admin, new EventSubmitted($bloodDrive->id, $bloodDrive->title, 'cancel', $bem->name), now()->subDays(2));

        // Seeding fires no model events, and the ids are reused after a fresh migration.
        User::pluck('id')->each(fn (int $id) => User::forgetUnreadCount($id));
    }

    /**
     * Store an in-app notification that arrived in the past.
     */
    private function notify(User $user, Notification $notification, Carbon $at, bool $read = false): void
    {
        $user->notifications()->make()->forceFill([
            'id' => (string) Str::uuid(),
            'type' => $notification::class,
            'data' => $notification->toArray($user),
            'read_at' => $read ? $at->copy()->addHour() : null,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();
    }

    /**
     * Create an event with consistent times, and the submission it was created with.
     *
     * @param  array<string, mixed>  $attributes
     * @param  string  $approval  approved, pending or rejected
     */
    private function event(User $organizer, int $daysFromNow, int $startHour, int $hours, array $attributes, string $approval = 'approved', ?User $submitter = null): Event
    {
        $submitter ??= $organizer;
        $startsAt = now()->addDays($daysFromNow)->setTime($startHour, 0);
        // The admin answers a day after the event was created. Events without approval are recent.
        $answeredAt = $approval === 'approved' ? $startsAt->copy()->subDays(30)->min(now()) : now();
        $createdAt = $answeredAt->copy()->subDay();

        $event = Event::factory()->create([
            'organizer_id' => $organizer->id,
            'location' => null,
            'online_url' => null,
            'requirements' => null,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours($hours),
            'registration_closes_at' => $startsAt->copy()->subDay(),
            'contact_name' => 'Sekretariat '.$organizer->name,
            'created_at' => $createdAt,
            'updated_at' => $attributes['cancelled_at'] ?? ($approval === 'approved' ? $answeredAt : $createdAt),
            'approved_at' => $approval === 'approved' ? $answeredAt : null,
            ...$attributes,
        ]);

        $this->log($submitter, 'event.created', $event, $createdAt, ['title' => $event->title]);
        $this->submit($event, $submitter, 'create', $createdAt, $approval, $answeredAt);

        if ($event->cancelled_at !== null) {
            $this->submit($event, $organizer, 'cancel', $event->cancelled_at->copy()->subDay(), 'approved', $event->cancelled_at);
            $this->log($this->admin, 'event.cancelled', $event, $event->cancelled_at, ['title' => $event->title]);
        }

        return $event;
    }

    /**
     * Add a submission of an event, with its answer or end unless it waits.
     *
     * @param  string  $status  pending, approved, rejected, withdrawn, expired or superseded
     * @param  array<string, array{old: mixed, new: mixed}>|null  $changes
     */
    private function submit(Event $event, User $submitter, string $type, Carbon $at, string $status = 'pending', ?Carbon $answeredAt = null, ?array $changes = null): void
    {
        $answered = in_array($status, ['approved', 'rejected'], true);
        $answeredAt = $status === 'pending' ? null : $answeredAt;
        $submission = EventSubmission::factory()->create([
            'event_id' => $event->id,
            'type' => $type,
            'changes' => $changes,
            'status' => $status,
            'admin_note' => $status === 'rejected' ? 'Auditorium Utama sudah dipakai pada tanggal ini. Pilih tempat atau tanggal lain.' : null,
            'submitted_by' => $submitter->id,
            'decided_by' => $answered ? $this->admin->id : null,
            'decided_at' => $answeredAt,
            'created_at' => $at,
            'updated_at' => $answeredAt ?? $at,
        ]);

        $details = ['event_id' => $event->id, 'type' => $type];
        $this->log($submitter, 'event_submission.created', $submission, $at, array_filter([...$details, 'changes' => $changes]));

        // Nobody ends an expired or superseded submission, so it has no entry of its own.
        if ($answered || $status === 'withdrawn') {
            $this->log($answered ? $this->admin : $submitter, 'event_submission.'.$status, $submission, $answeredAt, $details);
        }
    }

    /**
     * Add the audit log entry of an action that happened in the past.
     *
     * @param  array<string, mixed>  $details
     */
    private function log(User $actor, string $action, Event|EventSubmission|Attendance|LateAttendanceSubmission|User $subject, Carbon $at, array $details): void
    {
        AuditLog::factory()->create([
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => AuditLogService::subjectType($subject),
            'subject_id' => $subject->id,
            'details' => $details,
            'created_at' => $at,
        ]);
    }

    /**
     * Register participants, mark attendance and add reviews.
     *
     * @param  array<int, User>  $participants
     * @param  array<int, User>  $attended
     * @param  array<int, User>  $reviewed
     * @param  array<int, User>  $anonymous  reviewers who hide their name
     */
    private function register(Event $event, array $participants, array $attended = [], array $reviewed = [], array $anonymous = []): void
    {
        $attendedIds = collect($attended)->pluck('id');
        $reviewedIds = collect($reviewed)->pluck('id');
        $closesAt = collect([$event->registration_closes_at, now(), $event->cancelled_at])->filter()->min();

        foreach ($participants as $participant) {
            $createdAt = $this->between($event->approved_at, $closesAt);

            Registration::factory()->create([
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            if (! $attendedIds->contains($participant->id)) {
                continue;
            }

            $attendedAt = $this->between($event->starts_at, $event->ends_at->copy()->min(now()));

            $attendance = Attendance::factory()->create([
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'attended_at' => $attendedAt,
                'created_at' => $attendedAt,
                'updated_at' => $attendedAt,
            ]);

            if ($reviewedIds->contains($participant->id)) {
                $reviewedAt = $this->between($event->review_opens_at, $event->review_closes_at->min(now()));

                Review::factory()->create([
                    'attendance_id' => $attendance->id,
                    'is_anonymous' => collect($anonymous)->contains($participant),
                    'created_at' => $reviewedAt,
                    'updated_at' => $reviewedAt,
                ]);
            }
        }
    }

    /**
     * Add someone who came without registering, recorded by a manager of the event.
     *
     * @param  array<string, mixed>  $person  the user_id of an account, or the name and type of a person without one
     */
    private function walkIn(Event $event, User $recorder, array $person): void
    {
        $attendedAt = $this->between($event->starts_at, $event->ends_at->copy()->min(now()));

        $attendance = Attendance::factory()->create([
            'event_id' => $event->id,
            'user_id' => null,
            'source' => 'manual',
            'recorded_by' => $recorder->id,
            'attended_at' => $attendedAt,
            'created_at' => $attendedAt,
            'updated_at' => $attendedAt,
            ...$person,
        ]);

        $this->log($recorder, 'attendance.created', $attendance, $attendedAt, array_filter([
            'event_id' => $event->id,
            'user_id' => $attendance->user_id,
            'name' => $attendance->name,
            'source' => 'manual',
            'attended_at' => $attendedAt->toDateTimeString(),
        ]));
    }

    /**
     * Add a late attendance submission that waits, or that the organizer approved, or rejected with a note.
     */
    private function submitLate(Event $event, User $participant, ?string $rejection = null, bool $approved = false): void
    {
        $status = match (true) {
            $approved => 'approved',
            $rejection !== null => 'rejected',
            default => 'pending',
        };
        $submittedAt = $this->between($event->ends_at, $event->late_attendance_closes_at);
        $answeredAt = $status === 'pending' ? null : $this->between($submittedAt, $submittedAt->copy()->addDay());

        $submission = LateAttendanceSubmission::factory()->create([
            'registration_id' => $event->registrations()->whereBelongsTo($participant)->sole()->id,
            'proof_path' => $this->proof($event),
            'status' => $status,
            'decision_note' => $rejection,
            'decided_by' => $status === 'pending' ? null : $event->organizer_id,
            'decided_at' => $answeredAt,
            'created_at' => $submittedAt,
            'updated_at' => $answeredAt ?? $submittedAt,
        ]);

        if ($answeredAt !== null) {
            $this->log($event->organizer, 'late_attendance_submission.'.$status, $submission, $answeredAt, [
                'event_id' => $event->id,
                'user_id' => $participant->id,
            ]);
        }

        if ($approved) {
            Attendance::factory()->create([
                'event_id' => $event->id,
                'user_id' => $participant->id,
                'source' => 'late_submission',
                'recorded_by' => $event->organizer_id,
                'attended_at' => $answeredAt,
                'created_at' => $answeredAt,
                'updated_at' => $answeredAt,
            ]);
        }
    }

    /**
     * Draw a plain example image and store it as proof on the private disk.
     */
    private function proof(Event $event): string
    {
        $image = imagecreatetruecolor(640, 360);
        imagefill($image, 0, 0, imagecolorallocate($image, 226, 232, 240));
        imagestring($image, 5, 40, 160, 'Contoh bukti kehadiran', imagecolorallocate($image, 30, 41, 59));

        ob_start();
        imagepng($image);

        // One file per event, so seeding again replaces it.
        $path = 'attendance-proofs/demo-'.Str::slug($event->title).'.png';
        Storage::disk('local')->put($path, ob_get_clean());

        return $path;
    }

    /**
     * Pick a random moment between two times.
     */
    private function between(Carbon $from, Carbon $to): Carbon
    {
        return Carbon::instance(fake()->dateTimeBetween($from, $to));
    }
}
