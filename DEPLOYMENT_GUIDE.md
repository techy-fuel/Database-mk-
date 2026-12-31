# Deployment Guide

**Rehearsed on 2026-12-31 on a test machine** (Ubuntu 24.04, Nginx, PHP 8.3-FPM, MySQL 8.0, HTTPS with a test certificate): installation, sign-in, import, photos, update, backup and restore. **Not yet done on the institution's own server.** The systemd units below could not be started on the test machine; the commands in them were run by hand. PHP 8.4 is covered by the automated tests only.

Everything must be in the institution's name: server, domain, repository, Meta and email accounts, and the backup key.

## 1. Server

A VPS with Ubuntu 24.04. A start for this size: 2 processors, 4 GB memory, 40 GB disk.

- Install Nginx, PHP 8.4-FPM with `mysql intl mbstring gd zip xml curl bcmath`, MySQL 8, Composer, Node 22, Git, `age`, `rsync`, certbot. Ubuntu 24.04 itself offers PHP 8.3, which also works.
- Open only ports 80, 443 and SSH. MySQL must not be reachable from the internet.
- SSH with keys, not passwords. Turn on automatic security updates.
- Set the server's clock to synchronise. Two-step codes fail when it is wrong.

## 2. Database

```sql
CREATE DATABASE maahad CHARACTER SET utf8mb4;
CREATE USER 'maahad'@'localhost' IDENTIFIED BY '…';
GRANT ALL ON maahad.* TO 'maahad'@'localhost';
CREATE USER 'maahad_backup'@'localhost' IDENTIFIED BY '…';
GRANT SELECT, SHOW VIEW, TRIGGER ON maahad.* TO 'maahad_backup'@'localhost';
```

## 3. Application

As root:

```sh
git clone <repository address> /var/www/maahad && cd /var/www/maahad
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
```

Fill in `.env`:

| Setting | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | the `https://` address |
| `APP_KEY` | made by `key:generate` on this server; never one from a development copy |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from step 2 |
| `SESSION_SECURE_COOKIE` | `true` |
| `REQUIRE_TWO_FACTOR` | `true` |
| `LOG_STACK`, `LOG_LEVEL` | `daily`, `warning` |

Then set who may read what, and prepare the database:

```sh
chown -R root:www-data . && chmod -R u=rwX,g=rX,o= .
chown -R www-data:www-data storage bootstrap/cache
sudo -u www-data php artisan migrate --seed --force
sudo -u www-data php artisan optimize
sudo -u www-data php artisan app:create-admin
```

The program files belong to root on purpose. The web server can read but not change them, and the backup script, which runs as root, must never be writable by it. Run `php artisan` as `www-data`, or files it creates become unwritable for the site.

## 4. Web server

Copy `deploy/nginx.conf` to `/etc/nginx/sites-available/maahad`, replace `example.org`, get a certificate, enable the site, and reload Nginx. The web root is `public/`, never the project folder.

If a proxy or load balancer sits in front, configure Laravel's trusted proxies. Otherwise sign-in history and rate limits see the proxy's address instead of the visitor's.

## 5. Background worker

Without it, uploaded files are never checked or imported and campaigns are never sent.

```sh
cp deploy/maahad-worker.service /etc/systemd/system/
systemctl daemon-reload && systemctl enable --now maahad-worker
```

If an import stops halfway, for example in a power cut, approve it again: rows already saved are not saved twice. A campaign interrupted by a restart continues by itself. A message that was being sent at that moment is marked "Unclear" and not repeated, because it may have arrived.

## 6. Backups

Every night the database, the uploaded files and `.env` are encrypted and stored. **The server holds only the public key, so a stolen server or backup cannot be used to read old backups.**

1. On a computer that is *not* the server run `age-keygen -o maahad-backup-key.txt`. Keep that file in two safe places under the institution's control, for example two USB sticks in different safes. **Without it no backup can ever be opened.**
2. On the server:

   ```sh
   mkdir -m 700 /etc/maahad
   cp deploy/backup.conf.example /etc/maahad/backup.conf     # enter the public key (age1…) and COPY_TO
   nano /etc/maahad/mysql.cnf                                # [client], user=maahad_backup, password=…
   chmod 600 /etc/maahad/*
   deploy/backup.sh /etc/maahad/backup.conf                  # first run by hand
   cp deploy/maahad-backup.* /etc/systemd/system/
   systemctl daemon-reload && systemctl enable --now maahad-backup.timer
   ```

3. Set `COPY_TO` to a place outside this server. A backup on the same machine is lost together with it.

Backups older than `KEEP_DAYS` (30) are removed after a new one succeeds; the second place is not cleaned up automatically. If the last backup is older than 30 hours, administrators see a warning on their dashboard.

## 7. Check

`sudo -u www-data php artisan app:check` must answer "No problems found." It looks at the settings above, file rights, administrators without two-step verification, the backup, the worker, failed tasks and disk space. Run it after every change to the server.

**Before entering real data: restore a backup once on another machine**, as described next.

## Restore

On a new server, do steps 1 to 4 up to and without `migrate` and `app:create-admin`, using an **empty** database. Bring the private key on a USB stick or by SSH, and remove it afterwards.

```sh
deploy/restore.sh /path/to/2026-12-31_023000 /path/to/maahad-backup-key.txt /etc/maahad/restore.cnf maahad /var/www/maahad
```

`restore.cnf` looks like `mysql.cnf` but with the `maahad` user. The script checks that the backup is undamaged and refuses a database or upload folder that already holds something. It writes the old settings to `.env.restored`. Copy it to `.env`, adjust the database password and address, **keep `APP_KEY`** (without it two-step verification and confidential staff notes cannot be read), set the file rights of step 3 again, then run `php artisan optimize` and `app:check`.

Repeat this drill twice a year. A backup nobody has restored is only a hope.

## Updates

Make a backup, then run `deploy/update.sh` as root. It takes a few seconds to a minute, during which visitors see a maintenance page. New permissions are added; changes made to roles are kept. If a step fails, the site stays in maintenance mode instead of running half-updated.

In production the application blocks commands that wipe the database.

## When something goes wrong

| Sign | Look at |
|---|---|
| Error page | `storage/logs/laravel-<date>.log`. Database errors appear without the data they concerned |
| Imports or campaigns do not move | `systemctl status maahad-worker` |
| "A background task has failed" | `php artisan queue:failed`; after solving the cause `queue:retry all`, or `queue:flush` to clear the list |
| No recent backup | `journalctl -u maahad-backup` |
| Administrator lost their phone | another administrator resets it under Users; if there is none, see the installation guide |

## Real messages

**Not yet carried out with real accounts.** Try each channel first with an audience of one or two colleagues who have agreed. A campaign approved in test mode can never turn into a real one.

### WhatsApp

All accounts belong to the institution, not to a developer.

1. In Meta Business, verify the institution, create an app with WhatsApp, and register a phone number.
2. Create a permanent system-user token with `whatsapp_business_messaging` and `whatsapp_business_management`.
3. Enter in `.env`: `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_BUSINESS_ACCOUNT_ID`, `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_VERIFY_TOKEN` (any long random text) and `WHATSAPP_DRIVER=live`. Run `php artisan optimize` and `php artisan queue:restart`.
4. At Meta, enter `https://…/webhooks/whatsapp` and the same verify token, and subscribe to `messages`, `message_template_status_update` and `user_preferences`. Without this there are no delivery reports, and **STOP replies are not noticed**.
5. Under Messages → Channels choose *Check connection*. Under Templates send each template to Meta. Only approved ones can be used.

Meta charges for messages. Replies other than STOP are not shown in this system; somebody must read them in WhatsApp or Meta's inbox.

### Email

Use a provider in the institution's name, with SPF, DKIM and DMARC set for the domain. Enter `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `EMAIL_DRIVER=live`, then run the two commands above. *Send test email to me* checks it.

`WHATSAPP_PER_MINUTE` and `EMAIL_PER_MINUTE` limit the speed; set them to what the accounts allow. `APP_URL` must be the real address, or unsubscribe links will not work.
