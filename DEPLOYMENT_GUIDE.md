# Deployment Guide

**Draft: these steps have not yet been carried out on a real server.** They will be tested and completed in Phase 7. Do not enter real personal data before then.

## Server

A VPS registered to the institution, with Nginx, PHP 8.4-FPM and MySQL 8. Only ports 80, 443 and SSH should be open; MySQL must not be reachable from the internet.

## First release

1. Follow the installation steps with `composer install --no-dev --optimize-autoloader`.
2. In `.env`:

   | Setting | Value |
   |---|---|
   | `APP_ENV` | `production` |
   | `APP_DEBUG` | `false` |
   | `APP_URL` | the `https://` address |
   | `SESSION_SECURE_COOKIE` | `true` |
   | `REQUIRE_TWO_FACTOR` | `true` |

3. Point the web root at `public/`, never at the project folder. Install a TLS certificate.
4. Make `storage/` and `bootstrap/cache/` writable by PHP. Make `.env` readable only by the application user.
5. Run `php artisan migrate --seed --force`, `php artisan optimize`, then `php artisan app:create-admin`.

6. In Nginx set `client_max_body_size 16m;` and refuse files whose name starts with a dot. `public/.user.ini` raises PHP's own upload limit.
7. Start the background worker below. Without it, uploaded files are never checked or imported and campaigns are never sent.

If a proxy or load balancer sits in front, configure Laravel's trusted proxies. Otherwise sign-in history and rate limits see the proxy's address instead of the visitor's.

## Background worker

Imports and campaigns run in the background. Keep one worker running with systemd, for example in `/etc/systemd/system/maahad-worker.service` (adjust the user and paths):

```ini
[Unit]
After=network.target mysql.service

[Service]
User=www-data
WorkingDirectory=/var/www/maahad
ExecStart=/usr/bin/php artisan queue:work --timeout=1800 --max-time=3600
Restart=always
TimeoutStopSec=1810

[Install]
WantedBy=multi-user.target
```

If an import stops halfway, for example in a power cut, approve it again: rows already saved are not saved twice.

A campaign interrupted by a restart continues by itself. A message that was being sent at that moment is marked "Unclear" and not repeated, because it may have arrived.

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

## Updates

Back up first, then:

```sh
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --force     # adds new permissions, changes no existing role except Administration
php artisan optimize
php artisan queue:restart
php artisan up
```

In production the application blocks commands that wipe the database.

## Backups

Automated daily backups and a tested restore are Phase 7 work. Until then, back up manually with `mysqldump --single-transaction maahad`. Also copy `storage/app/private`, which holds photos and uploaded spreadsheets. Keep a copy of `APP_KEY` separately: without it, two-step verification secrets and confidential staff notes in a backup cannot be read.
