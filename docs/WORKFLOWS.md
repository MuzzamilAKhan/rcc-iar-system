# User journeys & acceptance walkthroughs

[← Back to overview](../README.md) · [Architecture](ARCHITECTURE.md) · [Development](DEVELOPMENT.md)

These are **explorable workflow narratives**, not client-specific operating procedures. All sample values must be synthetic. UI navigation labels are from the CCR10 development checkpoint; the selected role and local data determine what is visible.

## 1. SME assessment and independent review

```mermaid
flowchart TD
    A["CCR draft + impact decisions"] --> B["Assign an SME to selected area"]
    B --> C["SME · My CCR assessments"]
    C --> D["Starter screening and human draft"]
    D --> E["Submit human assessment"]
    E --> F{"Independent review"}
    F -->|Returned| D
    F -->|Technically reviewed| G["Assessment read-only / governance progress"]
    G --> H["Not a formal CCR approval"]
```

<details open>
<summary><strong>Browser checks</strong></summary>

1. Log in using an **assigned** Local RA/SME test account. Navigate to **My CCR assessments** and open the assigned area.
2. Confirm the starter screening question matches the area's intended scope; record a synthetic answer, rationale and dummy evidence reference.
3. On the same screen, confirm the **Controlled questionnaire availability** panel does not reveal unreleased question text.
4. Submit the draft, then inspect the independent review interface with an authorized reviewer account.
5. Confirm a returned/reviewed transition has an actor and rationale; previously reviewed assessments are not silently editable.
6. Verify unassigned users cannot access the same assessment by guessing its ID (expected: forbidden).

</details>

## 2. Controlled questionnaire lifecycle

```mermaid
flowchart LR
    D["Admin creates versioned DRAFT"] --> S["Submit to QA"]
    S --> R{"Technical review"}
    R -->|Returned| C["New corrected draft version"]
    R -->|Reviewed| E["Source-evidence metadata register"]
    E --> V["Independent metadata verification"]
    V --> M["Read-only release matrix"]
    M --> N["NOT_RELEASED"]
    C --> S
```

<details>
<summary><strong>Admin / QA steps and expected blockers</strong></summary>

1. **Super Admin → Questionnaire library:** create an immutable draft (for example, catalog `TEST-DESIGN`, version 1).
2. Create version 2 under the same catalog code; verify version 1 is unchanged.
3. Assign an independent QA reviewer and inspect version comparison in **Questionnaire reviews**.
4. Record synthetic source evidence, including a matching and deliberately mismatching source revision. The mismatching reference must be blocked from positive metadata submission.
5. Run **Source governance readiness** and **Release prerequisites & governance matrix**.
6. Confirm absence of company signatory authorization, licensed source rights and binding: **NOT_RELEASED**, no activation button, no AI use.
7. Check an SME area's read-only eligibility preview: it must not interpret a technical review as an operational assignment.

</details>

## 3. Controlled knowledge metadata

```mermaid
stateDiagram-v2
    [*] --> DRAFT
    DRAFT --> SUBMITTED: Super Admin assigns QA
    SUBMITTED --> TECHNICALLY_REVIEWED: Independent technical metadata review
    SUBMITTED --> RETURNED: Reviewer records reason
    TECHNICALLY_REVIEWED --> [*]
    note right of TECHNICALLY_REVIEWED
      NOT approved knowledge text.
      NOT AI retrieval eligible.
    end note
```

<details>
<summary><strong>Version and access tests</strong></summary>

1. **Super Admin → Knowledge register → New revision.** Use `TEST-KB-DESIGN`, `TEST-SOP-001`, `Rev A`, EU, impact area `design`, and a non-secret repository reference.
2. Save draft, submit to a different active QA user, then use **Knowledge reviews** to inspect/record a technical decision.
3. Create a new version under the same document code with `Rev B`; confirm original version is unchanged.
4. Verify unauthorized users receive forbidden response for content they cannot access; audit history should not expose private document bodies.
5. Confirm document uploads and AI retrieval do **not** appear merely because metadata became `TECHNICALLY_REVIEWED`.

</details>

## 4. Synthetic AI assessment sandbox

```mermaid
sequenceDiagram
    actor SME as Assigned SME
    participant Sandbox as CCR10 sandbox
    actor Admin as Super Admin
    SME->>Sandbox: Synthetic acknowledgement + create draft
    Sandbox-->>SME: SIMULATED proposal, no citations
    SME->>Sandbox: Save independent human edits
    SME->>Sandbox: Submit for technical review
    Admin->>Sandbox: Review or return with rationale
    Sandbox-->>SME: Read-only reviewer outcome
    Note over SME,Sandbox: Actual SME response and CCR approval remain unchanged
```

<details>
<summary><strong>Safe local walkthrough</strong></summary>

1. Open an **assigned** SME workspace and the **synthetic AI draft sandbox** link.
2. Verify `Mode: SIMULATED`, `NO_VERIFIED_CITATIONS`, and a synthetic-only acknowledgement. Do not paste real device/patient/SOP data.
3. Create a draft. Confirm original suggestion is separately displayed and does not appear as an operational assessment.
4. Enter a human answer, rationale, proposed actions and limitations, then save. Confirm suggestion remains unchanged.
5. Submit. Confirm editing locks and an independent Super Admin can access the review queue.
6. Reviewer records *technically reviewed* or *returned* with rationale; verify no actual CCR/SME decision or market release changed.
7. Negative checks: unassigned IDs forbidden; more than five generation requests for one assignment on the same UTC day rejected.

</details>

## 5. Role-based navigation matrix

| Actor | Representative navigation | Scope |
| --- | --- | --- |
| Super Admin | Change control, Questionnaire library, Knowledge register, AI draft reviews | Controlled admin entry and selected technical review queues; **not** blanket formal signatory authority |
| Assigned Local RA / SME | My CCR assessments, SME draft, synthetic AI sandbox | Own assigned records only |
| Global / Local Regulatory Assessor | My regulatory assessments, market review as assigned | Assigned country/market contexts |
| Independent QA reviewer | Questionnaire reviews, Source evidence reviews, Knowledge reviews, QA preliminary queue | Specific assigned reviews; independence required |
| CRB participant | Membership / ballot routes | Only configured memberships, without assuming final company release |

> **UI is not the policy boundary.** Route middleware and controller-level checks must enforce authorization for all direct URL access.

## 6. Acceptance philosophy

For each feature, exercise: **happy path**, **returned/invalid transition**, **unauthorized role**, **wrong record/area**, **stale revision**, and **no implicit approval**. Prefer synthetic IDs prefixed `TEST-`; do not publish genuine client SOPs, personal data, approval records, or purchased standards.
