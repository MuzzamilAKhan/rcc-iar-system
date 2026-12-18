# Development & local verification

[← Back to overview](../README.md) · [Architecture](ARCHITECTURE.md) · [Workflows](WORKFLOWS.md)

## Requirements

- PHP **8.2+** (per `composer.json`), Composer and required PHP extensions.
- Node.js/npm, MySQL for the existing Windows WAMP installation.
- A **local-only** database, `.env` and application key. `.env.example` defaults to SQLite; do not assume it points to your existing MySQL environment.
- Approved synthetic users/roles for browser testing. Do not populate test environments with real confidential client documents.

## 1. Inspect the environment first

```bat
cd /d C:\wamp64\www\rcc-iar-system

git status -sb
git log -1 --oneline
php -v
composer --version
node -v
npm -v
php artisan about
php artisan migrate:status
```

**Before any migration**, inspect the local `.env` safely. Do not print or paste API keys, passwords or patient data. Confirm `APP_ENV=local`, `DB_CONNECTION`, host and database name are the intended local configuration.

## 2. Install dependencies

For a **new, isolated** local clone (not an existing database with UAT records):

```bat
composer install
npm install
npm run build
```

Copy `.env.example` to `.env` only when setting up a new environment; configure its isolated database and generate an application key. Do **not** overwrite the existing local `.env` or run initialization scripts against populated project environments.

```bat
php artisan optimize:clear
php artisan migrate:status
```

When the target and pending migrations have been verified and backed up, use `php artisan migrate` **only on the intended local DB**.

## 3. Start / browse

For WAMP, use the configured Apache host and application path:

- App root: `http://localhost/rcc-iar-system/public/`
- CCR list: `http://localhost/rcc-iar-system/public/change-controls`
- Assigned SME queue: `http://localhost/rcc-iar-system/public/my/ccr-assessments`
- Questionnaire library (Super Admin): `http://localhost/rcc-iar-system/public/admin/ccr-questionnaires` **(verify current route list before bookmarking)**
- Knowledge register (Super Admin): `http://localhost/rcc-iar-system/public/admin/controlled-knowledge`
- Knowledge reviews (QA): `http://localhost/rcc-iar-system/public/my/controlled-knowledge-reviews`
- Synthetic AI review queue (Super Admin): `http://localhost/rcc-iar-system/public/ccr-ai-reviews`

Use application **sidebar navigation** for routine testing. Some routes are permission-scoped, entity-ID-based or named differently as code evolves.

```bat
php artisan route:list --name=ccr
php artisan route:list --name=iar
```

## 4. Tests and quality checks

```bat
php artisan optimize:clear
php artisan test
php artisan view:cache
php artisan route:list --name=ccr

git diff --check
git status --short
```

Targeted examples:

```bat
php artisan test --filter=CcrKnowledgeBaseTest
php artisan test --filter=CcrAiAssessmentSandboxTest
```

**Historical baseline:** CCR10 local regression was reported as **250 passing tests / 1,382 assertions**; this is not a CI guarantee for every environment, PHP version or later commit. Run the tests after each code change and record actual results.

## 5. Role-based manual UAT

Follow [WORKFLOWS.md](WORKFLOWS.md). Minimum coverage:

1. Admin can create a synthetic record, but **not** issue unauthorized company approvals.
2. Assigned SME can view and edit authorized draft; unrelated accounts cannot.
3. Independent reviewer can review an explicitly assigned item; creator cannot impersonate reviewer.
4. Questionnaire/evidence mismatch is blocked and unreleased questions remain hidden.
5. Knowledge metadata QA review does not grant source access or AI eligibility.
6. Synthetic AI human review does not modify the actual SME response, action execution, or release status.

## 6. Git checkpoint workflow

```bat
git status --short
git diff --check
git diff --stat
```

Review diff paths and any newly created files. **Stage explicit paths only** — never use `git add .` for controlled project patches.

```bat
git add README.md
git diff --cached --check
git diff --cached --stat
```

Adjust paths to the actually intended files; the example stages documentation only. Commit/push after tests, reviews and a verified clean scope. Installer backup folders and local data should be excluded from Git; never commit `.env`, secrets, database exports or proprietary documents.

## 7. Deployment guardrail

The GitHub `main` branch, local WAMP database and Contabo UAT server are **separate environments**. A successful local test is not evidence of production security, validation or server deployment. Do not push migrations or deploy to Contabo without an explicit deployment plan including data backups, migration inspection, secrets/TLS review, health checks and rollback steps.

## 8. Troubleshooting

| Symptom | First check |
| --- | --- |
| 404 page | `php artisan route:list --name=ccr`; route URL and middleware; use sidebar |
| 403 page | Active account, role, assigned record and controller policy |
| Database error | Active DB connection, WAMP MySQL service, local `.env` and migration status |
| Blade error | `php artisan view:clear`, re-run targeted feature test |
| Migration fails mid-create | Examine migration/DDL and local table state **before** retrying; avoid destructive resets |
| AI response appears simulated | Expected: `CCR_AI_MODE=simulated` and external processing disabled |
| Wrong data in browser | Check correct local database, current assigned user and synthetic test record IDs |

For security concerns, follow [SECURITY.md](../SECURITY.md) rather than opening public issues containing sensitive data.
