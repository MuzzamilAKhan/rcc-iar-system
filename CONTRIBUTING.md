# Contributing

[← Project overview](README.md) · [Local development](docs/DEVELOPMENT.md) · [Architecture](docs/ARCHITECTURE.md)

This codebase is a regulatory workflow **development project**. Contributions should favor correctness, explicit authorization and auditability over feature shortcuts. No contribution should be taken as proof of compliance, validated clinical/regulatory conclusions, or company approval.

## Before changing code

1. Check the current branch, working tree and last commit.
2. Identify the domain owner, relevant migration/schema and existing access-check patterns.
3. Keep the change narrowly scoped: avoid silently changing an unrelated CCR/IAR approval state.
4. Never add proprietary SOPs, purchased standards, passwords, API keys, real patient/device records or confidential signatory details to Git.

## Development checklist

- [ ] Inputs validated server-side; direct URL/ID access protected.
- [ ] Cross-role and cross-record negative access tests added.
- [ ] State transitions use expected-status checks, transactions and audit events.
- [ ] Reviewer independence enforced where required; technical review never equals release.
- [ ] No synthetic/AI data automatically overwrites human decision records.
- [ ] Relevant feature tests and full regression suite run locally.
- [ ] Blade views, routes and migrations verified against the intended local DB.
- [ ] `git diff --check` is clean; only explicit target files staged.
- [ ] Readme/architecture/workflows/roadmap updated for material behavior changes.

## Commit and review conventions

Prefer descriptive, scoped commits, for example `feat: Add read-only questionnaire eligibility preview`, `fix: Reject stale evidence revisions`, `docs: Document AI trust boundaries`. Review the staged diff before pushing. Use **explicit file paths**, not `git add .`.

If a task involves actual company approval policy, licensed content processing or deployment, obtain the requisite authorized review **outside GitHub code review** before enabling it.

## Test-first scenarios

A meaningful workflow change should have happy-path tests, unauthorized access tests, invalid state transition tests, and checks that downstream releases/approvals remain unchanged. See [manual browser workflows](docs/WORKFLOWS.md).
