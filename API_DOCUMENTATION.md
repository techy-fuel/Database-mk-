# API Documentation

**There is no public API yet.** The web interface talks to the application through signed-in, permission-checked routes listed in `routes/web.php`. These are internal and may change.

An API for other systems will be added with its first real user, using Laravel Sanctum tokens and the same permission and scope rules.

## WhatsApp webhook

`/webhooks/whatsapp` is called by Meta only.

| Method | Purpose | Check |
|---|---|---|
| GET | Meta confirms the address once | `hub.verify_token` must equal `WHATSAPP_VERIFY_TOKEN`; answers with `hub.challenge` |
| POST | Reports | `X-Hub-Signature-256` must match the body and `WHATSAPP_APP_SECRET`; otherwise 403 |

Subscribed fields used: `messages`, `message_template_status_update`, `user_preferences`. The same report arriving twice is handled once. Only a fingerprint of each report is stored, not its content. Text people write is checked for STOP and not stored.

## Unsubscribe link

`/unsubscribe/{recipient}` works without signing in, and only with the signature created by the application. Opening it changes nothing; the button does. Mail programs may POST to it directly (one-click unsubscribe). `APP_URL` must be correct, because the signature covers the whole address.
