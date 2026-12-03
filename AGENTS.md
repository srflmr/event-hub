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
| Laravel | 13 (`laravel/framework` 13.44.1 or newer) |
| Database | MySQL 9.7 LTS, test database `<DB_DATABASE>_testing` |
| Frontend | Blade, Bootstrap 5.3.9, Bootstrap Icons 1.13.2 |
| API auth | Laravel Sanctum |
| Tests | Pest |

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
  Policy method, not through `Gate::before`.
- **Validation:** a FormRequest for large forms or forms shared by web and API,
  `$request->validate()` for small forms. Use only validated data.
- **Models:** `#[Fillable([...])]` allowlists. Never use `$guarded = []` with
  `$request->all()`. Eager load relations with `with()`.
- **Business rules for registration and the waitlist** live in one service
  class used by both the web and API controllers.
- **Blade:** escape output with `{{ }}`. Use `{!! !!}` only for trusted HTML.
- **Language:** the user interface is in Indonesian. Code, comments, commit
  messages and repository documentation are in English. Comments are in
  standard, concise English and explain why, not what the code already shows.
- **Time:** the app timezone is `Asia/Jakarta`.

## Security rules

- Every action that changes data uses POST, PUT, PATCH or DELETE with `@csrf`,
  never GET. The one exception is the signed email verification link, which
  Laravel handles with GET.
- Add rate limiting (`throttle`) to authentication actions, actions that create
  data on the user's initiative, and actions that send email, such as login,
  sign-up, password reset, verification resend, event registration, attendance
  code, reviews, API token creation and the API.
- Show users a generic error message and log the details with `report($e)`.
- Uploaded images: `image|mimes:jpg,jpeg,png,webp|max:2048`, stored with
  `store()` so the file name is random. Late-attendance proof goes to the
  private disk and is served through a controller with a Policy check.
- Group `orWhere` conditions inside a closure. Sort only by allowlisted columns.
- Never read, print, commit or paste `.env`, passwords, API keys or tokens.

## Database

- Table and column names are English, plural snake_case tables.
- The migrations must match the ERD exactly. A pull request that changes a
  migration must say so in its description, so the ERD can be updated.
- Once a migration is merged into `main`, do not edit it. Add a new migration.
- Every table gets sample data through a factory and a seeder.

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
  `feature/<short-name>` or `fix/<short-name>`.
- Commit messages: `<type>: <summary>`, for example
  `feat: add event registration service`. Types: `feat`, `fix`, `docs`,
  `test`, `refactor`, `chore`. English, imperative mood, 72 characters or less,
  no period at the end, one logical change per commit.
- Run `php artisan test` and `composer audit` before opening a pull request.

## Terms used in this project

| Term | Meaning |
| --- | --- |
| Participant (peserta) | A user who signed up and verified their email |
| Organizer (penyelenggara) | A campus unit account created by an admin |
| Registered participant | A participant whose event registration was accepted, not waitlisted |
| Event organizer | The organizer who created that event |
| Core features | Required features listed in the SRS |
| Development features | Optional features: account deactivation, detailed audience, waitlist, late attendance, walk-in attendance, CSV export, automatic reminders |
