# Installation Guide

For a development or test copy. For a live server, see [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md).

## You need

PHP 8.4 (8.3 also works) with `pdo_mysql`, `mbstring`, `xml`, `curl`, `intl`, `gd` and `zip`; Composer 2; Node 22; MySQL 8.0.16 or newer.

## Steps

1. Create a database and user in MySQL. Choose your own password.

   ```sql
   CREATE DATABASE maahad CHARACTER SET utf8mb4;
   CREATE DATABASE maahad_test CHARACTER SET utf8mb4;
   CREATE USER 'maahad'@'localhost' IDENTIFIED BY '...';
   GRANT ALL ON maahad.* TO 'maahad'@'localhost';
   GRANT ALL ON maahad_test.* TO 'maahad'@'localhost';
   ```

2. Install and configure.

   ```sh
   composer install
   cp .env.example .env        # then set DB_PASSWORD
   php artisan key:generate
   npm ci && npm run build
   php artisan migrate --seed
   ```

   Seeding adds permissions, the three starting roles, the 22 departments, the 6 branches and Markaz. It creates no users and is safe to repeat.

3. Create the first administrator. The command asks for name, email and password; nothing is stored in the code.

   ```sh
   php artisan app:create-admin
   ```

4. Run `php artisan serve` and open <http://localhost:8000>. At first sign-in the administrator sets up two-step verification with an authenticator app and saves the recovery codes.

5. In a second window run `php artisan queue:work --timeout=1800`. Imports and campaigns need it. `php artisan serve` keeps PHP's default 2 MB upload limit; for larger files raise `upload_max_filesize` and `post_max_size` in `php.ini`.

## First setup

Open **Institution setup** and add academic sessions, courses, classes and cities, then link departments to the branches where they run. A student can only be placed in a department at a branch where it runs.

Phone numbers without a country code are read as Pakistani. Change `PHONE_REGION` in `.env` for another country. Dates and event times use Karachi time; `APP_TIMEZONE` changes it, but only before any data is entered.

## Messages

WhatsApp and email start in **test mode**: campaigns run completely, but nothing is sent. Keep it so on development and test copies. **Messages → Channels** shows the mode and which settings are missing. Going live is described in [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md).

## Tests

`php artisan test` uses the separate `maahad_test` database and **erases it on every run**.

## Locked out?

`php artisan app:recover-account` sets a temporary password and clears two-step verification. It needs access to the server.

## Optional heading font

Urdu headings use Noto Nastaliq Urdu. The institution confirmed on 2026-12-29 that it may use Jameel Noori Nastaleeq. Place the file at `public/fonts/JameelNooriNastaleeq.woff2`. It is picked up automatically. It is excluded from Git, because a public repository would redistribute the font.
