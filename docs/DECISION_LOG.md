# FINORA — ARCHITECTURE DECISION LOG

**Last Updated:** 2026-12-10  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md)  
**Status Tracker:** [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md)

This document records all binding architectural, technical, and governance decisions for **Finora** as sequential Architecture Decision Records (ADRs).

---

## 1. ADR Lifecycle & Conflict Escalation Protocol

### Valid Status Values
- **`Proposed`** — Under review or logged as an architectural conflict awaiting stakeholder approval.
- **`Accepted`** — Binding decision that all subsequent mini-steps must respect.
- **`Superseded`** — Replaced by a newer accepted ADR (must reference `Superseded-by: ADR-XXX`).
- **`Deprecated`** — No longer applicable due to approved scope change.

### Conflict Escalation Protocol
If any future mini-step discovers a contradiction between an **`Accepted`** ADR (or `docs/ARCHITECTURE.md`, `docs/FINANCIAL_RULES.md`, `docs/DATABASE_SCHEMA.md`) and its assigned prompt:
1. **Halt execution immediately** — do not silently alter architecture, database contracts, or financial laws.
2. Append a new entry to this log with **Status: `Proposed`** documenting the conflicting prompt ID, conflicting ADR/spec reference, technical impact, and recommended options.
3. Record the blocker in [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md) under *Known Issues & Architectural Blockers*.
4. Wait for explicit stakeholder resolution before resuming implementation.

---

## 2. Standard ADR Template

```markdown
### ADR-XXX — Short Imperative Title
- **ID:** `ADR-XXX`
- **Title:** Short Imperative Title
- **Status:** `Proposed` | `Accepted` | `Superseded` | `Deprecated`
- **Date:** `YYYY-MM-DD`
- **Context:** Technical, product, or operational forces driving the decision.
- **Decision:** Clear, binding statement of the chosen approach.
- **Consequences:** Trade-offs, benefits, constraints, and follow-up obligations.
- **Supersedes / Superseded-by:** `None` (or `ADR-XXX`)
```

---

## 3. Baseline Architecture Decision Records

### ADR-001 — Modular Monolith Architecture Over Microservices
- **ID:** `ADR-001`
- **Title:** Modular Monolith Architecture Over Microservices
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Finora spans 16 deeply interconnected financial modules (accounts, double-entry ledger, transactions, budgets, loans/gold pawns, assets, recurring schedules, cash-flow planning, cost centers, reports, documents, and AI). Critical financial operations—such as posting a loan repayment that simultaneously updates a bank account, principal balance, interest expense, and net worth—require strict ACID atomicity within a single database transaction. Distributed microservices would introduce network latency, eventual-consistency reconciliation bugs, and operational overhead without justification for a single-tenant-per-user PFM platform.
- **Decision:** Build Finora's backend as a **Modular Monolith** organized by explicit domain boundaries under `backend/app/Domains/` and shared financial/infrastructure primitives under `backend/app/Shared/`. Cross-domain financial writes must route through the shared Accounting Ledger Engine inside a single MySQL database transaction.
- **Consequences:**
  - Guarantees ACID atomicity, deterministic double-entry balancing, and straightforward local development and testing.
  - Enforces clean domain separation so any future high-throughput workload (e.g., document OCR or AI inference) can be isolated onto background queues or external workers without rewriting core ledger invariants.
  - Requires strict module boundary discipline (no cross-domain ad-hoc SQL bypassing domain services).
- **Supersedes / Superseded-by:** `None`

---

### ADR-002 — Laravel 11+ (PHP 8.3+), MySQL 8.0+, and Redis 7+ Backend Stack
- **ID:** `ADR-002`
- **Title:** Laravel 11+ (PHP 8.3+), MySQL 8.0+, and Redis 7+ Backend Stack
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Stakeholder requirements fix the backend to Laravel (PHP) and MySQL, with Redis for caching/queues and Laravel Sanctum for authentication. Finora requires deterministic arbitrary-precision decimal arithmetic (BCMath / `DECIMAL`), strict transactional integrity, scheduled background jobs (recurring transactions, reminders, report exports), and mature API tooling.
- **Decision:** Standardize the backend on **Laravel 11+ (PHP 8.3+ with `bcmath` enabled)** exposing a versioned REST API (`/api/v1`), backed by **MySQL 8.0+ (InnoDB, `utf8mb4`)** for persistent relational/ledger storage, **Redis 7+** for caching, rate limiting, and queue workers, and **Laravel Sanctum** for SPA/token authentication. Monetary columns use `DECIMAL(19,4)`, exchange rates and unit quantities use `DECIMAL(24,10)`, and interest rates use `DECIMAL(10,6)`. Floating-point arithmetic is prohibited for authoritative financial totals.
- **Consequences:**
  - Provides mature migrations, policies, form requests, queues, scheduler, and Pest/PHPUnit testing out of the box.
  - Aligns directly with stakeholder infrastructure and [`FINORA_TECHNICAL_REQUIREMENTS.md`](../FINORA_TECHNICAL_REQUIREMENTS.md).
  - Requires enforcing strict decimal string serialization in JSON responses so JavaScript clients never lose precision on large monetary values.
- **Supersedes / Superseded-by:** `None`

---

### ADR-003 — Vue 3 + TypeScript Frontend Stack Locked Over React
- **ID:** `ADR-003`
- **Title:** Vue 3 + TypeScript Frontend Stack Locked Over React
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** During initial project planning, Vue 3 + TypeScript and React were evaluated against Finora's requirements (Laravel backend ecosystem synergy, complex form-heavy financial workflows, single-file component maintainability, and faithful adaptation of the supplied Dashtreme HTML/CSS dashboard template). Vue 3 + TypeScript was recommended and explicitly approved by the stakeholder.
- **Decision:** Lock the frontend stack to **Vue 3** (Composition API with `<script setup>`), **TypeScript** (strict mode), **Pinia** for state management, **Vue Router 4** for client-side routing, **Tailwind CSS** alongside Dashtreme design tokens, and **Vite** as the build tool, tested with **Vitest** and **Vue Test Utils**.
- **Consequences:**
  - Clean HTML-first templates in Vue Single File Components map naturally to Dashtreme's layout hierarchy while keeping TypeScript safety across API DTOs and financial forms.
  - Eliminates framework ambiguity across all 25 implementation phases.
  - All frontend state and calculations remain strictly presentational; backend API responses remain the sole financial authority.
- **Supersedes / Superseded-by:** `None`

---

### ADR-004 — Dashtreme UI Reference Adaptation Without Legacy jQuery
- **ID:** `ADR-004`
- **Title:** Dashtreme UI Reference Adaptation Without Legacy jQuery
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** The stakeholder provided the Codervent Dashtreme Admin HTML/CSS template (`design-reference/dashtreme-master/`) as Finora's primary visual reference. Dashtreme uses `Roboto` typography, glassmorphic dark cards (`rgba(0,0,0,.2)`), 15 background themes (`bg-theme1`–`bg-theme15`), a 250px collapsible sidebar, 60px topbar, 260px theme-switcher drawer, `.row-group` KPI strips, and `.card-authentication1` auth layouts—but relies on legacy Bootstrap 4 + jQuery plugins (`sidebar-menu.js`, `app-script.js`, Chart.js v2) that conflict with Vue 3's reactive virtual DOM.
- **Decision:** Faithfully recreate Dashtreme's visual language, spacing, typography, theme switcher, and responsive layout as **pure, reusable Vue 3 + TypeScript components** with zero jQuery runtime dependency. Extend the theme system with a **High-Contrast Light Financial Mode** (`bg-theme-light`) for accessibility and daytime financial review, while keeping the raw template strictly in the gitignored `design-reference/` folder.
- **Consequences:**
  - Preserves the stakeholder's desired visual aesthetic without DOM-mutation bugs, jQuery security debt, or bloated static template scripts.
  - Enables WCAG-compliant keyboard navigation, focus rings, ARIA landmarks, and progressive disclosure across `essential`, `balanced`, and `advanced` UX modes.
  - Requires documenting all mapped tokens and reusable components in `docs/DESIGN_SYSTEM.md` during Phase 03.
- **Supersedes / Superseded-by:** `None`

---

### ADR-005 — Manual Git Commit Governance and Private Prompt/Template Exclusion
- **ID:** `ADR-005`
- **Title:** Manual Git Commit Governance and Private Prompt/Template Exclusion
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** The stakeholder requires full human control over Git history and GitHub publishing (`https://github.com/dinethkandegedara/Finora.git`). Additionally, `INSTRUCTION_PROMPTS.md` is a private development instruction manual and `design-reference/` contains a third-party HTML/CSS reference template; neither may ever be committed or pushed to the repository.
- **Decision:**
  1. `.gitignore` permanently excludes `INSTRUCTION_PROMPTS.md`, `/design-reference/`, `/dashtreme-master/`, `.env`, and `.env.*`.
  2. Executing agents **must never** run `git commit`, `git push`, `git branch -D`, or force-push commands automatically.
  3. At the end of every mini-step, the agent verifies `git status` and `git check-ignore`, runs required checks/tests, outputs a structured completion report with copy-ready `git add`, `git commit`, and `git push` commands, and pauses until the stakeholder confirms the commit.
- **Consequences:**
  - Guarantees an auditable, human-reviewed Git history with zero accidental leakage of private prompts, third-party template assets, or environment secrets.
  - Requires every mini-step prompt and session to respect the manual checkpoint pause before advancing to the next prompt ID.
- **Supersedes / Superseded-by:** `None`
