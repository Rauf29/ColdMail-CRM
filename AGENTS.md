# Email Outreach Automation Platform (AGENTS.md)

**Project Path:** `C:\xampp\htdocs\Email Outreach Automation`  
**Application Stack:** Laravel 11/12 + Blade + Tailwind CSS + Alpine.js + MySQL + Gmail API  
**Hosting Environment:** Hostinger Shared Hosting (Strict 2-minute cron execution ceiling)  
**Operator:** Single-user (Agency Owner / Admin)  

---

## 1. Project Purpose & Architecture

This application is an in-house, self-hosted cold email outreach platform (similar to Instantly / Smartlead) built for an agency to operate 15–20 `@gmail.com` mailboxes via Google OAuth without third-party email automation subscription fees.

### Key Operational Rules:
1. **Thread Integrity (Mailbox Locking):** Step 1 locks `campaign_recipients.mailbox_id`. All subsequent follow-ups for that lead are sent exclusively from that same mailbox within the same Google thread (`In-Reply-To` and `References` headers).
2. **Priority Sending Engine:** Daily capacity per mailbox is strictly allocated to **Due Follow-ups first**, and only remaining slots to new Step 1 leads.
3. **Auto Ramp-up & Safety Limits:** New mailboxes start at 10/day and step up toward 30/day (10 -> 15 -> 20 -> 25 -> 30) based on the **last 3 active sending days** (>=70% quota utilization and <=4% bounce rate). Auto ramp-up never exceeds 30 unless manually overridden via `custom_cap`. Bounces > 4% trigger a step-back.
4. **Hostinger 2-Minute Cron Protection:** All background queue workers and sync commands are time-boxed (`--max-time=55` for workers, `--time-box=90` for sync).
5. **Idempotent Sending:** RFC Message-IDs and unique idempotency keys are recorded before dispatch with status `sending`. No duplicate emails can ever be sent even if a cron process is terminated mid-execution.
6. **Stop-on-Reply:** Human replies cancel all pending future steps immediately.
7. **Spintax & Fallbacks:** `{Hi|Hello|Hey}` and `{{first_name | there}}` syntax are natively parsed to maximize deliverability and avoid template detection.
8. **Dual Alerts (Telegram & Discord):** Live notifications dispatched to Telegram Bot and/or Discord Webhook for hot replies, mailbox warnings, and bounce rate spikes.
9. **Central Replies Feed (Unibox):** All incoming prospect responses across all connected mailboxes are aggregated with dynamic mailbox filtering (`mailbox_id`), read/unread tracking (`is_read`, `read_at`), new prospect alert banner, and direct 1-click **"Open in Gmail"** deep links.

---

## 2. Implemented Components & Code Structure

```
app/
├── Http/Controllers/
│   ├── AuthController.php              # Login/Logout session authentication
│   ├── DashboardController.php         # Real-time metrics & Emergency Kill Switch
│   ├── MailboxController.php           # Google OAuth, ramp-up status, custom cap, connection test
│   ├── ContactController.php           # Contacts list, CSV importer, list segmentations
│   ├── CampaignController.php          # Multi-step sequence creator & toggle status
│   ├── RepliesController.php           # Central incoming reply viewer + direct Gmail Web link
│   ├── SuppressionController.php        # Permanent blocklist & unsubscribe manager
│   ├── SettingsController.php           # Telegram/Discord configs & live test ping
│   └── PublicUnsubscribeController.php # One-click signed unsubscribe endpoint
│
├── Models/
│   ├── User.php                        # Admin user with timezone and role
│   ├── Mailbox.php                     # Encrypted tokens, daily limits, health status
│   ├── MailboxDailyStat.php            # Daily counter (sent_new, sent_followup, bounced, errors)
│   ├── Contact.php & ContactList.php   # Lead database & list relations
│   ├── Campaign.php & CampaignStep.php # Sequence steps with delays and templates
│   ├── CampaignRecipient.php           # Recipient state machine & locked mailbox
│   ├── EmailSend.php                   # Audit log, idempotency key & RFC Message-ID
│   ├── EmailMessage.php                # Classified incoming replies & threads
│   ├── BounceEvent.php                 # DSN bounce diagnostics
│   ├── Suppression.php                 # Global unsubscribe/bounce blocklist
│   └── SystemSetting.php               # Key-value config & Kill Switch state
│
└── Services/
    ├── Mailboxes/
    │   ├── MailboxProviderInterface.php# Generic provider interface
    │   ├── OutgoingMessage.php         # RFC 2822 generator & base64url encoder
    │   ├── SendResult.php              # Result value object
    │   ├── GoogleOAuthService.php      # OAuth URL, token exchange, token refresh
    │   └── GmailApiAdapter.php         # Gmail API send, search & thread sync
    ├── Campaigns/
    │   ├── TemplateParserService.php   # Innermost Spintax + Variable Fallback parser
    │   ├── RampService.php             # Auto ramp-up engine with health & utilization checks
    │   └── CampaignSendingService.php  # Priority dispatcher (Follow-ups first -> New Step 1)
    ├── Contacts/
    │   └── ContactImportService.php    # CSV & Quick Paste parser, deduplication & suppression filter
    └── Notifications/
        └── AlertService.php            # Dual Telegram Bot & Discord Webhook dispatcher
```

---

## 3. Database Schema

* Database: `email_outreach` (MySQL / MariaDB on 127.0.0.1:3306)
* User: `root` (no password on local environment)
* Seeded Admin Account:
  * **Email:** `admin@example.com`
  * **Password:** `password`

---

## 4. Test Suite Coverage (`php artisan test`)

Every feature is covered by automated unit & feature tests. All tests pass with 100% green status:

```sh
php artisan test
```

* `tests/Feature/DatabaseAndModelsTest.php` (6 tests, 19 assertions)
* `tests/Unit/TemplateParserServiceTest.php` (4 tests, 46 assertions)
* `tests/Unit/RampServiceTest.php` (4 tests, 15 assertions)
* `tests/Unit/AlertServiceTest.php` (2 tests, 6 assertions)
* `tests/Unit/GmailApiAdapterTest.php` (3 tests, 15 assertions)
* `tests/Unit/ContactImportServiceTest.php` (2 tests, 13 assertions)
* `tests/Feature/CampaignSendingServiceTest.php` (4 tests, 20 assertions)
* `tests/Feature/ConsoleCommandsTest.php` (5 tests, 18 assertions)
* `tests/Feature/ExtendedFeaturesTest.php` (7 tests, 23 assertions)
* `tests/Feature/WebmailIntegrationTest.php` (2 tests, 5 assertions)
* `tests/Feature/ExampleTest.php` (4 tests, 5 assertions)
* Baseline Unit tests (1 test, 1 assertion)

**Total Test Count:** 44 passed, 196 assertions, 0 failures (100% Green).

---

## 5. Extended Capabilities (Added in v3.2 & v3.3)

1. **Custom Domain Webmail (SMTP/IMAP) Integration:** Support for cPanel, Titan, Hostinger Webmail alongside Gmail OAuth.
2. **Mailbox Manager Dispatcher:** Routes outgoing outreach automatically to `GmailApiAdapter` or `WebmailSmtpAdapter` depending on the mailbox provider.
3. **Dynamic Multi-Step Sequences:** Create unlimited follow-ups (Step 1, Step 2, Step 3, Step 4, Step 5...) with individual delays and subjects.
4. **Campaign Edit & Delete:** Full campaign editing (templates, schedule, pool) and safe deletion.
5. **Timezone-Aware Sending Windows & Active Days:** Automatic sleeping outside designated hours (e.g. 09:00 - 18:00) and allowed days (e.g. Mon-Fri).
6. **Live Test Email Preview:** Test email dispatch to verify Spintax, variable replacement, and signatures in a real inbox.
7. **Enroll Leads into Existing Campaigns:** 1-click audience addition to active sequences.
8. **Bulk Contact Actions & CSV Export:** Streamed CSV export of all or filtered lists, list clearing, and single contact details editing.
9. **Custom Mailbox Signatures:** Dedicated signatures per Gmail/Webmail account automatically appended to outbound emails.

---

## 5. Live Server Deployment & Local Testing Guides

* 📄 **Localhost Testing Guide:** [`LOCAL_TESTING_GUIDE.md`](LOCAL_TESTING_GUIDE.md) — Step-by-step instructions to connect real Gmail accounts and send live test campaigns from localhost.
* 📄 **Hostinger Deployment Guide:** [`HOSTINGER_DEPLOYMENT_GUIDE.md`](HOSTINGER_DEPLOYMENT_GUIDE.md) — Production server upload, MySQL configuration, and 2-minute time-boxed cron jobs blueprint.

### Hostinger Cron Commands:
1. **Scheduler (Every 1 minute):**
   ```sh
   * * * * * cd /path-to-project && php artisan schedule:run >> /dev/null 2>&1
   ```
2. **Queue Worker (Every 1 minute, time-boxed to 55 seconds):**
   ```sh
   * * * * * cd /path-to-project && php artisan queue:work --queue=send,default --stop-when-empty --max-time=55 --tries=3 >> /dev/null 2>&1
   ```
3. **Mailbox Sync Engine (Every 2 minutes, time-boxed to 90 seconds):**
   ```sh
   */2 * * * * cd /path-to-project && php artisan mailboxes:sync --time-box=90 >> /dev/null 2>&1
   ```
