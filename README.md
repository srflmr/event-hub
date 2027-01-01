# Event Hub

Event Hub is a web app for managing campus events at Dummy University, a fictional campus. Students, staff and the public find events and register online. Campus units publish and run their events, record attendance and read reviews. Student affairs staff manage the whole platform.

## Features

Core features:

- Accounts for three roles: admin, organizer and participant. Participant type (student, staff or public) follows the verified email domain. Organizers can add participants as team members who help run their events.
- Email verification, CAPTCHA on sign-up, and password reset.
- Event management with poster upload, categories, audience settings, cancellation and deletion rules, and admin approval.
- Public event list with search, filters, sorting and pagination.
- Event registration with a quota, an optional waitlist and a schedule clash check.
- Attendance by code, recorded by the organizer (including people without a registration), or submitted late with proof.
- Reviews, with the name of the reviewer or anonymous, and a summary per event.
- In-app and email notifications, including automatic event reminders.
- Audit log of changes made by admins and event managers.
- REST API secured with Laravel Sanctum tokens.

Additional features:

- Admins can deactivate an account and activate it again, without deleting its data.
- Events for students can be limited to one faculty or study program, and to one batch year. The data comes from the profile, which students fill in themselves.
- Event managers can download the registered participants as CSV, with their attendance. The file opens in Excel with Indonesian settings.

The account menu and the confirmation dialogs use Bootstrap, so logging out, cancelling and deleting need JavaScript in the browser.

## Tech stack

| Layer | Technology |
| --- | --- |
| Framework | Laravel 13 (`laravel/framework` 13.46.0 or newer) |
| Language | PHP 8.5 |
| Database | MySQL 9.7 LTS (Docker or native) |
| Frontend | Blade, CSS, JavaScript, Bootstrap 5.3.9, Bootstrap Icons 1.13.2 |
| API authentication | Laravel Sanctum |
| Testing | Pest |

## Getting started

```bash
composer install
cp .env.example .env && php artisan key:generate
# set DB_PASSWORD (and DB_ROOT_PASSWORD for Docker) in .env
docker compose up -d          # or a native MySQL, see SETUP.md
php artisan migrate --seed
php artisan serve
php artisan queue:work --tries=3 --backoff=10   # in a second terminal; sends emails
php artisan schedule:work     # in a third terminal; runs scheduled tasks
```

Full instructions for Docker and native MySQL on Linux, WSL, Windows and macOS are in **[SETUP.md](SETUP.md)**.

## REST API

The API is at `/api/v1` and answers in JSON.

| Part | Endpoints | Token scope |
| --- | --- | --- |
| Public | `GET /events`, `GET /events/{id}` | none |
| Participant | `GET /registrations`; `POST` and `DELETE /events/{id}/registration` and `/events/{id}/waitlist`; `POST`, `PUT` and `DELETE /events/{id}/review` | Peserta |
| Organizer | `GET` and `POST /manage/events`; `GET` and `PUT /manage/events/{id}`; `POST /manage/events/{id}/submissions`, `/attendance-code`, `/attendance` and `/registrations/{id}/attendance`; `GET /manage/events/{id}/registrations` and `/reviews` | Pengelola |
| Admin | `GET /admin/event-submissions` and `/admin/event-submissions/{id}`; `POST /admin/event-submissions/{id}/approve` and `/reject`; `GET /admin/events`, `/admin/events/{id}` and `/admin/events/{id}/reviews`; `DELETE /admin/events/{id}/reviews/{id}` | Admin |

Create a token on the page Token API in the account menu and send it as `Authorization: Bearer <token>`. Each token can send 60 requests to read and 20 requests to change data per minute. Without a token the limits count per IP address.

A change of a published event gives status 202, because it waits for an admin. To approve a submission, an admin sends back the `version` from `GET /admin/event-submissions/{id}`. When the submission changed in the meantime, the answer is 409 and nothing is approved.

A poster, and the faculty, study program and batch year of an event for students, can only be set on the website. `audience_label` shows these limits.

An error has a message in Indonesian and a stable `code`, such as `{"message": "Kuota kegiatan sudah penuh.", "code": "full"}`.

To try it in Postman, import `postman/API-postman-collection.json` and set the collection variables `base_url`, `participant_token`, `manager_token` and `admin_token`. Never commit a token.

## Demo accounts

`php artisan migrate --seed` creates these accounts. They all use the password `EventHubDemo2026!`.

| Email | Role |
| --- | --- |
| `admin@dummyuniversity.ac.id` | Admin |
| `hmif@dummyuniversity.ac.id` | Organizer (Himpunan Mahasiswa Informatika) |
| `bem@dummyuniversity.ac.id` | Organizer (Badan Eksekutif Mahasiswa) |
| `karier@dummyuniversity.ac.id` | Organizer (Pusat Karier) |
| `budi.santoso@student.dummyuniversity.ac.id` | Participant, student, Informatika 2024 |
| `siti.rahma@student.dummyuniversity.ac.id` | Participant, student, Sistem Informasi 2023, invited to a team |
| `agus.wijaya@student.dummyuniversity.ac.id` | Participant, student, Manajemen 2025 |
| `nadia.putri@student.dummyuniversity.ac.id` | Participant, student, Desain Komunikasi Visual 2024 |
| `rina.wulandari@dummyuniversity.ac.id` | Participant, staff, team member of two organizers |
| `andi.pratama@example.com` | Participant, public |
| `maya.kusuma@example.net` | Participant, public, deactivated |
| `dewi.anggraini@example.com` | Participant, public, email not verified |

The account of UKM Fotografi (`ukm.fotografi@dummyuniversity.ac.id`) has no password yet, so Kelola akun shows "Belum membuat kata sandi".

All dates count from the moment of seeding. Seed again shortly before a demo.

The demo data has one event in progress, Workshop Docker untuk Pemula by Himpunan Mahasiswa Informatika, from one hour before seeding until three hours after it. Budi Santoso is registered but not yet recorded as present, so he can enter the attendance code shown to the organizer in the Kehadiran tab. Agus Wijaya is registered too, so the organizer can record him under Catat kehadiran. Hartono came without registering and has no account. Run `php artisan migrate:fresh --seed` again to reset it.

Agus Wijaya also came to Kompetisi Desain Poster by the same organizer without registering. He sees it in the Riwayat tab and can review it. Budi Santoso already reviewed this event and can still change or delete his review. The review period of Workshop Public Speaking has ended, so Admin Kemahasiswaan can delete its reviews. One of them is anonymous.

Budi Santoso was not recorded at Bincang Alumni: Karier di Bidang Teknologi by Pusat Karier, which finished the day before seeding. He can submit late attendance until the end of the day of seeding. Siti Rahma did so for Kompetisi Desain Poster, and Himpunan Mahasiswa Informatika can decide in the Kehadiran susulan tab. Himpunan Mahasiswa Informatika approved the late attendance of Agus Wijaya for Seminar Keamanan Siber, and Badan Eksekutif Mahasiswa rejected that of Nadia Putri for Workshop Public Speaking.

Four submissions wait for Admin Kemahasiswaan on the Pengajuan kegiatan page: a new event, two changes to Kelas Git untuk Pemula and a cancellation. Pentas Seni Mahasiswa by Badan Eksekutif Mahasiswa was rejected and can be submitted again. The tab Pengajuan shows a withdrawn submission for Seminar Karier: Siap Kerja di Era Digital, one that a newer one replaced for Kelas Git untuk Pemula, and one that ended without an answer for Seminar Keamanan Siber.

Workshop Laravel untuk Pemula by Himpunan Mahasiswa Informatika is full and has an open waitlist with Nadia Putri in it. When Budi Santoso, Siti Rahma or Agus Wijaya cancels, or Admin Kemahasiswaan deactivates one of them, she gets the seat. Workshop UI/UX dengan Figma is full and has no waitlist.

Lomba Karya Tulis Ilmiah is only for students of Fakultas Ekonomi dan Bisnis, so only Agus Wijaya can register. Kompetisi Pemrograman Angkatan 2024 is only for students of Informatika from 2024, so only Budi Santoso can register.

Budi Santoso, Siti Rahma, Himpunan Mahasiswa Informatika and Admin Kemahasiswaan have unread notifications. New notifications arrive in the app and by email only while the queue worker runs.

These accounts are for local demos only. Never create them on a server that others can reach.

## Testing

```bash
php artisan test
```

Tests run against a separate `event_hub_testing` database, so development data is never touched.

## Contributing

Branches, commit messages and pull requests are described in **[CONTRIBUTING.md](CONTRIBUTING.md)**.

## AI assistance

The team uses AI assistants during this project. Claude, Anthropic's AI assistant, was used through the Claude app and Claude Code. Members may also use other assistants. AI was used for:

- **Brainstorming:** options for features, data design, page layout and security controls, with their trade-offs.
- **Research:** reading Laravel, Bootstrap and MySQL documentation, plus security guidance such as OWASP, to check decisions against sources.
- **Planning:** the requirements document, the database diagram, the page wireframes and the initial repository setup.
- **Implementation:** drafting code, views, tests and documentation.
- **Testing and review:** running tests and reviewing changes before a pull request.
- **Git operations:** creating branches, commits and pull requests after the member approved the change.

The team members make the decisions, review every change, test the app in the browser and merge their own pull requests. Passwords, API keys and other secrets are never shared with an AI assistant. Every assistant follows the rules in [AGENTS.md](AGENTS.md), which Claude Code loads through [CLAUDE.md](CLAUDE.md).

## Project context

Event Hub is a group project for the Web Development course in the Informatics program at Universitas Ciputra. Team members:

- Isrofil Amar
- Julio Daniel Slat
- Hezekiah Austin Sunanto
- Mark Tyrell Christopher William
