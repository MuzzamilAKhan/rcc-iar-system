# Architecture & engineering decisions

[← Back to overview](../README.md) · [Workflows](WORKFLOWS.md) · [Run locally](DEVELOPMENT.md) · [Delivery roadmap](ROADMAP.md)

> **Scope:** Architecture as implemented/reported through the CCR10 application checkpoint (`2f9cf4e`). This is a Laravel monolith under active development; the diagrams are not a compliance certification or a claim of production validation.

## 1. Logical components

```mermaid
flowchart TB
    B["Browser · Blade / Livewire"] --> H["Laravel web routes & middleware"]
    H --> AUTH["Authentication · active-user guard · roles"]
    H --> C["HTTP controllers & request validation"]
    C --> S["CCR / IAR domain services"]
    C --> D[("Relational application DB")]
    S --> D
    C --> AUDIT["Audit and notifications"]
    AUDIT --> D
    S --> META["Questionnaire / knowledge metadata"]
    META --> D
    S --> SIM["Deterministic synthetic AI draft generator"]
    SIM --> D
    P["Optional external provider adapter"] -. "disabled by default; synthetic-only local testing" .-> SIM
    classDef restricted fill:#fff4e5,stroke:#b7791f,color:#8b4c08
    class P restricted
```

### Module boundaries

| Module | Primary responsibility | Implementation pointers |
| --- | --- | --- |
| Identity & permissions | Authentication, active-user checks, role-based menus and endpoint guards | `routes/web.php`, `app/Http/Controllers/`, `resources/views/partials/regatlas-navigation.blade.php` |
| Product Registry | Product/SAP and country registration, controlled import lifecycle | `app/Http/Controllers/`, `database/migrations/` |
| IAR | Product impact assessments, country routing, assigned assessors and reminder/outbox preparation | IAR controllers, routes and migrations |
| CCR intake & impact | Change record, product references, 16 assessment areas, rule-based prompts | `app/Services/Ccr/ImpactAreaCatalog.php`, CCR controllers |
| Cross-functional reviews | Assigned SME responses and independent reviews, regulatory screens, actions | `app/Http/Controllers/Ccr*`, `resources/views/ccr/` |
| Governance/readiness | QA/CRB preliminary governance, draft SOP/evidence lineage and blockers | `app/Services/Ccr/` |
| Questionnaire catalog | Immutable version drafts, independent technical review, source metadata, read-only SME availability | `ccr_questionnaire_*` migrations, controllers and views |
| Knowledge catalog | Document/version metadata, jurisdiction, confidentiality and metadata QA review | `CcrKnowledgeBaseController.php`, `ccr_kb_document_versions` migration |
| AI sandbox | Synthetic suggestion, human-authored text and independent technical decision | `CcrAiAssessmentController.php`, `CcrSyntheticAiDraftGenerator.php`, `config/ccr_ai.php` |

## 2. Data ownership & trust boundaries

```mermaid
flowchart LR
    REG[("Product & country registrations")] --> CCR[("CCR record & selected areas")]
    CCR --> SME[("SME assignment / response")]
    CCR --> MARKET[("Market screens / RA drafts")]
    CCR --> ACT[("Actions / evidence / governance")]
    Q[("Questionnaire versions & source metadata")] -. "read-only availability" .-> SME
    KB[("Controlled KB metadata")]
    SME --> AI[("Synthetic AI drafts · separate records")]
    AI -. "no automatic write-back" .-> SME
    KB -. "no source ingestion/retrieval" .-> AI
```

**Important distinctions**

1. **CCR ≠ IAR.** A change-control record and a regulatory impact assessment have different lifecycles; any link between them requires an explicit supported reference.
2. **Metadata ≠ document.** A source identifier, repository reference and revision are not proof the document was obtained, authenticated, licensed or approved.
3. **Technical review ≠ company release.** Independent reviewer decisions document technical metadata assessment, not a formal signatory's authorized decision.
4. **Computed snapshot ≠ binding.** The CCR8 SME candidate manifest/checksum is an on-demand diagnostic, not a persisted, signed questionnaire assignment.
5. **AI draft ≠ SME response.** CCR10 suggestions and human sandbox edits are stored separately from operational SME responses and approvals.
6. **Role permissions ≠ multi-tenancy.** Cross-company data isolation has not been validated; do not claim mature SaaS tenant isolation.

## 3. Typical state transitions

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Submitted: Assigned actor submits
    Submitted --> Reviewed: Independent technical review
    Submitted --> Returned: Review returned with reason
    Returned --> NewDraft: New revision / correction path
    Reviewed --> [*]: Metadata record complete
    note right of Reviewed
      Technical milestone only.
      No formal activation or AI eligibility.
    end note
```

Actual state names and correction semantics vary by module. Check each controller and migration before reusing a transition diagram as executable business policy.

### AI sandbox trust sequence

```mermaid
sequenceDiagram
    actor SME as Assigned SME
    participant App as Laravel CCR10 sandbox
    participant DB as Separate AI draft table
    actor Admin as Independent Super Admin
    SME->>App: Confirm synthetic-only evaluation
    App->>App: Validate assignment, draft state & daily limit
    App->>DB: Store simulated suggestion (immutable original)
    SME->>App: Edit human answer / rationale / actions
    App->>DB: Store human fields separately
    SME->>App: Submit technical draft
    App->>DB: Lock human edit state, audit transition
    Admin->>App: Review / return with rationale
    App->>DB: Record decision & reviewer metadata
    Note over App,DB: No write to final SME answer, CCR approval or market release
```

## 4. Safety and authorization design

- **Defense in depth:** authentication, active-user guard, role gate and record/assignment-level checks should all apply; navigation hiding alone is insufficient.
- **Controlled revisions:** protect previous questionnaire and knowledge versions; changes are new records with explicit provenance.
- **Independent review:** reviewer must not be the submitting/recording actor where role policies require separation; preserve decision reason and timestamps.
- **Transactional transitions:** wrap state changes, checks and audit writes in transactions; verify state inside locks to reduce races.
- **Negative UAT:** assert 403/409 behavior for unauthorized access, illegal transitions, version mismatch and missing rights.
- **Audit minimization:** record actor, entity, timestamp and safe metadata, but not API keys, confidential document bodies or arbitrary prompts.
- **Fail closed:** missing formal company release, source-rights clearance or allowed AI-use scope remains a blocker irrespective of technical metadata review.

## 5. Technical stack and maintainability

- **PHP:** `^8.2` per `composer.json` (local Windows WAMP installation is separately configured).
- **Framework:** Laravel `^12.0`, Laravel Fortify, Spatie Permission `^6.0`, Livewire.
- **UI/build:** Blade, Tailwind/Vite, JavaScript assets, `npm run build`.
- **Persistence:** migrations are definitive; local WAMP configuration uses MySQL. `.env.example` defaults to SQLite, and is not a guide to the existing live local database.
- **Tests:** PHPUnit / Laravel Feature tests for workflow transitions, authorization and security boundaries.
- **External integrations:** IAR mail/outbox is not proof of delivery; AI provider configuration is not proof of permitted production processing.

## 6. Architectural risks & planned evolution

| Risk/gap | Intended engineering work |
| --- | --- |
| Source rights and authenticity not established | Approved ingestion agreements, rights provenance, restricted storage and verifiable source revision chain |
| No evidence-grounded AI | Validated retrieval + source citations + unsupported-claim detection + human attestation |
| No finalized company signatory chain | Approved SOP delegation matrix, independent decisions, immutable release record and QA/CRB gates |
| No demonstrated tenant isolation | Explicit company key scoping, authorization policies, cross-tenant negative tests |
| Deployment/operational controls incomplete | Secrets, TLS, backup/rollback, tracing, performance, monitoring, client validation |

See [ROADMAP.md](ROADMAP.md) for capability status and [SECURITY.md](../SECURITY.md) for handling of private materials.
