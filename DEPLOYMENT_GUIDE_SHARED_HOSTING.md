# Deployment on Shared Hosting (Hostinger)

**Rehearsed on 2026-12-31 on a test machine that imitates shared hosting:** Apache, MariaDB 10.11, PHP 8.3, an ordinary user without root, and the PHP functions switched off that hosts often forbid. **Installed as a demo without real data on a Hostinger Business plan the same day** (PHP 8.3, MariaDB 12.3). Backup, restore and update were not tried there. Menu names in hPanel may differ.

For a server of your own (VPS) use [DEPLOYMENT_GUIDE.md](DEPLOYMENT_GUIDE.md) instead.

## What is different from a VPS

| | Shared hosting | Consequence |
|---|---|---|
| Other customers | On the same machine | Isolation depends on the hosting company. A VPS is the safer place for personal data of minors |
| Background work | No permanent program | A cron job works every minute, so imports and campaigns start up to a minute later |
| Resources | Shared and limited | Very large imports or photo collections may reach the limits |
| Other websites of the same account | All run as the same user | **A break-in at any of them, such as an outdated WordPress, also opens this system's settings, database and uploads.** For real data use a hosting account that holds nothing else, or a VPS |
| Backups | On the same hosting account | **Someone must download one every week** |

Moving to a VPS later is possible: a backup made here can be restored there.

## Before you start

- A plan **with SSH access**. Hostinger's help pages name Premium and higher; Single has none.
- The hosting account, domain and email address belong to the institution. Turn on two-step verification for the hosting account: whoever gets into it gets everything.
- A **new subdomain**, for example `office.example.org`. **Never use the folder of the existing website.**
- The release file `maahad-release.zip`. A developer makes it with `deploy/shared-hosting/build.sh`.

## 1. In hPanel

1. *Subdomains*: create the subdomain. Note its folder, for example `domains/example.org/public_html/office`.
2. *SSL*: install the certificate for the subdomain and turn on *Force HTTPS*.
3. *PHP configuration*: PHP 8.4 or 8.3. Extensions: `bcmath`, `curl`, `fileinfo`, `gd`, `intl`, `mbstring`, `pdo_mysql`, `sodium`, `xml`, `zip`. Options: `upload_max_filesize` 12M or more, `post_max_size` 16M or more, `max_execution_time` 120 or more. On Hostinger only `sodium` was off. Change the settings of the new site only, not of existing ones.
4. *Databases*: create a database and user. Note name, user and password.
5. *SSH access*: turn it on.
6. Leave the CDN off for this subdomain. It passes personal data through further servers. New sites have it on. Visitors' addresses in the sign-in history stay correct with it.

## 2. Upload

Upload the zip with the File Manager to `domains/example.org/`, the folder that **contains** `public_html`. Then connect by SSH:

```sh
cd ~/domains/example.org
export PATH=/opt/alt/php83/usr/bin:$PATH   # Hostinger: plain "php" may be another version than the website's
php -v                                    # must be the version chosen in step 1, 8.3 or 8.4
unzip -q maahad-release.zip
ls -la public_html/office                 # must be new and empty, apart from a default page
cp -a web/. public_html/office/
rm -r web maahad-release.zip
```

The result:

```
domains/example.org/
    maahad/                 the program, uploads and settings: not reachable from the internet
    public_html/office/     only the public files
```

If a `default.php` or `index.html` of the hosting company is in the web folder, delete it.

## 3. Settings

```sh
cd maahad
cp .env.example .env && chmod 600 .env
nano .env                                 # APP_URL, PUBLIC_PATH, DB_DATABASE, DB_USERNAME, DB_PASSWORD
php artisan key:generate --force
php artisan migrate --seed --force
php artisan app:backup-key                # keep the private key, put the public one into .env
php artisan optimize
php artisan app:create-admin
```

- **The private backup key is shown once.** Copy it to two safe places outside this server. Without it no backup can ever be opened. Then type `clear`.
- On some servers the password stays visible while you type it. Make sure nobody is looking.
- After every change to `.env` run `php artisan optimize` again.

## 4. Cron job

In hPanel, *Advanced > Cron jobs*, every minute (`* * * * *`):

```
/opt/alt/php83/usr/bin/php /home/u123456789/domains/example.org/maahad/artisan app:cron
```

Write the full path of the same PHP version. `/usr/bin/php` was 8.5 on Hostinger, which is not tested.

It handles imports and campaigns, and makes the backup after 2 at night. Without it neither happens, and administrators see a warning. If only a longer interval is offered, everything still works, just later.

## 5. Check

After two or three minutes: `php artisan app:check`. It must answer "No problems found." after the first administrator has signed in and set up two-step verification.

Open these in a browser. All must answer "not found" or "forbidden": `https://office.example.org/.env`, `https://office.example.org/maahad/.env`, `https://example.org/maahad/.env`.

**Before entering real data, test the restore once** (below).

## Backups

Encrypted files lie in `maahad/storage/app/backups`, one per night, for `BACKUP_KEEP_DAYS` days (7). They hold the database, all uploads and `.env`.

**Every week, download the newest one** with the File Manager or SFTP and keep it on a disk of the institution. If the hosting account is lost, blocked or broken into, backups inside it are lost as well. The hosting company's own backups are welcome in addition, but they are not encrypted with your key.

`php artisan app:backup` makes one at once. `php artisan app:restore FILE --check` tests whether a file is complete and the key fits, and changes nothing.

## Restore

1. Do steps 1 to 3 with a **new, empty database**, but only up to `key:generate`. Do not run `migrate`.
2. `php artisan app:restore /path/to/maahad-….backup` asks for the private key. It checks the whole file first, and refuses a database or installation that already holds data.
3. The old settings are now in `.env.restored`. Copy the line `APP_KEY=…` from it into `.env`. Without it, two-step verification and confidential staff notes cannot be read.
4. `php artisan optimize`, then `php artisan app:check`. Delete `.env.restored`.

## Updates

Upload the new zip beside `maahad`, then:

```sh
cd ~/domains/example.org
PHP=/opt/alt/php83/usr/bin/php bash maahad/deploy/shared-hosting/update.sh maahad-release.zip public_html/office
```

It makes a backup, shows a maintenance page, replaces the program, keeps uploads and `.env`, and leaves the previous program in `maahad.old-…`. If a step fails, the site stays in maintenance mode. If the folder `maahad` is missing then, rename `maahad.old-…` back and move `storage` back into it, or ask a developer. Delete the old folder when everything works.

## Real messages

As in [DEPLOYMENT_GUIDE.md, Real messages](DEPLOYMENT_GUIDE.md#real-messages). Instead of `queue:restart` nothing is needed: every cron run reads the settings afresh after `php artisan optimize`.
