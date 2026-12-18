# RegAtlas / CMSoftware — Regulatory Impact & Change Control Platform

> **Development status — 19 December 2026**  
> **Git baseline:** [`2f9cf4e`](https://github.com/MuzzamilAKhan/rcc-iar-system/commit/2f9cf4e) on `main` (CCR10)  
> **Last reported local regression:** **250 tests, 1,382 assertions passing**; migration and browser UAT completed for the CCR10 synthetic workflow.  
> **Environment:** local WAMP development/UAT. **Not validated for production use; no automatic Contabo deployment.**

**RegAtlas** is the current user-interface brand; **CMSoftware** describes the intended client-facing medical-device change-control product. The repository retains the legacy name `rcc-iar-system`. Branding and deployment naming changes require a separate decision.

This is a **Laravel-based regulatory intelligence workspace** combining a Product Registry, an existing Regulatory Impact Assessment (IAR) workflow, and a developing **Change Control Record (CCR)** workflow. It is designed to support traceability, role-specific assessments, controlled evidence and human decisions; it does **not** replace qualified regulatory, quality or signatory judgment.

**Safety boundary:** A technically reviewed questionnaire, source-evidence record, knowledge metadata entry, AI draft or CCR readiness report **never** grants company approval, implementation authorization, questionnaire activation, permitted AI use or market release. Formal signatory decisions and validation remain independent responsibilities.

## Explore this README

- [At a glance](#at-a-glance)
- [Architecture](#architecture)
- [Roles and workspaces](#roles-and-workspaces)
- [End-to-end workflow](#end-to-end-workflow)
- [Implemented features and actual limits](#implemented-features-and-actual-limits)
- [Interactive walkthroughs](#interactive-walkthroughs)
- [Data model and source-of-truth boundaries](#data-model-and-source-of-truth-boundaries)
- [Local development](#local-development)
- [Testing and UAT](#testing-and-uat)
- [AI safety and configuration](#ai-safety-and-configuration)
- [Security, governance and deployment](#security-governance-and-deployment)
- [Roadmap and outstanding client requirements](#roadmap-and-outstanding-client-requirements)
- [Repository map](#repository-map)

## At a glance

| Area | State at `2f9cf4e` | Important qualification |
| --- | --- | --- |
| Authentication, active users, roles, permissions | **Implemented** | Authorization also applies per record and endpoint. |
| Product Registry and controlled import workflows | **Implemented foundation** | Review operating data, account provisioning and production controls before use. |
| IAR: drafts, product linkage, country assignment, assessor responses, reminders | **Implemented foundation** | Reminder outbox/preview ≠ verified SMTP delivery. |
| CCR intake, 16 impact areas, assigned SME drafts and review | **Implemented** | SME review ≠ formal CCR approval. |
| CCR country-level regulatory screening and human review | **Implemented foundation** | Legal/regulatory pathway completeness and company approval still require qualified validation. |
| CCR action register, evidence, implementation planning | **Implemented foundations** | Proposed/planned ≠ executed/completed. |
| QA/CRB governance, ballot and authorization readiness | **Partial / restricted governance** | No end-to-end approved implementation or market-release state machine. |
| Questionnaire catalog, revisions, QA technical review, source metadata | **Implemented metadata workflows** | **No formally released questionnaire**, no operational SME questionnaire binding. |
| Questionnaire-to-SME availability, eligibility and candidate snapshot | **Read-only previews** | Computed manifest is not a stored or signed assignment snapshot. |
| Knowledge Base document register, versioning, independent QA review | **Metadata-only** | No confidential file ingestion, authenticated source text or AI retrieval. |
| AI draft generation + independent human review (CCR10) | **Synthetic sandbox MVP** | Default `SIMULATED`; no verified citations, live evidence-based regulatory decisions or downstream action. |
| Controlled documents, formal approval, execution, closure, production validation | **Pending / incomplete** | Requires client policy, independent authorized signatories, verified rights, risk review and formal UAT. |

The table reflects **implemented software capabilities**, not percent contractual completion or quality-system validation. Consult Laravel migrations, route definitions and feature tests for precise current behavior.

## Architecture

### High-level component map

```mermaid
flowchart TD
    UI[RegAtlas UI<br/>Blade / Livewire / Vite] --> AUTH[Laravel authentication<br/>Active-user and Spatie RBAC]
    AUTH --> APP[Route + controller layer<br/>Record-level authorization]
    APP --> REG[Product Registry / imports]
    APP --> IAR[IAR assessments / reminders]
    APP --> CCR[CCR assessments / regulatory / actions]
    APP --> Q[Questionnaire catalog + metadata reviews]
    APP --> KB[Knowledge metadata register]
    APP --> AI[CCR10 synthetic draft sandbox]
    REG --> SQL[(Application database)]
    IAR --> SQL
    CCR --> SQL
    Q --> SQL
    KB --> SQL
    AI --> SQL
    APP --> AUDIT[(Audit / notifications / email outbox)]
    AI -. disabled by default .-> EXT[Optional external AI provider<br/>fixed synthetic inputs only]
    KB -. not implemented .-> RAG[Future secure, licensed source retrieval]
    RAG -. NOT CONNECTED .-> AI
```

**Design principles:** server-side role and record checks; independent human review; immutable/versioned reference metadata where provided; fail-closed release and implementation gates; explicit jurisdiction and evidence provenance; no implicit transfer of approval between modules. **IAR and CCR are separate lifecycles**, even when both reference the Product Registry.

### Trust boundaries

```mermaid
flowchart LR
    SUB[Human input / source assertion] --> D[Draft metadata or response]
    D --> REV[Independent technical review]
    REV --> CHECK[Readiness / blocker reports]
    CHECK -. never auto-promotes .-> APP[Formal company authorization<br/>NOT IMPLEMENTED END-TO-END]
    APP -. future, controlled process .-> EXEC[Authorized implementation / closure<br/>NOT IMPLEMENTED END-TO-END]
    AI[Simulated AI suggestion] --> HUMAN[Human-controlled separate draft]
    HUMAN --> REV
    AI -. cannot write .-> EXEC
```

An `approved` or `released` label must never be inferred from `reviewed`, `technically_reviewed`, `verified` **metadata**, a passing test, or an AI-generated suggestion.

## Roles and workspaces

The exact privileges depend on authorization policy and record ownership. The table below is a guide to currently tested workflows, not a substitute for middleware and controller checks.

| Role | Typical access |
| --- | --- |
| **Super Admin** | Users/master-data administration, questionnaire and knowledge **metadata** management, selected independent technical review queues, governance readiness. Super Admin status does not itself confer actual company signatory authority. |
| **Global RA** | CCR initiation/owner workflows and configured IAR or regulatory responsibilities, subject to per-record restrictions. |
| **Local RA / assigned SME** | Assigned assessment draft, submission, questionnaire availability/readiness preview and CCR10 sandbox drafts scoped to their assignment. |
| **QA Reviewer** | Explicitly assigned questionnaire, evidence, knowledge-metadata and policy technical reviews; not automatic formal approval. |
| **CRB Member** | Configured governance/membership and restricted ballot previews where enabled; no implicit authorization from membership. |
| **Master Data Manager** | Authorized master-data/product import functions. |
| **Read-only Reviewer** | Read-only views within applicable permissions; no draft or approval permissions by default. |

**Navigation:** Most links are surfaced through the left-hand RegAtlas sidebar. The sidebar is not the security control; direct URLs must independently enforce identity, role, ownership and state.

## End-to-end workflow

### Target CCR process and present coverage

```mermaid
flowchart TD
    A[Create draft CCR and link products] --> B[16-area impact selection]
    B --> C[Assign area SMEs]
    C --> D[SME drafts + independent review]
    B --> E[Mandatory market-specific RA screening]
    E --> F[RA drafts + independent review]
    D --> G[Actions, document trace and proposed plans]
    F --> G
    G --> H[QA / CRB readiness and governance checks]
    H --> I{Formal company approval?}
    I -->|Not implemented end-to-end| X[BLOCK: no implementation permission]
    I -. future authorized decision .-> J[Controlled implementation + evidence]
    J -. future .-> K[Final verification, closure and market gates]
    Q[Questionnaire library + source metadata] -. read-only availability .-> D
    KB[Knowledge metadata register] -. no retrieval or document content .-> D
    AI[CCR10 simulated draft] -. human draft only; no SME write .-> D
```

**Current result:** Intake, impact decisions, assignments, human draft/review, regulatory screening foundations, proposed actions and several readiness reports can be exercised locally. **Formal approval, authorized implementation and closure are not completed** merely because the upstream screens exist.

### Questionnaire lifecycle (current)

```mermaid
stateDiagram-v2
    [*] --> Draft: Super Admin creates immutable version
    Draft --> Submitted: Assign independent QA reviewer
    Submitted --> Reviewed: Technical metadata review
    Submitted --> Returned: Correction required
    Returned --> NewVersion: Create replacement version
    Reviewed --> Blocked: Release prerequisites still missing
    NewVersion --> Draft
    Blocked --> [*]: No operational SME binding / activation
```

Technical QA `REVIEWED` status and source evidence `VERIFIED` are **not** formal content approval, licensing clearance or authorization for SME/AI use.

### CCR10 synthetic draft lifecycle (current)

```mermaid
stateDiagram-v2
    [*] --> Draft: Assigned SME creates synthetic suggestion
    Draft --> Draft: Human independently edits own fields
    Draft --> Submitted: Submit complete human version
    Submitted --> Reviewed: Super Admin technical review
    Submitted --> Returned: Super Admin returns
    Reviewed --> [*]: Recorded technical review only
    Returned --> [*]: No automatic reapproval or SME write
```

Original simulated suggestion stays separate from human-authored answer, conclusion, rationale and actions. It does not update `ccr_sme_responses` or any CCR approval record.

## Implemented features and actual limits

### Foundation: accounts, Product Registry and IAR

- Active-user access, role/permission checks, user provisioning and audit history.
- Product/SAP master data, country registrations, controlled import preview/issues/approval, mapping and export.
- IAR: product-linked draft, creator and assessor scopes, qualified country submission with explicit exceptions, assigned assessor drafts, reminder preview/read status, email outbox preparation.
- **Not a claim of automatic email dispatch**, external regulatory filing or production certification.

### CCR1–CCR6: change control core and governance

- **CCR1–3:** draft CCR, product linkage, 16 cross-functional areas, justified exclusions, SME assignments, response drafts, submit/return/review and audit.
- **CCR4:** per-market regulatory screening, RA draft assignment and independent review, unresolved market restrictions.
- **CCR5:** proposed actions, owners/dependencies, document traceability, evidence metadata review, implementation plan drafts and read-only readiness checks.
- **CCR6:** preliminary QA, CRB membership/quorum/ballot governance, SOP authorization-policy drafts, evidence metadata/revision checks, and release blockers. These are **not a fully active approved/execution state machine**.

### CCR7: controlled questionnaire governance

- 16-area catalog; manually created immutable versions; comparison; independent QA technical review.
- Source metadata evidence drafts, independent metadata verification/return, audit checks, stale-version and mismatch detection.
- Release readiness and 12-point governance prerequisites matrix.
- **No formal questionnaire content release, AI eligibility or automated SME assessment from unreleased questions.**

### CCR8: questionnaire/SME connection

- Assigned SME sees **area-scoped availability metadata**, a release eligibility report and a computed candidate manifest/checksum.
- No question-text exposure, no persisted immutable assignment binding, no content-based SME questionnaire execution.

### CCR9: controlled knowledge metadata register

- Super Admin creates revisioned document metadata (type, jurisdiction, area, source reference, rights assertion, confidentiality, access scope).
- Independent assigned QA records technical review or return; audit records and immutable historical version metadata.
- **No binary document storage, full-text extraction, rights validation, licensing clearance, vector index, retrieval or source authentication**. Technical metadata review does not make source text usable by AI.

### CCR10: synthetic AI assessment sandbox

- Assigned SME generates a separate deterministic synthetic suggestion, saves human edits, submits for independent Super Admin technical review; reviewer can record `reviewed` or `returned`.
- **Default `SIMULATED` origin:** no real model call, no verified citations and no real source retrieval.
- Optional provider adapter code is **disabled by default**, local/testing-only and restricted to a fixed fictional scenario if expressly configured. It is **not** a safe/approved pipeline for client documents.
- Five attempted draft generations per SME assignment per UTC day; server-side access/state guards and audit metadata. Do not rely on application throttling alone for cost/security protection if external calls are ever authorized.
- Existing SME draft, review, IAR, CCR status, registry and actions remain independently controlled.

## Interactive walkthroughs

<details>
<summary><strong>Flow 1 — Global RA: start a change and assign SME assessments</strong></summary>

1. Sign in with an authorized Global RA account.
2. Open **Change control** → **New assessment / Change Controls**; create a *draft* and link registered products.
3. Record all 16 applicability decisions, including reasons for material exclusions.
4. Assign active SMEs only to selected areas; follow existing review and audit rules.
5. Review market-specific regulatory screening and proposed actions independently.
6. Stop at authorization/readiness blockers; **do not treat reports as approval to execute**.

Useful entry: [`/change-controls`](http://localhost/rcc-iar-system/public/change-controls).

</details>

<details>
<summary><strong>Flow 2 — Local RA / SME: answer an assigned area</strong></summary>

1. Open **My CCR assessments** from the sidebar.
2. Choose **Open SME workspace** for an assigned area, e.g. *Manufacturing*.
3. Review the starter screening question and **Controlled questionnaire availability** metadata.
4. Open **Questionnaire release eligibility & assignment preview** to inspect blockers; it is not a released questionnaire.
5. Enter a human answer, impact conclusion, rationale and references; save and submit using the existing SME workflow.
6. If returned by a reviewer, use the established correction cycle. A reviewed assignment may be editing-locked.

Useful entry: [`/my/ccr-assessments`](http://localhost/rcc-iar-system/public/my/ccr-assessments).

</details>

<details>
<summary><strong>Flow 3 — Super Admin + QA Reviewer: questionnaire version and metadata governance</strong></summary>

1. **Super Admin → Questionnaire library** → create a synthetic draft for a specified impact area.
2. Reuse the same catalog code/area for a later immutable version; compare versions.
3. Submit the current version for independent QA technical review.
4. **QA Reviewer → Questionnaire reviews** → record technical decision or return.
5. **Super Admin → Source evidence register** → record *opaque metadata references* and submit matching metadata for independent QA.
6. Open **Source governance / release readiness** and the **Governance matrix**; inspect conflicts, stale revisions, source licensing and signatory blockers.
7. Expect **`NOT_RELEASED`** even after technical metadata reviews.

Useful entry: [`/admin/ccr-questionnaires`](http://localhost/rcc-iar-system/public/admin/ccr-questionnaires) (Super Admin only).

</details>

<details>
<summary><strong>Flow 4 — Super Admin + QA Reviewer: Knowledge Base metadata</strong></summary>

1. **Super Admin → Knowledge register** → enter an invented document code, source revision, jurisdiction and opaque repository reference.
2. Create v1 and submit it to an independent QA reviewer.
3. **QA Reviewer → Knowledge reviews** → record technical metadata review or return.
4. Save a new revision as v2 rather than overwriting v1.
5. Confirm records still say **NOT APPROVED / NOT AI ELIGIBLE**.

Useful entry: [`/admin/controlled-knowledge`](http://localhost/rcc-iar-system/public/admin/controlled-knowledge) (Super Admin only).

</details>

<details>
<summary><strong>Flow 5 — SME + Super Admin: CCR10 synthetic AI draft</strong></summary>

1. **Assigned Local RA → My CCR assessments → Open SME workspace → Synthetic AI draft workspace**.
2. Confirm the data is fictional and generate a **SIMULATED** suggestion (no real AI model by default).
3. Open the generated record. Compare the immutable suggestion with separate **human-controlled** fields.
4. Enter meaningful synthetic human answer, conclusion, rationale, actions and limitations; save.
5. Submit for **independent Super Admin technical review**.
6. **Super Admin → AI draft reviews** → record `REVIEWED` or `RETURNED` and rationale.
7. Verify the original SME response, CCR decision, source library and approval state remain unchanged.

No verified citations are produced by the simulator. `REVIEWED` is **not** a regulatory conclusion or approval.

</details>

## Data model and source-of-truth boundaries

```mermaid
erDiagram
    change_control_records ||--o{ ccr_impact_decisions : has
    change_control_records ||--o{ ccr_sme_assignments : assigns
    ccr_sme_assignments ||--o| ccr_sme_responses : records
    ccr_sme_assignments ||--o{ ccr_ai_assessment_drafts : sandbox_only
    ccr_questionnaire_versions ||--o{ ccr_questionnaire_questions : contains
    ccr_questionnaire_versions ||--o{ ccr_questionnaire_source_evidence : references
    ccr_kb_document_versions ||--o{ audit_logs : audit_by_entity
    change_control_records ||--o{ ccr_actions : proposes
```

*Simplified conceptual map; `audit_logs` uses polymorphic entity references rather than a real SQL foreign key. Check migrations for actual keys and column names.*

| Boundary | System of record | Notes |
| --- | --- | --- |
| CCR identity and change | `change_control_records` + related product/area tables | CCR status is independent from AI draft status. |
| SME assignment and response | `ccr_sme_assignments`, `ccr_sme_responses` | Do not auto-copy CCR10 human edits into the real SME response. |
| Questionnaire control | `ccr_questionnaire_versions`, questions, source-evidence records | Review and verification metadata ≠ release permission. |
| Knowledge metadata | `ccr_kb_document_versions` | No source document bytes or searchable corpus. |
| Synthetic AI drafts | `ccr_ai_assessment_drafts` | Sandbox-only, separate lifecycle and no source citations. |
| Audit, notifications, email preparation | `audit_logs`, `notification_logs`, `iar_email_outbox` | Email outbox ≠ sent message; audit does not prove company approval. |

## Local development

### Requirements

- PHP **8.2+** (matching `composer.json`; the established local WAMP setup uses PHP 8.3).
- Composer, Node.js/npm, supported MySQL or SQLite driver, and the Laravel-required PHP extensions.
- WAMP/Apache configuration matching the existing working application; Laravel 12, Blade/Livewire, Spatie Permissions and Vite/Tailwind are project dependencies.
- A dedicated **local** DB and application `.env`. `.env.example` defaults to SQLite; the current local WAMP environment has used MySQL. Never assume database names, secrets or credentials from this README.

### First-time local setup (only on a fresh, intended local environment)

```bat
cd /d C:\wamp64\www\rcc-iar-system
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Edit `.env` for the actual **local** DB, app URL and mail configuration. Then, only after reviewing the migration impact and backing up any existing DB:

```bat
php artisan migrate:status
php artisan migrate
npm run build
php artisan optimize:clear
php artisan route:list
```

> **Existing checkout warning:** Do **not** replace an already configured `.env` or rotate an existing app key; `copy` and `key:generate` above are exclusively for a new installation. Do not run `migrate:fresh`, destructive seeds or resets against client or shared data.

**Local browser base:** [`http://localhost/rcc-iar-system/public/`](http://localhost/rcc-iar-system/public/). Routes depend on roles and seed/test data. For local feature testing use dedicated **synthetic** accounts and records only.

### Common commands

```bat
cd /d C:\wamp64\www\rcc-iar-system
php artisan optimize:clear
php artisan migrate:status
php artisan route:list --name=ccr.ai
php artisan test --filter=CcrAiAssessmentSandboxTest
php artisan test
php artisan view:cache
npm run build
git status --short
git diff --check
```

### Safe code integration and Git checkpoints

1. Capture `git status --short` and `git log -1 --oneline`; require clean correct baseline before installing a patch.
2. Read and inspect the patch, explicit file list, and any migrations before execution; back up local state.
3. Apply locally; keep generated `.ccr*_backups/` directories out of version control.
4. Run focused tests, full regression, route/cache checks and **manual role-based browser UAT**.
5. Review `git diff --stat`, `git diff --check`, `git status --short` and `git ls-files --others --exclude-standard`.
6. `git add` **specific file paths only**, then `git diff --cached --check` and `git diff --cached --stat`.
7. Commit and push after reviewing intended changes. **Never use `git add .`** for sensitive projects.
8. **No Contabo/UAT deployment** without a separate, explicit deployment request, DB backup, migration plan, credentials/permissions review and rollback plan.

## Testing and UAT

**Last user-reported local regression at `2f9cf4e`:** `250 passed (1,382 assertions)`; five CCR10-specific tests with 49 assertions. All numbers are a **historical checkpoint**, not a live CI badge or claim that the repo has just been re-tested after later changes.

| Test category | Expected negative checks |
| --- | --- |
| Authentication and role restrictions | Guest/inactive/unassigned users cannot access restricted records. |
| Submission/review independence | Creator/assignee cannot act as their own independent reviewer where the workflow requires separation. |
| Lifecycle locking | Reviewed/submitted records do not accept unauthorized edits or repeated decisions. |
| Cross-record isolation | Other CCRs, areas and users' assignments cannot leak through guessed URLs. |
| Questionnaire and KB governance | Technical reviews and source metadata do not silently authorize release or AI use. |
| AI sandbox | No external call in default mode; no verified citations; no write to actual SME/CCR approval tables; five-draft limit. |
| Data/audit | Audit event metadata records transitions without logging private source content or API keys. |

### Local UAT smoke path

1. Super Admin creates/opens a synthetic draft CCR; Global/Local RA exercise their authorized views.
2. Assigned SME opens a Manufacturing area and checks unreleased questionnaire preview blockers.
3. Super Admin creates a synthetic Knowledge Base revision and submits it for independent QA metadata review.
4. Assigned SME creates a CCR10 `SIMULATED` draft, saves own rationale and submits to Super Admin.
5. Super Admin records technical review and checks original SME response is not changed.
6. Confirm no formal approval, release, implementation, market gate or AI-grounded citation was created.

## AI safety and configuration

Current [`config/ccr_ai.php`](config/ccr_ai.php) is deliberately disabled-by-default for external processing:

```dotenv
# Safe baseline: no real provider request
CCR_AI_MODE=simulated
CCR_AI_EXTERNAL_ENABLED=false
CCR_AI_SYNTHETIC_ONLY=true
CCR_AI_EXTERNAL_PROCESSING_AUTHORIZED=false
# CCR_AI_MODEL=  # Only if deliberately configuring an approved local test
# CCR_AI_API_KEY=  # Never commit credentials
```

- The default simulator is **deterministic**, not a trained AI assistant and not a real regulatory assessment.
- Do not enable external calls for real CCR details, patient data, confidential SOPs or licensed standards. A **fixed synthetic-only local adapter** is not production-ready AI ingestion.
- Any future evidence-grounded system must enforce source rights, document authenticity, revision/effective-date validity, jurisdiction, need-to-know access, provider retention/privacy controls, traceable citations and human quality review.
- Citations must refer to verified, accessible, revisioned source text—not guessed references or mere metadata. Do not transform `NO_VERIFIED_CITATIONS` into an approval flag.
- Human-authored values remain separate; no direct AI-driven execution, filing, company approval or device market-release actions.

## Security, governance and deployment

**Do not commit:** `.env`, passwords/keys, client SOPs, licensed standards, personal or patient data, private document contents, DB dumps, client-specific signatory records or proprietary assessment questions without explicit rights and review.

- Apply both navigation visibility and **server-side authorization**; audit user, entity, action, time and safe metadata.
- Cross-company isolation is **not guaranteed** solely by roles. Do not market this as a proven multi-tenant SaaS until tenant-scoped schema, permissions and cross-tenant tests exist.
- QA technical review, CRB readiness, source metadata review and company signatory authorization are different things.
- No claim of ISO 13485 / ISO 14971, FDA, EU MDR or UK MDR validation, regulatory clearance or production quality-system compliance should be made from code availability alone.
- Independently verify local environment, migrations, TLS, backups, secret handling, email delivery, application monitoring and deployment rollback before client UAT or production use.
- The Contabo instance is separate from the local/GitHub baseline. Do not assume it contains the current CCR schema or screens; **never run migrations or deploy to Contabo by default**.

## Roadmap and outstanding client requirements

The development stage labels below are **internal roadmap labels**, not a client acceptance certificate.

| Next workstream | Target outcome | Prerequisites |
| --- | --- | --- |
| **CCR11 — evidence-grounded AI foundation** | Secure source eligibility, citations/provenance, unsupported-claim detection, human verification | Approved content rights, source accuracy and access boundaries |
| Secure controlled document ingestion | Private revisioned files, integrity, retention, RBAC and lifecycle | Storage/retention/privacy/licensing decisions |
| Released questionnaires and SME version binding | Actual authorized question visibility and immutable assignment | Genuine company signatory policy, source rights, device/audience scope |
| Regulatory AI assessment expansion | Reviewed drafts for EU/GB/NI/US with qualified market applicability | Validated jurisdiction content and responsible RA sign-off |
| Formal QA/CRB authorization | Company-specific independent approval chain and auditable signatures | Approved SOP, delegations and genuine approver credentials |
| Controlled execution and closure | Completion evidence, verification, extensions, cancellation and market gates | Formal authorization, complete action controls and change validation |
| Production readiness | Security review, performance, backups, monitoring, formal client UAT, deployment | Client acceptance and explicit deployment authorization |

**Client requirements:** high-level intended capabilities are derived from the supplied change-control brief and related regulatory/SOP materials used during planning. These materials are **not included in this public repository** and are not available for automatic AI retrieval. Final gap analysis, regulatory interpretation and authorized SOP mapping require client approval; this README is not a substitute for an agreed requirements traceability matrix.

## Repository map

| Path | Responsibility |
| --- | --- |
| [`routes/web.php`](routes/web.php) | HTTP routes; named CCR/IAR endpoints and middleware. |
| [`app/Http/Controllers/`](app/Http/Controllers/) | Role-scoped web controllers and workflows. |
| [`app/Services/Ccr/`](app/Services/Ccr/) | CCR catalogs, readiness logic, AI sandbox generator and reports. |
| [`database/migrations/`](database/migrations/) | Definitive evolving schema, including CCR questionnaires, KB and synthetic AI drafts. |
| [`database/seeders/`](database/seeders/) | Role definitions and synthetic test seeders; review before executing. |
| [`resources/views/ccr/`](resources/views/ccr/) | CCR, SME, questionnaire, KB, AI sandbox and governance Blade pages. |
| [`resources/views/partials/regatlas-navigation.blade.php`](resources/views/partials/regatlas-navigation.blade.php) | Role-aware application sidebar and header. |
| [`tests/Feature/`](tests/Feature/) | Feature/regression tests for authorization, state transitions, audit and safety gates. |
| [`config/ccr_ai.php`](config/ccr_ai.php) | Default-disabled AI sandbox configuration. |

---

**Documentation maintenance:** when a phase is merged, update the **baseline commit, local test evidence, capabilities table, diagrams, URLs and roadmap** together. Do not report an untested local patch, simulated response, metadata verification or passed code test as a production approval.
