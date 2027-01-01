# Event Hub: rules for AI coding assistants

Event Hub is a Laravel 13 web app for managing campus events at a fictional campus,
Dummy University. It is a team project. These rules apply to every AI assistant
used in this repository (Claude Code, Codex, Cursor, Copilot, Gemini and others).
The person running the assistant is responsible for every change it makes.

## Before you change anything

- Read `README.md`, `SETUP.md` and `CONTRIBUTING.md` first.
- Do not install, update or remove Composer packages, and do not run installers
  such as `boost:install`, without the developer's explicit approval.
- CSS and JavaScript are plain files in `public/`, and Bootstrap is loaded
  from a CDN with SRI hashes.
- Work only inside the feature area the developer names. Ask before touching
  files that belong to another member's area.
- Ask when a requirement is unclear instead of guessing.

## Stack

| Part | Version |
| --- | --- |
| PHP | 8.5 |
| Laravel | 13 (`laravel/framework` 13.46.0 or newer) |
| Database | MySQL 9.7 LTS, test database `<DB_DATABASE>_testing` |
| Frontend | Blade, Bootstrap 5.3.9, Bootstrap Icons 1.13.2 |
| API auth | Laravel Sanctum |
| Tests | Pest |
| CI | GitHub Actions: `tests.yml` (Composer validation, Pint, tests, `composer audit`) and `dependency-review.yml` (blocks new dependencies with known vulnerabilities); actions pinned to commit SHAs and updated by Dependabot |

## Code conventions

Follow the patterns taught in the course modules. Prefer Laravel's built-in
features over new packages.

- **Routes and controllers:** named routes, one controller per resource with
  `index`, `create`, `store`, `show`, `edit`, `update`, `destroy`.
- **Authentication:** Laravel core features in a manual `AuthController`
  (`Auth::attempt`, session regeneration, `MustVerifyEmail`). No Breeze, Fortify
  or other starter kit.
- **Authorization:** one Policy per model, checked with `Gate::authorize()` in
  controllers and `@can` in Blade. Admin rights are written explicitly in each
  Policy method, not through `Gate::before`. Ask `User::managesEvent()` whether
  a user manages an event, never the role or `organizer_id` alone.
- **Validation:** a FormRequest for large forms or forms shared by web and API,
  `$request->validate()` for small forms. Use only validated data.
- **Models:** `#[Fillable([...])]` allowlists. Never use `$guarded = []` with
  `$request->all()`.
- **Queries:** use Eloquent or the query builder with parameter binding. Never
  put user input in column names; map sort options to columns with `match`.
  Use raw expressions only with bindings.
- **Load:** eager load with `with()` and count with `withCount()`; paginate lists.
  Cache only reference lists (faculties, study programs) and the navbar unread
  notification count. `CACHE_STORE=file`; sessions stay on `database`.
- **Dates:** format dates in one place (model accessor or helper) with Carbon
  `translatedFormat()`. Detail pages, forms and email: `Rabu, 16 Desember 2026`;
  cards, tables and notifications: `16 Des 2026`. Date and time are separate;
  on one line they are joined by a space, never "pukul" or a comma:
  `Selasa, 15 Desember 2026 23.59 WIB`. Time uses a dot; ranges use an en dash
  with no spaces: `13.00–16.00 WIB`. Tables show the date and the time on two
  lines. Wrap dates in `<time datetime="...">`.
- **Forms:** radios for 2–5 options, a select for longer fixed lists
  (batch year: current year back 7 years; review period: 2–31 days, default 7).
  Normalize input in `prepareForValidation()`: trim, lowercase email, uppercase
  attendance code, contact phone to +62 (Indonesian mobile only). Every
  `maxlength` in Blade matches the `max` rule. Field names in error messages come
  from `attributes()` in Indonesian.
- **Sizes:** write sizes in `rem` so the layout scales with the root font size
  (16px up to 1440px wide, rising to 18px at 1920px and wider). Use `px` only
  for borders, radii, outlines and media queries.
- **Business rules for registration and the waitlist** live in one service
  class used by both the web and API controllers, `RegistrationService`. It also
  sets the waitlist of an approved event, which needs no submission. Give a free
  seat with `fillSeats()` while the event is locked.
- **Attendance rules** live in `AttendanceService`. Managers record and cancel
  attendance from one hour before the start until the review period ends
  (`Event::attendanceEditable()`). An attendance belongs to an event and a
  person, not to a registration. A review also belongs to an attendance.
  Registered participants can submit late attendance once, until the end of the
  day after the event (`Event::lateAttendanceOpen()`). Managers decide in the
  same period as other attendance, and undecided submissions then expire.
- **Review rules** live in `ReviewService`, which only the reviewer uses. The name
  of a reviewer is shown unless `is_anonymous` is set. Never load or show who
  wrote an anonymous review.
- **Notifications:** queued classes in `app/Notifications` for email and the app.
  `toArray()` gives `message`, which equals the email subject, and `event_id` when
  the notification is about an event. When a notification opens another page than
  the event page, add it to `NotificationLink`. Escape user text in emails with
  `MarkdownText::escape()`. A class that holds an `Event` has
  `#[DeleteWhenMissingModels]`, so a deleted event does not end in `failed_jobs`.
- **Reminders** live in `ReminderService`, which the scheduler runs every minute.
  Each reminder is marked in its own column in the same transaction, so it is sent
  once. A new start time clears the marks on the registrations. `shouldSend()`
  checks again when the queue sends it, because the event may have changed.
- **API tokens** are made and revoked on the page Token API. `User::tokenScopes()`
  and `User::tokenLifetimes()` list what an account may choose. A scope only
  limits a token, so every request still needs a policy check. A new password
  revokes all tokens.
- **Audience:** `audience` and the `target_*` columns (`Event::AUDIENCE_FIELDS`) are
  one field for users, "Terbuka untuk". A submission always holds all of them or
  none, and only students can have limits. Show `audience_label` and check with
  `User::isEligibleFor()` or `User::eligibleFor()`, which must give the same answer.
- **Deactivated accounts** have `deactivated_at`. Only `AccountService` sets it. It
  withdraws registrations with `RegistrationService::withdraw()`.
  `EnsureAccountIsActive` ends their sessions, and `SkipInactiveAccounts` stops
  every notification to them, so classes that notify users need no check.
- **REST API** (`routes/api.php`, `Api\V1` controllers): thin controllers that use
  the same services, policies and FormRequests as the website. `ApiError` turns
  exceptions into `message` and `code`, so controllers do not catch refusals. A
  new reason of a refusal gets its status there. Answer with an API Resource that
  lists each field. Protect a route with `auth:sanctum` and
  `EnsureTokenScope:<scope>`, never with `tokenCan()`, because a token with the
  ability `*` passes that. Public and participant routes hide events without
  approval with `EnsureEventIsPublished`. Manager routes answer 404 for an event of
  another organizer with `EnsureManagesEvent`. An action that the state of the event
  does not allow gives `ApiError::notPossibleNow()`. Add every endpoint to
  `postman/API-postman-collection.json` and the table in README.md.
- **Event submissions:** organizers and team members submit new events, and
  changes, cancellations and deletions of published events, through
  `EventSubmissionService`. Admins apply them directly. `EventService` applies a
  change, whoever made it. Never change the form fields, approval or
  cancellation of an event outside these two classes. The waitlist setting is
  the exception above.
- **Audit log:** record every action of an admin or organizer that changes data
  with `AuditLogService`, inside the transaction of the action. Action names are
  `<subject>.<verb in the past tense>`, such as `event.cancelled`. Never log
  passwords, attendance codes, review text or who wrote a review.
- **Blade:** escape output with `{{ }}`. Use `{!! !!}` only for trusted HTML.
- **Language:** the user interface is in Indonesian. Code, comments, commit
  messages and repository documentation are in English. Comments are in
  standard, concise English and explain why, not what the code already shows.
- **Time:** the app timezone is `Asia/Jakarta`.

## Naming

Names in code are in English. Indonesian appears only in text shown to users.
Screen names such as Kelola kegiatan or Kehadiran may appear as proper names in
comments and test names.

| Kind | Pattern | Example |
| --- | --- | --- |
| PHP classes (models, controllers, policies, services, exceptions) | PascalCase | `RegistrationService`, `AttendanceRefused` |
| PHP methods and variables | camelCase | `actionFor()`, `$seatsLeft` |
| Tables, columns, model attributes, enum values | snake_case | `attended_at`, `waitlisted` |
| Route names | Parts separated by dots, words by hyphens | `manage.events.attendance-code` |
| URLs | kebab-case | `/events/{event}/attendance` |
| View files and Blade components | kebab-case | `cancel-modal.blade.php`, `x-status-label` |
| CSS classes | `eh-` prefix, kebab-case | `eh-ticket`, `eh-status-success` |
| CSS design tokens | `--eh-` prefix, kebab-case, same names as the Figma variables | `--eh-accent-rating` |
| Tone values | The suffix of the matching modifier class | `success`, `neutral` |
| Test names | Plain English sentences | `it('shows the Kehadiran tab')` |

## UI rules

Reuse the existing Blade components and `eh-` classes before adding new ones.

- **Widths:** design and check every page at 390px (phone), 768px (tablet) and
  1280px (desktop). Landscape tablets (992px and wider) use the desktop layout.
  Nothing may cause horizontal page scrolling.
- **Tables:** below 992px each row becomes a card, in one column on phones and
  two columns from 768px. Give every value cell a `data-label`. Title,
  subtitle, row number and action cells may go without one.
- **Event cards:** below 576px Beranda uses the compact card with a small poster
  on the left. The whole card is one link at every width.
- **Submit buttons:** `busy-buttons.js` shows a busy state on `.btn` submit
  buttons (not `.btn-link`) in POST forms and blocks a second submit. Keep the
  button label the same while it is busy.
- **Unavailable actions:** never show a disabled button. Explain the state with
  `x-status-box`, or leave the action out when it does not apply.
- **Kelola kegiatan:** the header shows only the actions that apply to the event
  and the user. Below 768px the tabs become the Bagian picker, and every action
  except Ubah moves into the Lainnya menu.
- **Batalkan pendaftaran** is only on the event page, not in Kegiatan saya.
- **Long text:** show descriptions and review comments with `x-long-text`, which
  cuts descriptions to 6 lines on phones and 10 lines from 768px, and comments
  to 4 lines.
- **JavaScript:** page content must stay readable without it, and text shows in
  full. Bootstrap menus and confirmation dialogs still need JavaScript.
- **Selects** never open another page on change. A button next to them does, such
  as Buka or Terapkan.
- **Sticky navbar:** link targets rely on `scroll-padding-top` in `style.css`.
  Update it when the navbar height changes.
- **UI text:** one idea per sentence, without system rules the user does not need
  at that moment and without repeating a label, status or column heading. A
  button names its result, and the message after it uses the same words:
  `Simpan perubahan`, then `Perubahan disimpan.`

## Security rules

- Every action that changes data uses POST, PUT, PATCH or DELETE with `@csrf`,
  never GET. The one exception is the signed email verification link, which
  Laravel handles with GET. A download uses GET too, because it only reads. It may
  add an entry to the audit log.
- Add rate limiting (`throttle`) to authentication actions, actions that create
  data on the user's initiative, and actions that send email, such as login,
  sign-up, password reset, verification resend, event registration, attendance
  code, reviews, API token creation and the API.
- Show users a generic error message and log the details with `report($e)`.
- Uploaded images: `image|mimes:jpg,jpeg,png,webp|max:2048`, stored with
  `store()` so the file name is random. Late-attendance proof goes to the
  private disk and is served through a controller with a Policy check.
- Group `orWhere` conditions inside a closure. Sort only by allowlisted columns.
- Validate enum and foreign-key values with an allowlist (`Rule::in`, `exists`).
  Optional fields need `nullable`.
- Do not strip HTML from input; escape on output. Show multi-line text with
  `{!! nl2br(e($text)) !!}`.
- In CSV exports, prefix any cell that starts with `=`, `+`, `-`, `@`, tab or
  carriage return with a single quote.
- Never read, print, commit or paste `.env`, passwords, API keys or tokens.

## Database

- Table and column names are English, plural snake_case tables.
- The migrations must match the ERD exactly. A pull request that changes a
  migration must say so in its description, so the ERD can be updated.
- Once a migration is merged into `main`, do not edit it. Add a new migration.
- Every table gets a factory. Add its sample data to the seeder together with the
  feature that uses the table.

## Tests

- Write Pest tests for every feature: the success case, failure cases,
  validation errors, and forbidden access (403).
- Every feature, including finished ones, also gets unit tests in `tests/Unit`
  for its pure logic: code that runs without HTTP, the database or the Laravel
  app. Name each file `<Subject>UnitTest.php` and write the tests with `it()`
  and `expect()`, as in the course module. A feature without pure logic, such
  as a page that only returns a view, needs no unit test; say so in the pull
  request.
- Tests run against the MySQL test database configured in `phpunit.xml`, never
  against the development database.
- Use `Mail::fake()` and `Notification::fake()` for mail and notifications.

## Git

- Never commit directly to `main`. Branch from an up-to-date `main` as
  `<prefix>/<short-name>`, with the prefixes listed in CONTRIBUTING.md.
- Commit messages: `<type>: <summary>`, for example
  `feat: add event registration service`. Types: `feat`, `fix`, `docs`,
  `test`, `refactor`, `chore`. English, imperative mood, 72 characters or less,
  no period at the end, one logical change per commit.
- Run `php artisan test` and `composer audit` before opening a pull request.
  GitHub Actions runs the same checks on every pull request; merge only when
  all checks pass. Workflows use no secrets and never the `pull_request_target`
  trigger.

## UI labels

| UI label (Indonesian) | Code name |
| --- | --- |
| Batas pendaftaran | `registration_closes_at` |
| Bentuk kegiatan: Onsite / Online / Hybrid | `format`: `offline` / `online` / `hybrid` |
| Terbuka untuk: Umum / Warga kampus / Dosen/Staf / Mahasiswa | `audience`: `public` / `campus` / `staff` / `students` |
| Masa ulasan; Ulasan dibuka / Ulasan ditutup | `review_period_days`; opens at `ends_at`, closes at 23:59:59 on day `review_period_days` after the day the event ends |
| Ikut antrean / Tinggalkan antrean | join / leave the waitlist |
| Kehadiran susulan; Ajukan kehadiran susulan | late attendance (`late_attendance_submissions`) |
| Hadir tanpa pendaftaran; Tanpa pendaftaran | walk-in attendance (`attendances` without a registration) |
| Menunggu keputusan / Disetujui / Ditolak / Tidak diproses | status of a late attendance submission: `pending` / `approved` / `rejected` / `expired` |
| Catat kehadiran / Batalkan kehadiran | record / cancel attendance |
| Cara tercatat: Kode hadir / Dicatat pengelola / Susulan disetujui | `attendances.source`: `code` / `manual` / `late_submission` |
| Kirim kode; Buat kode baru | submit / regenerate attendance code |
| Kegiatan saya | participant registrations page |
| Kegiatan yang dikelola | event list of an organizer, also for its active team members |
| Pengingat | `reminders:send`; `reminded_24h_at`, `reminded_1h_at`, `late_attendance_reminder_sent_at` |
| Notifikasi; Belum dibaca; Tandai semua sudah dibaca | `notifications`; `read_at` is empty; `notifications.read-all` |
| Cakupan: Peserta / Pengelola / Admin | the ability of an API token: `participant` / `manager` / `admin` |
| Cabut token | revoke an API token (`api-tokens.destroy`) |
| Anggota tim | `team_members` (`organizer_id`, `member_id`) |
| Diundang / Aktif | `accepted_at` is empty / filled |
| Terima undangan / Tolak undangan / Batalkan undangan / Keluarkan | accept / decline / cancel an invitation / remove a member |
| Pengajuan kegiatan: Kegiatan baru / Perubahan / Pembatalan / Penghapusan | `event_submissions.type`: `create` / `update` / `cancel` / `delete` |
| Menunggu persetujuan / Disetujui / Ditolak / Ditarik / Tidak diproses | `event_submissions.status`: `pending` / `approved` / `rejected` / `withdrawn` / `expired` or `superseded` |
| Tarik pengajuan | withdraw a submission |
| Buat akun; Buat akun peserta | sign-up |
| Peran | role |
| Belum membuat kata sandi | account waiting for its first password |
| Hapus filter | clear filters |
| Kembali | leave a form without saving |

Use these labels exactly. Do not use: tutup pendaftaran, absen terlambat,
sasaran, tatap muka, hadir tanpa daftar, tanda hadir, masuk antrean, keluar antrean, Role.

## Terms used in this project

| Term | Meaning |
| --- | --- |
| Participant (peserta) | A user who signed up and verified their email |
| Organizer (penyelenggara) | A campus unit account created by an admin |
| Registered participant | A participant whose event registration was accepted, not waitlisted |
| Event organizer | The organizer account an event belongs to |
| Team member (Anggota tim) | A participant who accepted an organizer's invitation. Manages its events like the organizer, except the team itself, and keeps every right of a participant |
| Event manager (pengelola kegiatan) | The event organizer, its active team members, and admins |
| Core features | Required features listed in the SRS |
| Development features | Optional features: account deactivation, detailed audience, CSV export |
