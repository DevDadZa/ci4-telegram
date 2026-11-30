# DevDad CI4 Telegram

[![Tests](https://github.com/DevDadZa/ci4-telegram/actions/workflows/tests.yml/badge.svg)](https://github.com/DevDadZa/ci4-telegram/actions/workflows/tests.yml)
![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)
![CodeIgniter](https://img.shields.io/badge/CodeIgniter-4.7.4%2B-EF4223?logo=codeigniter&logoColor=white)
![License](https://img.shields.io/badge/license-proprietary-lightgrey)

**Telegram operations for CodeIgniter 4: approved recipients, health alerts and selected error logs.**

By Alwyn C. Joubert · [DevDad](https://devdad.co.za) · [LinkedIn](https://www.linkedin.com/in/acjoubert/)

[Project overview on DevDadZA](https://devdad.co.za/projects/ci4-telegram/)

Connect your application to your own Telegram bot. Enable health alerts with a
config switch, choose which CI4 log levels to forward, and control who can receive
messages. Independent project; not affiliated with Telegram or CodeIgniter.

[BotFather setup](#1-create-your-bot-with-botfather) · [Installation](#2-install-in-codeigniter-4) · [Configuration](#3-configure-recipients-log-levels-and-health-checks) · [Health alerts](#6-run-health-checks-on-a-schedule) · [Log forwarding](#7-forward-selected-ci4-error-logs)

## What is included

- `service('telegram')->sendMessage()` with recipient authorization.
- Explicit chat-ID allowlists and optional phone-based private-chat enrollment.
- Authenticated webhook receiver, own-contact checks and bounded duplicate tracking.
- Configurable health checks, failure alerts, recovery messages and cooldowns.
- CI4 log handler with selected levels, message redaction and recursion protection.
- BotFather instructions, Spark commands and an offline demonstration.

**Initial version:** local automated checks are provided. Real BotFather token,
phone enrollment, live sends and real webhook delivery require end-to-end testing
with your own bot. No messaging or webhook registration occurs during installation.

## 1. Create your bot with BotFather

1. In Telegram, open the official [@BotFather](https://t.me/BotFather).
2. Send `/newbot`, choose a display name, then follow its username instructions.
3. Copy the resulting bot token into your application's server environment.
4. Use `/mybots` to add a description, about text and picture. A suitable description
   is “Application health and error notifications for approved recipients.”
5. For a private operations bot, keep group privacy enabled. Disable group joining
   if you only intend to use private chats. Otherwise explicitly approve the group ID.
6. Open the new bot in Telegram and press **Start**. A token alone does not establish
   access to a user's chat; the user must grant the bot messaging access.

Treat the token as a password. Do not paste it into source code, chat, screenshots
or browser URLs. If it leaks, revoke/replace it through BotFather and update the
server configuration. The Bot API requires the token in the request URL; this
package never includes that URL in its exception text.

## 2. Install in CodeIgniter 4

Requires PHP 8.2+, CodeIgniter 4.7.4+, Composer, cURL and mbstring, plus CI4's extensions.
The package is hosted on GitHub and is not published on Packagist. Add a VCS repository
to your app's `composer.json`, keeping its other settings:

```json
{
  "repositories": [
    {"type": "vcs", "url": "https://github.com/DevDadZa/ci4-telegram"}
  ]
}
```

```shell
composer require devdadza/ci4-telegram:dev-main
```

Keep CI4's Composer discovery enabled. Add secrets to the **application's** `.env`:

```ini
telegram.botToken = 'your-botfather-token'
telegram.webhookSecret = 'your-random-32-to-256-character-secret'
telegram.appName = 'My production app'
telegram.healthAlertsEnabled = true
telegram.logForwardingEnabled = true
telegram.enrollmentEnabled = false
```

Generate an independent webhook secret locally, for example with
`php -r "echo bin2hex(random_bytes(32));"`. The bot token and webhook secret are
different secrets. Only use letters, digits, `_` or `-` in the webhook secret.

## 3. Configure recipients, log levels and health checks

Create `app/Config/Telegram.php` extending the package configuration:

```php
<?php
namespace Config;

class Telegram extends \DevDad\Telegram\Config\Telegram
{
    public array $allowedChatIds = ['123456789'];
    public array $alertChatIds = ['123456789'];

    public bool $healthAlertsEnabled = true;
    public bool $healthDatabaseCheck = true;
    public int $healthMinDiskFreeMb = 512;
    public int $healthCooldownSeconds = 900;

    public bool $logForwardingEnabled = true;
    public array $logLevels = ['emergency', 'alert', 'critical', 'error'];
    public int $logCooldownSeconds = 60;
}
```

The sample IDs are placeholders: replace them with your own verified numeric IDs.
Keep IDs as strings. Negative IDs are supported for explicitly approved groups.

`alertChatIds` selects notification destinations; it **does not grant access**.
Each destination must also be in `allowedChatIds`, or have a current phone-verified
private-chat registration. Direct sends use the same authorization rules.
`allowedUserIds`, when populated, additionally restricts phone enrollment/private
webhook processing; it does not override an explicit outbound `allowedChatIds` grant.

### Allowed and verified phone numbers

Telegram sends messages to chat IDs, not telephone numbers. A bot cannot look up a
chat by a phone number or silently read a user's number. Optional enrollment links
a Telegram account to a number that the user explicitly shares in the bot's private chat:

```php
public bool $enrollmentEnabled = true;
public array $allowedPhoneNumbers = ['+15555550100'];
public array $allowedUserIds = []; // Or restrict to known Telegram user IDs.
public int $verificationTtl = 2592000; // 30 days.
```

After setting up the webhook, the user sends `/start` to receive a fixed prompt
showing their Telegram ID and a **Verify my number** contact-sharing button.
The shared `contact.user_id`, sender ID and private-chat ID must match. Forwarded
contacts, other people's contact cards, bots and group enrollment are rejected.
The international number must match your current allowlist. Country codes are
required; the package does not guess a country. Accepted formatting removes spaces,
parentheses and hyphens before comparison.

The fixed onboarding prompt can be sent to an unapproved private user when
enrollment is enabled, but it contains no operational data. No other arbitrary
message bypasses recipient authorization. Phone verification is a Telegram contact
binding, not a separate SMS OTP or a permanent proof of number ownership.

Store the resulting private chat ID in `alertChatIds` to receive operations alerts.
To obtain your ID without granting access, temporarily enable enrollment with an
empty phone allowlist, send `/start`, copy your displayed ID, then disable enrollment.

Verified records store a phone hash, Telegram ID, bot identity and expiry. They
are checked against the current phone/user allowlists on each use. Remove a number
from the allowlist to revoke phone-based access, or run:

```php
service('telegramAccess')->revoke($chatId);
```

An explicit entry in `allowedChatIds` remains authorized until you remove it.
Phone hashes are not encryption and can be guessable; protect the state file.

## 4. Receive authenticated Telegram webhooks

Add this explicit route to `app/Config/Routes.php`:

```php
$routes->post('telegram/webhook', '\DevDad\Telegram\Controllers\WebhookController::receive');
```

If your app enables CSRF protection, exempt **only** `telegram/webhook` from that
filter; Telegram cannot submit your browser CSRF token. Keep all other CSRF routes
protected. This route uses Telegram's secret header instead of a browser session.
Ensure the web server passes `X-Telegram-Bot-Api-Secret-Token` through to PHP.

Register the deployed receiver from your app directory:

```shell
php spark telegram:webhook https://your-domain.example/telegram/webhook
```

This command actually replaces the bot's webhook destination. Use your own bot
and the intended public HTTPS endpoint. It retains pending updates and subscribes
to `message` updates. Polling (`getUpdates`) cannot run while a webhook is active.
There is no automatic registration or automatic route installation.

The receiver authenticates the secret before parsing, limits bodies to 1 MiB,
tracks update IDs for 24 hours and processes private-chat enrollment. It exposes
no log retrieval, arbitrary commands, health details or unauthenticated replies.
Successful processing returns `{"ok":true}`; invalid requests return 400 and
processing failures return 503. Duplicate tracking is bounded to 5,000 updates.

For custom receivers, call `service('telegramWebhook')->handle($body, $secretHeader)`
before trusting the update. The result describes processing, not a new permission
to use user-supplied content. Out-of-order update IDs are accepted; do not use an
always-increasing global offset to discard valid webhook updates.

## 5. Send application messages

```php
$message = service('telegram')->sendMessage($approvedChatId, 'The nightly report is ready.');
```

Text is plain UTF-8, up to 4,096 characters. This version deliberately omits HTML
and Markdown parsing, disables link previews and requests Telegram's content
protection flag. That flag does not prevent screenshots or recipient disclosure.
The method returns the Telegram message result, not proof a person read it.

`getMe()` is available to check your configured bot without sending a message:

```php
$bot = service('telegram')->getMe();
```

## 6. Run health checks on a schedule

```shell
php spark telegram:health
```

With `healthAlertsEnabled = true`, this checks the configured writable directory,
free disk space, and optionally the default database (`SELECT 1`). The default
path is `WRITEPATH`; `healthPath` can select another directory. The first healthy
run sends nothing. Failures send an alert, repeats respect the cooldown, and
recovery sends a separate message. Only check names are sent; exception details,
database credentials and query results are excluded.

Schedule the command using your server's cron or Windows Task Scheduler. For example:

```cron
* * * * * cd /path/to/your-app && /usr/bin/php spark telegram:health
```

The command reports JSON and returns an error status for unhealthy checks or a
failed notification. A disabled check reports `enabled: false` and sends nothing.
Setting the switch to true does not create a scheduler. A server that is completely
down cannot run its own health command: use external monitoring for that case.

Add application-specific checks in your config constructor after `parent::__construct()`:

```php
$this->healthChecks = [
    'queue_worker' => static fn (): bool => is_file(WRITEPATH . 'worker-heartbeat')
        && filemtime(WRITEPATH . 'worker-heartbeat') > time() - 300,
];
```

Checks return strict `true` when healthy. Exceptions become failures. Names must
be unique letters/digits/underscores/hyphens up to 50 characters. These callbacks
run in your app process; make them quick and avoid unbounded network requests.

## 7. Forward selected CI4 error logs

Keep your existing handlers in `app/Config/Logger.php` and add:

```php
\DevDad\Telegram\Log\TelegramHandler::class => [],
```

The handler reads `logLevels` from your Telegram config. These are **exact selected
levels**, not a minimum severity. To forward warnings too, add `'warning'`.
CI4's own logger threshold must allow a message before any handler receives it.

```php
log_message('error', 'Background report generation failed.');
```

Each new CI4 message of a selected level is forwarded while enabled; the package
does not upload old log files or tail existing files. The same-level cooldown is
per bot/chat, so differing errors at that level can be suppressed during a burst.
Local file logging remains available. Telegram failures are swallowed by this
handler to keep later CI4 handlers running; no recursive failure log is emitted.

Forwarded text is limited to 3,500 characters. Known configured bot/webhook secrets,
Bearer values and common key/value secrets are redacted. Add exact application
secret strings to `redactValues`. This is best-effort filtering, not a personal-data
anonymizer: keep credentials, customer data, full request bodies and session values
out of messages you choose to forward.

## State, delivery and failure behavior

State defaults to `WRITEPATH . 'telegram/state.json'`; `statePath` can select a
different private path. Keep it outside the public document root, writable by
the application/CLI user and protected from other users. No database changes are
required. The store uses file locking and fails closed on invalid state. This
implementation targets a single host with reliable local filesystem locking;
it is not a distributed authorization/cooldown store.

Alerts reserve their cooldown before attempting a send. A failed send keeps that
reservation, limiting failure storms but suppressing repeats until expiry. Results
report `sent`, `suppressed` or `failed` for each destination. Recovery stays pending
until the intended recipients receive a successful API acceptance.

There are no automatic retries of Telegram writes. A connection failure can leave
an unknown outcome. `TelegramException` exposes `httpStatus`, `outcomeUnknown` and
`retryAfter` when supplied for a rate limit. Exceptions omit provider bodies and
token-bearing URLs. Delivery and webhook processing are not exactly-once; the
package is not a durable message queue. Log forwarding is synchronous and adds
network latency, bounded by `timeout` and `connectTimeout` per destination.

If PHP cannot validate TLS certificates, configure its trust store or set
`telegram.caBundle` to a readable trusted PEM bundle. TLS verification stays enabled.

## Offline demo and tests

From the package directory:

```shell
git clone https://github.com/DevDadZa/ci4-telegram.git
cd ci4-telegram
composer install
composer demo
composer test
composer validate --strict
composer audit
```

The demo uses a fake transport and fictional ID. It prints a failed health check,
a redacted error and a suppressed repeat. It sends no real messages. Tests exercise
the API contract, recipient authorization, phone enrollment, webhooks, logging,
health state, cooldowns and CI4 service discovery without credentials.
GitHub Actions configuration covers PHP 8.2–8.4.

Local verification passed **48 tests with 124 assertions** on PHP 8.2, 8.3 and
8.4. Composer validation, dependency audit and PHP syntax checks also passed.
Installation into a separate CI4 application confirmed service/command discovery
and the disabled health-command behavior. These checks do not establish live
Telegram API delivery or real contact-sharing verification.

## References

- [BotFather guide](https://core.telegram.org/bots/features#botfather)
- [Telegram Bot API](https://core.telegram.org/bots/api)
- [Webhook secret token](https://core.telegram.org/bots/api#setwebhook)
- [Contact-sharing keyboard](https://core.telegram.org/bots/api#keyboardbutton)
- [CI4 logging](https://codeigniter.com/user_guide/general/logging.html)

## License

Copyright (c) 2026 Alwyn C. Joubert (DevDad). Proprietary; see [LICENSE](LICENSE).
Source visibility does not grant reuse rights. Dependencies retain their own licenses.

<!-- // Colossians 3:23 - Whatever you do, work at it with all your heart. -->
