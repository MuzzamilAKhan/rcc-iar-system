# Delivery status & engineering roadmap

[← Back to overview](../README.md) · [Architecture](ARCHITECTURE.md) · [Workflows](WORKFLOWS.md)

> **Basis:** latest documented application checkpoint **CCR10 / `2f9cf4e`**. Technical availability ≠ contractual acceptance. This page explicitly separates local capability, production readiness and unimplemented client outcomes.

## Capability map

| Area | Current state | Meaning / remaining work |
| --- | --- | --- |
| Identity & roles | **Implemented foundation** | Operational provisioning, security hardening and tenant isolation not proven |
| Product Registry + controlled imports | **Implemented foundation** | Real product data governance and access scoping require review |
| Regulatory IAR | **Implemented foundation** | Full delivered-email / scheduler / regulatory validation not assumed |
| CCR initiation + 16-area screening | **Implemented** | Applicability hints are rule-based, not definitive regulatory decisions |
| SME assignments + human review | **Implemented** | Technical reviews do not authorize actual changes |
| Market-specific regulatory drafts | **Implemented foundation** | Final pathway rules, company validation, human RA authorization remain |
| Proposed actions and evidence | **Partial** | Controlled execution, completion verification and closure incomplete |
| QA/CRB governance/readiness | **Partial** | Formal company signatory chain not operationally established |
| Questionnaire versioning and source metadata QA | **Implemented metadata workflow** | Licensed/question content release and operational SME binding not available |
| SME questionnaire eligibility/snapshot preview | **Read-only only** | No persistent binding, activation or released questionnaire question text |
| Knowledge Base register | **Metadata workflow only** | No private binary ingestion, text search, validated RAG corpus or permitted AI use |
| CCR10 AI suggestion + independent review | **Simulated MVP** | No verified citations or production external AI data processing |
| Fully approved implementation / market release | **Not delivered** | Client-approved authority, release gates and validation required |
| Final closure/effectiveness checks | **Not delivered** | Detailed executed evidence and closure state machine required |
| Production validation / multi-tenant security | **Not established** | Security, UAT, performance, SOP validation, controls and deployment plan |

## Near-term milestones (proposed)

```mermaid
flowchart LR
    A["CCR10 · Synthetic sandbox"] --> B["CCR11 · Evidence and citation provenance"]
    B --> C["Private licensed-source ingestion"]
    C --> D["Validated source-grounded AI drafts"]
    D --> E["Human regulatory review & signatory governance"]
    E --> F["Controlled execution, verification & closure"]
    F --> G["Security validation & client acceptance"]
    classDef current fill:#e9f8ef,stroke:#15803d,color:#14532d
    class A current
```

### CCR11 — evidence-grounded assessment foundation

Design source eligibility, provenance records, citation linking, freshness/revision checks and unsupported-claim handling. Start with **synthetic non-confidential** evidence. Do not claim actual validated RAG until content has been securely and lawfully ingested.

### Controlled source ingestion & retrieval

Implement private document storage, checksums, indexing, revision lineage, jurisdiction and document-use rights, access control, retention and audit. Licensed standards and client SOPs must not be used without contractual permission, authentication and provider-processing clearance.

### Company-authorized release and bindings

Formal questionnaire release, approval signatures and version-to-SME bindings require a real approved delegation/SOP policy. The current `REVIEWED` / `TECHNICALLY_REVIEWED` flags cannot be reused as operational authorization.

### Regulatory AI, execution and closure

Jurisdiction-aware drafts for EU/GB/NI/US and other relevant markets need evidence sources, qualified RA review and controlled decision gates. Completed action evidence, risk controls, document updates, extensions, cancellations and final closure require further modeling and testing.

### Production readiness

Plan for secrets, TLS, backup/restore, data privacy, input/output security, rate limits, audit integrity, role segregation, cross-record and cross-tenant testing, performance, accessibility, monitoring, rollback and qualified client UAT. Contabo UAT must remain separate until explicitly authorized for deployment.

## Acceptance approach

A milestone counts as implemented when code and local tests prove its claimed behavior; it counts as **client-accepted** only with agreed requirements, approved SOP mapping, tested role boundaries and documented business UAT; it counts as **production-ready** only after operational/security/regulatory validation. These are three distinct gates.

This repository does not contain proprietary client requirements files, licensed standards, SOPs or private signatory matrices. Never expose them merely to make documentation appear complete.
