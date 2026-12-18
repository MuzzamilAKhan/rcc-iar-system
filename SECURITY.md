# Security policy & disclosure guidance

[← Project overview](README.md) · [Architecture](docs/ARCHITECTURE.md)

## Status

This repository is under active development and is **not represented as validated production software**. No published support or security-maintenance SLA is established in this document.

## Reporting vulnerabilities

**Do not post vulnerabilities with exploit steps, secrets, private URLs, client information, patient data or proprietary documents in public GitHub issues or discussions.** Instead, use GitHub's private vulnerability reporting mechanism **if enabled for this repository**, or a pre-existing authorized private maintainer contact channel. If neither is available, request a secure contact channel without sharing the vulnerability details publicly.

Please include the affected commit/component, observed behavior, safe reproduction using synthetic data, and likely impact. Do not access records you are not explicitly authorized to test.

## Sensitive data rules

- Never commit `.env`, passwords, API keys, database snapshots, purchased standards, company SOP text or patient-related data.
- Never send genuine CCR/SOP/clinical information to an external AI provider unless company/data processing and licensing approvals explicitly permit it.
- Use synthetic UAT datasets (`TEST-*` identifiers) and minimize contents of logs/audit records.
- Require active-account and per-record access checks server-side; sidebar visibility is not sufficient.
- The Knowledge Base is presently **metadata-only**; a technical review is not authentication, source-license approval or permission to retrieve content.
- Synthetic AI drafts are unverified and non-authoritative; technical review is not an operational approval.
- Confirm TLS, DB backups, migration rollback strategy, rate limiting, monitoring and secrets before any client UAT or production deployment.

## Deployment separation

Local WAMP, GitHub and Contabo are separate environments. Do not assume the server is on the same commit or migration batch, and never deploy by default. Deployment needs explicit authorization, state verification and rollback planning.
