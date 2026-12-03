# Event Hub: rules for AI coding assistants

Event Hub is a Laravel 13 web app for managing campus events at a fictional campus,
Dummy University. It is a team project. These rules apply to every AI assistant
used in this repository (Claude Code, Codex, Cursor, Copilot, Gemini and others).
The person running the assistant is responsible for every change it makes.

## Before you change anything

- Read `README.md`, `SETUP.md` and `CONTRIBUTING.md` first.
- Do not install, update or remove Composer packages, and do not run installers
  such as `boost:install`, without the developer's explicit approval.
- Do not add Node.js, Vite, Tailwind or any build step. CSS and JavaScript are
  plain files in `public/`, and Bootstrap is loaded from a CDN with SRI hashes.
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
  never GET.
- Add rate limiting (`throttle`) to login, sign-up, registration, attendance
  code, review and API routes.
- Show users a generic error message and log the details with `report($e)`.
- Uploaded images: `image|mimes:jpg,jpeg,png,webp|max:2048`, stored with
  `store()` so the file name is random. Late-attendance proof goes to the
  private disk and is served through a controller with a Policy check.
- Group `orWhere` conditions inside a closure. Sort only by allowlisted columns.
- Never read, print, commit or paste `.env`, passwords, API keys or tokens.

## Database

- Table and column names are English, plural snake_case tables.
- The migrations must match the ERD exactly. A pull request that changes a
  migration must update the ERD in the same pull request.
- Once a migration is merged into `main`, do not edit it. Add a new migration.
- Every table gets sample data through a factory and a seeder.

## Tests

- Write Pest tests for every feature: the success case, failure cases,
  validation errors, and forbidden access (403).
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
- Do not add `Co-Authored-By` or any other attribution trailer to commits or
  pull requests.
- Run `php artisan test` and `composer audit` before opening a pull request.
- Do not create issues, tags, releases or milestones.

## Terms used in this project

| Term | Meaning |
| --- | --- |
| Participant (peserta) | A user who signed up and verified their email |
| Organizer (penyelenggara) | A campus unit account created by an admin |
| Registered participant | A participant whose event registration was accepted, not waitlisted |
| Event organizer | The organizer who created that event |
| Core features | Required features listed in the SRS |
| Development features | Optional features: account deactivation, detailed audience, waitlist, late attendance, walk-in attendance, CSV export, automatic reminders |
