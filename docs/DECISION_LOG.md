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

---

### ADR-006 — Decimal Arithmetic via `brick/money`, `brick/math`, and `ext-bcmath`
- **ID:** `ADR-006`
- **Title:** Decimal Arithmetic via `brick/money`, `brick/math`, and `ext-bcmath`
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Native IEEE-754 PHP `float` introduces binary rounding errors (e.g., `0.1 + 0.2 !== 0.3`) that violate Product Principles #1, #10, and #12. Finora requires deterministic arbitrary-precision decimal arithmetic across 0-, 2-, 3-, and 8-decimal currencies, Largest Remainder splits, and 9 loan/gold-pawn interest strategies.
- **Decision:** Standardize all backend monetary, FX, interest, and valuation arithmetic on PHP 8.3 `ext-bcmath` wrapped cleanly by `brick/math` / `brick/money` and `App\Shared\ValueObjects\Money` / `MoneyMathService` at internal working scale `10` with single-step Commercial `HALF_UP` rounding. Native PHP `float` is banned on monetary fields and enforced via Larastan Level 6+ and Pest unit tests.
- **Consequences:**
  - Guarantees 100% deterministic, reproducible decimal outputs matching all 29 worked test vectors in [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md).
  - Pure calculation services remain completely free of database or Redis side effects for fast zero-DB Pest unit tests.
- **Supersedes / Superseded-by:** `None`

---

### ADR-007 — MySQL 8.0 InnoDB Strict Mode & UTC Timestamps vs. SQL `DATE`
- **ID:** `ADR-007`
- **Title:** MySQL 8.0 InnoDB Strict Mode & UTC Timestamps vs. SQL `DATE`
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Silent column truncation, invalid zero dates (`0000-00-00`), and UTC-offset ±1 day shifts on financial dates cause severe accounting corruption.
- **Decision:** Enforce MySQL 8.0+ `InnoDB`, `utf8mb4` / `utf8mb4_0900_ai_ci`, and strict SQL mode (`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,NO_ZERO_DATE`) across local, testing (`finora_testing`), and production databases. Store all system/audit timestamps in `UTC` (`TIMESTAMP`/`DATETIME`) and all business calendar dates (`transaction_date`, `due_date`, `valuation_date`, `pawn_date`, `maturity_date`) as timezone-independent SQL `DATE`.
- **Consequences:**
  - Eliminates silent numeric truncation and ±1 day timezone shift bugs ([`docs/LOCALIZATION_SPEC.md`](LOCALIZATION_SPEC.md)).
  - Guarantees test parity by running Pest suites against MySQL `finora_testing` rather than SQLite.
- **Supersedes / Superseded-by:** `None`

---

### ADR-008 — Laravel Sanctum SPA Cookie Authentication & Future Mobile Tokens
- **ID:** `ADR-008`
- **Title:** Laravel Sanctum SPA Cookie Authentication & Future Mobile Tokens
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Finora is web-first (Vue 3 SPA) with planned future native mobile clients. Storing raw JWTs in browser `localStorage` exposes sessions to XSS exfiltration.
- **Decision:** Use **Laravel Sanctum** in stateful SPA cookie mode for the Vue 3 web app (`/sanctum/csrf-cookie` + CSRF protection, `HttpOnly`, `Secure` in production, `SameSite=Lax` session cookies) while supporting scoped Sanctum Personal Access Tokens (Bearer) for future native mobile clients. All external AI/FX outbound HTTP gateways require strict TLS 1.2+.
- **Consequences:**
  - Prevents JavaScript token theft via XSS while enabling instant server-side session revocation (`user_sessions`).
  - Cleanly supports future native mobile apps without introducing OAuth2 server complexity in v1.0.
- **Supersedes / Superseded-by:** `None`

---

### ADR-009 — Dedicated Redis Queue Lanes with Exponential Backoff & Dead-Letter Handling
- **ID:** `ADR-009`
- **Title:** Dedicated Redis Queue Lanes with Exponential Backoff & Dead-Letter Handling
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Heavy CSV imports, PDF exports, and AI narrative calls must never starve time-sensitive ledger reconciliation snapshots, due-date alerts, or authentication emails.
- **Decision:** Partition Redis queues into 6 prioritized lanes: `critical-ledger`, `notifications`, `imports`, `exports`, `ai`, and `default`. All financial-triggered jobs dispatch via `->afterCommit()`, implement exponential backoff (`[10, 60, 300]` seconds), enforce idempotent retry safety, and route exhausted failures to MySQL `failed_jobs` dead-letter storage with structured alerting.
- **Consequences:**
  - Isolates heavy batch workloads from interactive financial operations and reminders.
  - Prevents ghost notifications or duplicate exports when a parent MySQL transaction rolls back.
- **Supersedes / Superseded-by:** `None`

---

### ADR-010 — Tenant-Namespaced Read-Model Caching & Deterministic Ledger Invalidation
- **ID:** `ADR-010`
- **Title:** Tenant-Namespaced Read-Model Caching & Deterministic Ledger Invalidation
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Dashboard KPIs, Net Worth summaries, and monthly category rollups are read-heavy, while stale or cross-tenant cached financial balances are unacceptable.
- **Decision:** Namespace all user read-model cache keys strictly as `finora:u:{user_id}:{domain}:v{ledger_version}:{hash}`. Incrementing `finora:u:{user_id}:ledger_version` in an `afterCommit()` listener deterministically invalidates every stale summary for that user in $O(1)$ time. Cache misses or Redis unavailability on read-only dashboard caches MUST degrade gracefully to direct MySQL queries without failing user requests.
- **Consequences:**
  - Guarantees zero cross-tenant cache leakage and immediate post-commit balance freshness.
  - Keeps Redis optional for read availability while delivering sub-50ms warm dashboard latency.
- **Supersedes / Superseded-by:** `None`

---

### ADR-011 — Private Non-Public File Storage with Magic-Byte Verification & Policy Streaming
- **ID:** `ADR-011`
- **Title:** Private Non-Public File Storage with Magic-Byte Verification & Policy Streaming
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Receipts, bank statements, loan agreements, gold pawn tickets, and tax documents contain highly sensitive PII and financial proof. Exposing them under `public/storage` allows unauthenticated URL guessing.
- **Decision:** Store all user documents and generated export archives exclusively on `Storage::disk('private')` (outside webroot) using randomized UUID filenames (`storage_path`), verifying true MIME type via magic-byte inspection (`finfo`), recording `sha256_checksum` for deduplication, and serving downloads exclusively through policy-authorized Laravel streaming controllers (`X-Content-Type-Options: nosniff`, `Content-Disposition`) logged in `document_access_logs`.
- **Consequences:**
  - Eliminates direct-URL leaks and spoofed-extension uploads.
  - Creates a complete audit trail of every sensitive financial document preview and download.
- **Supersedes / Superseded-by:** `None`

---

### ADR-012 — Vue 3 `<script setup lang="ts">` & Strict TypeScript (`DecimalString`)
- **ID:** `ADR-012`
- **Title:** Vue 3 `<script setup lang="ts">` & Strict TypeScript (`DecimalString`)
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** JavaScript `number` uses IEEE-754 double precision and silently corrupts large or high-precision decimal values; loose TypeScript (`any`) masks API contract drift across 16 financial modules.
- **Decision:** Author all Vue 3 components with `<script setup lang="ts">` under strict TypeScript (`"strict": true`, `"noUncheckedIndexedAccess": true`), banning `any` in financial DTOs. All monetary amounts, FX rates, quantities, and interest rates MUST be typed as `export type DecimalString = string`—never `number`.
- **Consequences:**
  - Eliminates client-side floating-point precision loss and catches API payload mismatches at build time via `vue-tsc --noEmit`.
- **Supersedes / Superseded-by:** `None`

---

### ADR-013 — Pinia Store Topology & Non-Authoritative Preview Rule
- **ID:** `ADR-013`
- **Title:** Pinia Store Topology & Non-Authoritative Preview Rule
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Global authentication, user financial profile, UI shell state (Dashtreme theme, sidebar collapse, privacy blur), and module collections require predictable reactive state without duplicating backend accounting math.
- **Decision:** Structure Pinia into core shell stores (`useAuthStore`, `useProfileStore`, `useUiStore`) plus lazy module stores (`useAccountsStore`, `useTransactionsStore`, `useBudgetsStore`, etc.). Frontend stores MAY compute non-authoritative preview hints (e.g., split remainder badge in a form), but **NEVER** execute authoritative financial rounding, ledger posting, or balance persistence—backend API responses are always canonical.
- **Consequences:**
  - Keeps UI responsive and modular while upholding Product Principle #10 (backend-only authoritative math).
- **Supersedes / Superseded-by:** `None`

---

### ADR-014 — Vue Router 4 Guard Architecture & Lazy-Loaded Module Chunks
- **ID:** `ADR-014`
- **Title:** Vue Router 4 Guard Architecture & Lazy-Loaded Module Chunks
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Finora contains 16 modules; eagerly bundling every module slows initial load, and unguarded routes risk exposing onboarding or authenticated views inconsistently.
- **Decision:** Configure Vue Router 4 with declarative route meta guards (`requiresAuth`, `guestOnly`, `requiresOnboardingComplete`), dynamic `import()` lazy-loaded chunks per module, and a reusable `useUnsavedChangesGuard` (`onBeforeRouteLeave` + `beforeunload`) prompting confirmation before abandoning dirty financial forms.
- **Consequences:**
  - Fast initial bundle load, deterministic auth/onboarding routing, and protection against accidental loss of complex multi-split or pawn forms.
- **Supersedes / Superseded-by:** `None`

---

### ADR-015 — Typed Axios `/api/v1` Client with Sanctum CSRF & Auto `Idempotency-Key`
- **ID:** `ADR-015`
- **Title:** Typed Axios `/api/v1` Client with Sanctum CSRF & Auto `Idempotency-Key`
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** Double-clicking a "Post Transaction" or "Record Loan Repayment" button over flaky mobile networks can create duplicate financial entries unless every mutation carries an idempotency key.
- **Decision:** Centralize all API calls in a typed Axios client (`frontend/src/services/api/http.ts`) with `withCredentials: true`, automatic Sanctum `/sanctum/csrf-cookie` bootstrap, automatic `Idempotency-Key` (`crypto.randomUUID()`) header injection on financial `POST` mutations, centralized `401` session-expiry redirect, and structured `422` Laravel validation error bag mapping.
- **Consequences:**
  - Guarantees network-retry safety and uniform error handling across all 16 frontend modules.
- **Supersedes / Superseded-by:** `None`

---

### ADR-016 — Pure Vue 3 Dashtreme Adaptation Without jQuery & Strict XSS/CSP Hygiene
- **ID:** `ADR-016`
- **Title:** Pure Vue 3 Dashtreme Adaptation Without jQuery & Strict XSS/CSP Hygiene
- **Status:** `Accepted`
- **Date:** `2026-12-10`
- **Context:** The Dashtreme HTML/CSS reference uses legacy jQuery plugins (`app-script.js`, `sidebar-menu.js`, Chart.js v2) that mutate DOM state outside Vue's virtual DOM and weaken Content Security Policy posture.
- **Decision:** Replace all legacy jQuery scripts with pure Vue 3 composables and modern typed libraries (`vue-chartjs` + Chart.js v4, `@fullcalendar/vue3`). Prohibit `v-html` on any untrusted user or AI-generated string (transaction notes, payee names, AI chat messages) and maintain strict CSP compatibility (no `eval` or inline `<script>`).
- **Consequences:**
  - Faithfully preserves Dashtreme's visual identity (15 themes + High-Contrast Light Mode) with zero jQuery debt and strong XSS defense.
- **Supersedes / Superseded-by:** `None`
