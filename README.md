<div align="center">

# RegAtlas

### Regulatory intelligence · Medical-device change control · Human-governed AI

**A Laravel 12 platform exploring the engineering of traceable, role-aware regulatory workflows — from device impact assessment to controlled evidence and independently reviewed AI drafts.**

[![Laravel 12](https://img.shields.io/badge/Laravel-12-FF2D20?style=flat-square&logo=laravel&logoColor=white)](composer.json)
[![PHP 8.2+](https://img.shields.io/badge/PHP-%3E%3D8.2-777BB4?style=flat-square&logo=php&logoColor=white)](composer.json)
[![Blade & Livewire](https://img.shields.io/badge/UI-Blade%20%2B%20Livewire-4F46E5?style=flat-square)](resources/views/)
[![Development build](https://img.shields.io/badge/Status-Active%20development-F59E0B?style=flat-square)](#project-status)

[Explore architecture](docs/ARCHITECTURE.md) · [Follow user journeys](docs/WORKFLOWS.md) · [Run locally](docs/DEVELOPMENT.md) · [See the roadmap](docs/ROADMAP.md)

</div>

---

> [!IMPORTANT]
> **Engineering prototype / local UAT — not a validated medical-device quality or regulatory decision system.** Current AI assessment behavior defaults to a **deterministic simulator**, not evidence-grounded regulatory AI. Technical review, metadata verification and readiness reports never confer company approval, implementation authorization or market release.

## The problem

Medical-device change control crosses disciplines: a change to one material or supplier can require design, biological safety, manufacturing, risk, documentation and country-specific regulatory assessment. The difficult part is not just collecting answers; it is preserving **who assessed what, against which revision, for which product and market, with which evidence, under which authority**.

RegAtlas brings these concerns into a coherent, testable workflow. The UI currently carries the **RegAtlas** brand; **CMSoftware** is the intended client-facing product name. The repository remains `rcc-iar-system` to avoid breaking existing references.

## What you can explore

| Domain | Working capabilities | Boundary |
| :--- | :--- | :--- |
| **Identity & Product Registry** | Active-user access, role-scoped workflows, device/product and country-registration records, controlled imports | Live account/data governance still requires validation |
| **Regulatory Impact Assessment (IAR)** | Drafts, product linkage, assessor routing, country exceptions, reminders and outbox preparation | Outbox creation is **not** confirmed email delivery |
| **Change Control (CCR)** | Change intake, **16 impact areas**, SME assignment, drafts, independent human review, regulatory screening | Review is not a formal company authorization |
| **Actions & governance** | Proposed actions, document/evidence traceability, QA/CRB preliminary checks, ballots and readiness reports | Actual controlled implementation and closure remain incomplete |
| **Controlled questionnaires** | Immutable draft versions, technical QA review, source evidence, release blockers, SME area-specific **read-only** previews | No authorized release or operational questionnaire binding |
| **Knowledge metadata** | Document revisions, jurisdiction, confidentiality, source-rights assertions and independent metadata review | No controlled binary ingestion or AI retrieval |
| **AI draft sandbox** | Deterministic synthetic suggestions, distinct human edits, submission, independent technical review and audit | **No verified citations**, no autonomous decision, external processing off by default |

**Last reported local checkpoint:** `2f9cf4e` (CCR10), **250 tests / 1,382 assertions passed**. This is historical local test evidence, **not** a live CI status or production validation. Documentation presentation may advance independently of application code.

## System at a glance

```mermaid
flowchart LR
    subgraph Actors["People & responsibilities"]
        OWNER["CCR owner / administrator"]
        SME["Assigned SME / RA"]
        QA["Independent QA / reviewer"]
    end
    subgraph Domain["RegAtlas · Laravel application"]
        REG["Product registry & IAR"]
        CCR["Change-control record"]
        IMP["Impact areas & market screens"]
        ASMT["SME assessments & actions"]
        GOV["Reviews & governance reports"]
        LIB["Questionnaire / knowledge metadata"]
        AI["Synthetic AI draft sandbox"]
    end
    OWNER --> CCR
    REG --> CCR --> IMP --> ASMT --> GOV
    SME --> ASMT
    QA --> GOV
    LIB -. "read-only availability / blockers" .-> ASMT
    AI -. "advisory draft only" .-> SME
    GOV --> STOP["Formal execution/release: blocked pending authorized process"]
    classDef blocked fill:#fff4e5,stroke:#b7791f,color:#8b4c08
    class STOP blocked
```

<details>
<summary><strong>Explore the technical architecture</strong> — boundaries, modules, persistence and test strategy</summary>

This is a Laravel monolith using **Blade / Livewire**, server-side authorization and relational MySQL schemas in the local WAMP setup. Controllers own HTTP input and access checks; CCR services calculate catalog/readiness logic; migrations define versioned/audited records; feature tests exercise workflow guards. The architecture is evolving, not currently a proven multi-tenant service.

**[Read the complete architecture →](docs/ARCHITECTURE.md)**

</details>

## Follow a workflow

```mermaid
flowchart TD
    A["Record a proposed change"] --> B["Link product / registered markets"]
    B --> C["Determine applicable impact areas"]
    C --> D["Assign SME and regulatory reviewers"]
    D --> E["Capture draft answers, rationale and evidence"]
    E --> F{"Independent review"}
    F -->|Return| E
    F -->|Technically reviewed| G["Action & governance readiness"]
    G --> H{"Company authorization and source rights?"}
    H -->|Not established| I["No operational release"]
    H -.->|Future approved process| J["Controlled execution / closure"]
    classDef pending fill:#fff4e5,stroke:#b7791f,color:#8b4c08
    class I,J pending
```

The **solid edges** describe implemented workflow foundations at different levels of maturity. The **dotted future edge** is not implemented approval/implementation functionality.

<details>
<summary><strong>01 · SME & regulatory assessment</strong></summary>

An assigned SME opens **My CCR assessments**, reviews a starter screening question and saves an evidence-referenced human draft. The page also reports questionnaire availability **without showing unreleased controlled questions**. See [SME journey](docs/WORKFLOWS.md#1-sme-assessment-and-independent-review).

</details>

<details>
<summary><strong>02 · Questionnaire governance</strong></summary>

A Super Admin creates a versioned draft; an independent QA reviewer performs technical metadata review; source evidence and release-prerequisite reports reveal blockers. **`REVIEWED` does not mean `RELEASED`.** See [questionnaire journey](docs/WORKFLOWS.md#2-controlled-questionnaire-lifecycle).

</details>

<details>
<summary><strong>03 · Knowledge catalog</strong></summary>

Create immutable *metadata-only* revisions, assign an independent reviewer, then record a technical decision. Source rights are assertions, not proof of licensing. No document upload or AI retrieval is enabled. See [knowledge journey](docs/WORKFLOWS.md#3-controlled-knowledge-metadata).

</details>

<details>
<summary><strong>04 · Synthetic AI with human oversight</strong></summary>

An assigned SME generates a **simulated** suggestion, authors an independent answer/rationale/actions, and submits it for Super Admin technical review. Generated text and human edits remain separate. This never writes actual SME decisions or grants approval. See [AI journey](docs/WORKFLOWS.md#4-synthetic-ai-assessment-sandbox).

</details>

## Engineering decisions

| Principle | How it is reflected in the code |
| :--- | :--- |
| **Human accountability** | Decision-making stays with authorized humans; technical review is explicitly distinct from approval. |
| **Fail-closed by default** | Unreleased questionnaires are not exposed to SMEs; AI external processing is disabled unless explicitly configured. |
| **Immutable history** | Controlled questionnaire/knowledge revisions and generated suggestions preserve reviewable provenance. |
| **Least privilege** | Active-account, role and assignment-specific server-side access checks; hiding a menu item is not a security boundary. |
| **Observable transitions** | Audit events, explicit state changes, reviewer identities and rationales; private content should not appear in audit metadata. |
| **Evidence before confidence** | Source mismatches, missing rights and absent citations are treated as blockers, not inferred authorization. |

**Deep dives:** [Architecture & decisions](docs/ARCHITECTURE.md) · [Security boundaries](SECURITY.md) · [Scope / gaps](docs/ROADMAP.md)

## Quick start · Windows / WAMP

Prerequisites: **PHP ≥ 8.2, Composer, Node.js/npm, MySQL**, and a configured **local-only** database. The checked-in `.env.example` defaults to SQLite; the existing WAMP deployment uses a separately configured local MySQL database.

```bat
cd /d C:\wamp64\www\rcc-iar-system
composer install
npm install
npm run build
php artisan optimize:clear
php artisan migrate:status
php artisan test
```

> [!CAUTION]
> Review `.env`, the target database and pending migrations **before** running `php artisan migrate`. Do not run destructive seed/reset commands, push secrets, or deploy to Contabo as part of routine development.

<details>
<summary><strong>First-time installation, routes, role-based UAT and troubleshooting</strong></summary>

See the step-by-step [Local development guide](docs/DEVELOPMENT.md). It includes environment separation, safe migrations, test commands, useful named routes, and the Git checkpoint workflow.

</details>

## Project status

**Actively developed / local UAT.** The latest documented application milestone is **CCR10** (`2f9cf4e`), including a sandboxed **synthetic** AI draft/human-review flow. The project is **not fully client-scope complete** and has not been presented as a validated production QMS, regulatory decision engine or approved multi-tenant SaaS.

**High-priority remaining work:** secured and licensed document ingestion, verified retrieval and citations, jurisdiction-scoped AI assessment, formal company release/signatory authority, immutable operational questionnaire bindings, controlled action execution and closure, security hardening and client validation.

Read the [implementation-status and delivery roadmap](docs/ROADMAP.md) for a separation of *implemented*, *partial* and *not yet delivered* functionality.

## Repository guide

| Start here | Find |
| :--- | :--- |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Components, domain boundaries, data model and design trade-offs |
| [`docs/WORKFLOWS.md`](docs/WORKFLOWS.md) | Role-based sequences and manual browser acceptance scenarios |
| [`docs/DEVELOPMENT.md`](docs/DEVELOPMENT.md) | Local setup, testing, safe Git workflow and URLs |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | Implemented capability map, limitations and next milestones |
| [`CONTRIBUTING.md`](CONTRIBUTING.md) | Coding, testing and PR expectations |
| [`SECURITY.md`](SECURITY.md) | Security disclosures and handling of confidential artifacts |
| [`routes/web.php`](routes/web.php) | HTTP route names / middleware |
| [`app/Services/Ccr/`](app/Services/Ccr/) | CCR domain/readiness services |
| [`tests/Feature/`](tests/Feature/) | Workflow and authorization regression tests |

---

<div align="center">

**Designed for traceable decisions, not automated approvals.**

*RegAtlas UI · CMSoftware product direction · Laravel engineering case study*

</div>
