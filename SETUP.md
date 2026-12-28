# Setup Guide

This guide takes you from a fresh clone to a running app with passing tests. The Laravel app always runs natively on your machine. Only MySQL can run either in Docker or as a native install. Both options expose the same database on `127.0.0.1:3306`, so the code and `.env` stay the same for everyone.

## Contents

1. [Requirements](#1-requirements)
2. [Install the project](#2-install-the-project)
3. [Set up MySQL](#3-set-up-mysql): [Option A: Docker](#option-a-docker) · [Option B: Native](#option-b-native)
4. [Create the tables](#4-create-the-tables)
5. [Run the app](#5-run-the-app)
6. [Run the tests](#6-run-the-tests)
7. [Troubleshooting](#7-troubleshooting)

## 1. Requirements

| Tool | Version | Check |
| --- | --- | --- |
| PHP | 8.5.x with `pdo_mysql`, `mbstring`, `fileinfo`, `gd` | `php -v` · `php -m` |
| Composer | 2.11 or newer | `composer --version` |
| Git | 2.42 or newer (this repository uses SHA-256) | `git --version` |
| MySQL | 9.7 LTS, via Docker **or** native (step 3) | |

Node.js is not needed. PHP 8.6 is not used, because Laravel 13 supports PHP 8.3 to 8.5.

## 2. Install the project

```bash
git clone https://github.com/srflmr/event-hub.git
cd event-hub
composer install
cp .env.example .env
php artisan key:generate
```

Open `.env` and set the database passwords. Use letters and digits only, at least 16 characters:

```dotenv
DB_PASSWORD=<your-app-password>
DB_ROOT_PASSWORD=<your-root-password>   # Docker only
```

`openssl rand -hex 16` generates a suitable password. Never commit `.env`.

For email, create a free [Mailtrap](https://mailtrap.io) Email Sandbox inbox and copy its SMTP username and password into `MAIL_USERNAME` and `MAIL_PASSWORD`. Every member uses their own inbox.

## 3. Set up MySQL

Pick **one** option. Both end with the same result:

| Database | Purpose |
| --- | --- |
| `event_hub` | Development data (seeders, manual testing) |
| `event_hub_testing` | Automated tests only, wiped on every test run |

Both databases are owned by the user `app`, never `root`.

### Option A: Docker

Requires Docker Desktop (Windows, macOS) or Docker Engine with the Compose plugin (Linux). On Windows with WSL, enable *WSL integration* for your distro in Docker Desktop.

```bash
docker compose up -d
docker compose ps      # wait until STATUS shows "healthy"
```

On first start, the container creates `event_hub`, the user `app`, and `event_hub_testing` from your `.env` values. Data persists in the `mysql-data` volume.

| Task | Command |
| --- | --- |
| Stop MySQL | `docker compose stop` |
| Get the latest 9.7 patch | `docker compose pull && docker compose up -d` |
| Open a MySQL shell | `docker compose exec mysql mysql -u app -p` |
| Delete all data and start over | `docker compose down -v` |

Continue to [step 4](#4-create-the-tables).

### Option B: Native

Install MySQL **9.7 LTS**, not an Innovation release.

<details>
<summary><strong>Ubuntu, Debian or WSL (MySQL inside Linux)</strong></summary>

1. Download the APT config package from <https://dev.mysql.com/downloads/repo/apt/>.
2. Install it and select the **9.7 LTS** server series when prompted:
   ```bash
   sudo dpkg -i mysql-apt-config_*.deb
   sudo apt-get update
   sudo apt-get install mysql-server
   ```
3. Make sure the server runs: `sudo systemctl status mysql` (on WSL without systemd: `sudo service mysql start`).
4. Install the PHP driver if it is missing, for example `sudo apt-get install php8.5-mysql`.
</details>

<details>
<summary><strong>Windows</strong></summary>

1. Download the **MSI** for MySQL 9.7 from <https://dev.mysql.com/downloads/mysql/>.
2. Run it. MySQL Configurator opens afterwards. Keep port `3306` and set a root password.
3. MySQL 9.7 requires the Microsoft Visual C++ 2019 Redistributable.
</details>

<details>
<summary><strong>WSL with MySQL installed on Windows</strong></summary>

If PHP runs inside WSL but MySQL is installed on Windows, WSL must reach Windows on `127.0.0.1`. This works with **mirrored networking** (Windows 11 22H2 or newer):

1. In Windows, create or edit `%UserProfile%\.wslconfig`:
   ```ini
   [wsl2]
   networkingMode=mirrored
   ```
2. Run `wsl --shutdown` in PowerShell, then open WSL again.
3. Keep `DB_HOST=127.0.0.1` in `.env`.

If mirrored mode is not available, use the default NAT mode instead: set `DB_HOST` to the Windows host IP (`ip route show default | awk '{print $3}'` inside WSL), create the `app` user for that host instead of `localhost`, and allow port 3306 through Windows Defender Firewall. See [Accessing network applications with WSL](https://learn.microsoft.com/windows/wsl/networking).
</details>

<details>
<summary><strong>macOS</strong></summary>

1. Download the **DMG** for MySQL 9.7 (ARM or x86, matching your Mac) from <https://dev.mysql.com/downloads/mysql/>.
2. Run the package installer (admin rights required) and set a root password.
3. Start or stop the server from the MySQL settings pane.
</details>

Then create the databases and the app user. Log in as root (`mysql -u root -p`) and run, replacing `<your-app-password>` with `DB_PASSWORD` from `.env`:

```sql
CREATE DATABASE IF NOT EXISTS `event_hub` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS `event_hub_testing` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'app'@'localhost' IDENTIFIED BY '<your-app-password>';
CREATE USER IF NOT EXISTS 'app'@'127.0.0.1' IDENTIFIED BY '<your-app-password>';

GRANT ALL PRIVILEGES ON `event_hub`.* TO 'app'@'localhost', 'app'@'127.0.0.1';
GRANT ALL PRIVILEGES ON `event_hub_testing`.* TO 'app'@'localhost', 'app'@'127.0.0.1';
```

`DB_ROOT_PASSWORD` is not used in this option.

## 4. Create the tables

```bash
php artisan migrate
php artisan storage:link
```

Then fill every table with demo data:

```bash
php artisan migrate --seed
```

The demo accounts are listed in [README.md](README.md#demo-accounts). To reset the database and seed it again, run `php artisan migrate:fresh --seed`. This deletes all development data. The study program list is cached and the seeders clear it. If you change faculties or study programs in another way, or run `migrate:fresh` without `--seed`, run `php artisan cache:clear`.

## 5. Run the app

Use three terminals:

```bash
php artisan serve                               # app at http://localhost:8000
php artisan queue:work --tries=3 --backoff=10   # sends queued email and notifications
php artisan schedule:work                       # closes expired submissions and late attendance, empties waitlists after the deadline
```

Emails (verification, password reset and notifications) are sent only while the queue worker runs. Open the app at the `APP_URL` address (`http://localhost:8000`), because the links in emails use it. Mailtrap's free sandbox refuses more than a few emails per second, so a send can fail at first; the worker retries it up to three times, 10 seconds apart. A failed send is recorded in the `failed_jobs` table; retry it with `php artisan queue:retry all`.

## 6. Run the tests

```bash
php artisan test
```

Tests run against `event_hub_testing` (set in `phpunit.xml`), not `event_hub`. `RefreshDatabase` resets that database on every run, so your development data stays intact.

## 7. Troubleshooting

| Symptom | Cause and fix |
| --- | --- |
| `docker compose up` fails with `Set DB_... in .env` | A required value in `.env` is empty. Fill it in and run again. |
| `Bind for 127.0.0.1:3306 failed: port is already allocated` | A native MySQL already uses 3306. Stop it, or set `DB_PORT=3307` in `.env` (Laravel and Docker both follow it). |
| `Unknown database 'event_hub_testing'` (Docker) | The volume was created before the init script existed. The script only runs on an empty volume. Run `docker compose down -v`, then `docker compose up -d`, then migrate again. |
| `Access denied for user 'app'` | `DB_PASSWORD` in `.env` differs from the password MySQL stored. Docker: run `docker compose down -v` and start again. Native: run `ALTER USER 'app'@'localhost' IDENTIFIED BY '...';` (and the same for `'app'@'127.0.0.1'`). |
| `could not find driver` | The `pdo_mysql` extension is missing from PHP (see step 3). |
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL is not running. Docker: `docker compose ps`. Native: start the MySQL service. WSL with Windows MySQL: check mirrored mode. |
