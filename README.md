# ColdMail CRM

A Laravel-based cold email outreach CRM for managing campaigns, mailboxes, contacts and replies in one place — built with deliverability and safety guardrails first.

## Features

- **Campaigns & sequences** — multi-step campaigns with per-mailbox daily limits, ramp-up schedules and timezone-aware sending
- **Mailbox management** — connect Gmail accounts via Google OAuth (Gmail API) or SMTP/IMAP mailboxes, with encrypted credentials
- **Contacts & lists** — import, organise and segment contacts, with unsubscribe tokens and suppression lists honoured automatically
- **Replies inbox** — synced mailbox replies, bounce tracking and send analytics
- **AI personalization** — AI-assisted draft personalization and website-audit observations for outreach
- **Deliverability tools** — rate-limit backoff, daily mailbox stats and alerting
- **Multi-user teams** — admin/agent roles with active-user checks
- **Extras** — SMS inbox, cold-calling dialer logs, templates with variable parsing

## Tech Stack

- PHP 8.3 · Laravel 13
- MySQL / MariaDB
- Gmail API (Google API client) · SMTP/IMAP
- Blade · Tailwind CSS 4 · Vite
- PHPUnit — 126 tests across unit and feature suites

## Getting Started

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm install && npm run build
php artisan serve
```

Configure Google OAuth credentials in `.env` to connect Gmail mailboxes — see `GOOGLE_OAUTH_SETUP_GUIDE.md`. Deployment notes are in `HOSTINGER_DEPLOYMENT_GUIDE.md`, local testing in `LOCAL_TESTING_GUIDE.md`.

## Safety Notes

- Mailbox credentials are stored encrypted
- Suppression and unsubscribe lists are checked before every send
- Per-mailbox limits and ramp-up protect sender reputation

## Author

Built by [Rauful Islam](https://github.com/Rauf29) — full-stack web developer (Laravel · WordPress · React · Next.js).
Portfolio: https://raufulislam.vercel.app
