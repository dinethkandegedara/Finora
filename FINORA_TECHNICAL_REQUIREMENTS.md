# FINORA — TECHNICAL REQUIREMENTS & SYSTEM ARCHITECTURE BASELINE

**Document ID:** `FINORA-DOC-05`  
**Status:** Baseline Approved (Frontend Locked: Vue 3 + TypeScript)  
**Related Documents:** [README.md](README.md) | [FINORA_FINANCIAL_DOMAIN_MODEL.md](FINORA_FINANCIAL_DOMAIN_MODEL.md) | [FINORA_IMPLEMENTATION_ROADMAP.md](FINORA_IMPLEMENTATION_ROADMAP.md) | [FINORA_DEPENDENCY_MAP.md](FINORA_DEPENDENCY_MAP.md)

---

## 1. Architectural Pattern: Domain-Bounded Modular Monolith

Finora is engineered as a **Modular Monolith** combining a stateless/Sanctum-authenticated **Laravel 11+ REST API backend (`backend/`)** and a **Vue 3 + TypeScript Single-Page Application (`frontend/`)** backed by **MySQL 8.0+** and **Redis 7+**.

### Why a Modular Monolith (No Premature Microservices)
- **ACID Financial Atomicity:** A single user action (e.g., recording a loan repayment that debits Loan Principal, debits Interest Expense, credits a Bank Account, updates a Recurring Occurrence, updates a Debt-Free Goal milestone, and logs an Audit Event) executes inside **one ACID MySQL transaction** without distributed two-phase commit fragility.
- **Strict Internal Module Boundaries:** Backend code under `app/Domains/` (or `app/Modules/`) is partitioned by domain (`Identity`, `Ledger`, `Accounts`, `Categories`, `Transactions`, `Income`, `Expenses`, `Budgets`, `Liabilities`, `Assets`, `Calendar`, `Goals`, `Planning`, `Activities`, `Documents`, `Reports`, `Automation`, `Intelligence`, `Portability`). Cross-domain writes must pass through explicit Domain Service interfaces or synchronous/queued Domain Events—never raw ad-hoc table mutations across modules.

---

## 2. Locked Technology Stack & Evaluation Record

### 2.1 Backend Stack (`backend/`)
- **Language & Runtime:** PHP `8.3+` (`declare(strict_types=1);` mandatory in all PHP domain, service, controller, model, and test files).
- **Framework:** Laravel `11.x` (or latest LTS-supported `11+/12.x` release verified during Phase 04 setup).
- **Monetary & Math Libraries:** PHP `ext-bcmath` + `brick/money` / `brick/math` wrapped by Finora's `MoneyService` so no raw float operators (`+`, `-`, `*`, `/`) touch monetary amounts.
- **Authentication & Authorization:** Laravel Sanctum (SPA cookie/CSRF authentication for first-party web client + scoped personal/mobile API tokens for future native mobile clients), Laravel Policies on every resource model, and optional TOTP 2FA (`pragmarx/google2fa` or equivalent).
- **PDF & CSV Processing:** Streaming CSV reader/writer (`league/csv`) for low-memory large imports/exports; HTML-to-PDF / DomPDF or Browsershot adapter for formatted financial statement PDFs.
- **API Documentation:** OpenAPI `3.1` specification (`docs/API_SPECIFICATION.md` + automated Scramble / L5-Swagger endpoint schema generation).

### 2.2 Database & Infrastructure
- **Primary Database:** **MySQL 8.0+** (`InnoDB` engine exclusively, `utf8mb4_0900_ai_ci` collation, strict SQL mode `STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`, UTC timestamps stored across all server timestamps with user-timezone conversion at presentation/calendar boundaries).
- **Cache, Locks & Queues:** **Redis 7+** for:
  - Atomic distributed idempotency & posting locks (`Cache::lock(...)`).
  - Asynchronous job queues (`imports`, `exports`, `notifications`, `ai`, `default`).
  - Ephemeral dashboard read-model caching with deterministic tag/version invalidation on ledger writes.
- **File Storage:** Laravel `Storage::disk('private')` mapped outside `public/` (local encrypted/protected filesystem in development, S3-compatible private bucket in production) with signed/policy-authorized controller streaming.

### 2.3 Frontend Stack (`frontend/`) — Evaluation & Approved Decision
Per project governance, **Vue 3 + TypeScript** and **React + TypeScript** were evaluated against the supplied `design-reference/dashtreme-master/` template and Finora's 16-module financial domain:

- **Approved Choice:** **Vue 3 (`3.5+`) + TypeScript (`5.x`) + Vite + Vue Router 4 + Pinia** (Approved by stakeholder).
- **Key Technical Justifications:**
  1. **Direct Dashtreme Markup Fidelity:** Vue Single-File Components preserve Dashtreme's semantic HTML hierarchy (`#wrapper`, `#sidebar-wrapper`, `.topbar-nav`, `.card`, `.row-group`, `.icheck-material-*`, `.right-sidebar` theme switcher) cleanly while replacing legacy jQuery/Bootstrap 4 JS plugins (`jquery.min.js`, `popper.min.js`, `bootstrap.min.js`, `sidebar-menu.js`, `app-script.js`) with pure reactive TypeScript composables (`useSidebar`, `useTheme`, `useDropdown`, `useModal`).
  2. **High-Density Financial Forms:** Fine-grained reactivity (`computed`, `v-model`) excels at split-transaction row balancing, gross-to-net payslip calculators, envelope allocation tables, and progressive disclosure drawers.
  3. **Visual & Charting Adapters:** `chart.js` (`v4`) via `vue-chartjs` (replacing Dashtreme's legacy Chart.js v2 canvas scripts while matching its translucent grid/stroke palette) and `@fullcalendar/vue3` (replacing jQuery FullCalendar in `calendar.html`).
  4. **Styling Architecture:** Scoped Dashtreme CSS design-token layer (`finora-dashtreme-tokens.css` + icon font stylesheets `zmdi`, `Simple Line Icons`, `FontAwesome`, `Flag Icons` ported from `design-reference/dashtreme-master/assets/`) augmented by **Tailwind CSS** (configured with utility prefix or non-conflicting preflight rules) for responsive layout ergonomics and Light/Dark (`bg-theme1`–`15` + `bg-theme-light`) theme parity.

---

## 3. Dashtreme UI Conversion & Component Architecture Rules

1. **Zero Raw Template Pollution in Git:** `design-reference/dashtreme-master/` remains local-only and gitignored. Only clean, audited, licensed static assets (fonts, theme background textures `1.png`–`6.png`, Finora brand icons) and refactored CSS variables/stylesheets are migrated into `frontend/src/assets/` during Phase 04.
2. **Elimination of Legacy jQuery:** No `jquery`, `pace.js`, or legacy `bootstrap.min.js` runtime scripts may be imported into the Vue 3 SPA. All interactions (sidebar collapse, scroll-aware `.topbar-nav` header darkening, right-sidebar 15-theme + light-mode switcher, modals, tabs, tooltips, popovers, and toasts) must be pure Vue 3 accessible components.
3. **Reusable Finora UI Primitive Library (`frontend/src/components/ui/`):**
   - Layout shell: `AppShell`, `AppSidebar`, `AppTopbar`, `AppFooter`, `ThemeSwitcherDrawer`, `BackToTopButton`.
   - Data display: `FinCard`, `FinMetricStrip` (`.row-group`), `FinDataTable`, `FinBadge`, `FinProgressBar`, `FinMoneyDisplay` (tabular numerals, currency symbol/code, optional privacy-blur toggle), `FinEmptyState`, `FinSkeleton`.
   - Inputs & overlays: `FinInput`, `FinMoneyInput` (string-backed decimal input—never `Number` float coercion!), `FinSelect`, `FinDatePicker`, `FinCheckbox` (`.icheck-material-*`), `FinModal`, `FinDrawer`, `FinConfirmDialog`, `FinProgressiveSection` (Essential/Advanced disclosure expander).

---

## 4. REST API Contract Standards (`/api/v1`)

1. **URL Versioning & Resource Naming:** All endpoints reside under `/api/v1/...` using plural kebab-case nouns (e.g., `/api/v1/financial-accounts`, `/api/v1/transactions`, `/api/v1/liabilities/{id}/pawn-pledge`).
2. **Monetary Serialization:** Every monetary field in JSON requests and responses MUST serialize as both a **canonical fixed-decimal string** (`"amount": "12500.5000"` or minor-unit formatted `"display_amount": "12,500.50"`) alongside `"currency_code": "LKR"`—**never** as an unquoted JSON floating-point number for authoritative calculations!
3. **Standard Response Envelope:**
   ```json
   {
     "success": true,
     "data": {},
     "meta": {
       "request_id": "uuid",
       "pagination": { "page": 1, "per_page": 25, "total": 140, "last_page": 6 }
     }
   }
   ```
4. **Standard Error Envelope (`400`, `401`, `403`, `404`, `409`, `422`, `429`, `500`):**
   ```json
   {
     "success": false,
     "error": {
       "code": "LEDGER_UNBALANCED_ENTRY",
       "message": "Human-readable explanation.",
       "details": { "field_name": ["Specific validation error."] }
     },
     "meta": { "request_id": "uuid" }
   }
   ```
5. **Idempotency on Financial Writes:** Financial mutation endpoints (`POST /transactions`, `POST /transfers`, `POST /liabilities/{id}/repayments`, `POST /imports/{id}/commit`) support the `Idempotency-Key` HTTP header backed by Redis + `idempotency_records` table to prevent double-posting on network retries (`Principle #3`).

---

## 5. Security, Privacy & Data Integrity Requirements (`Cross-Cutting D`)

1. **Strict Tenant Isolation:** Every user-owned table includes `user_id` indexed at the leading edge of composite indexes (`INDEX(user_id, ...)`). Global Eloquent scopes + explicit Laravel Policy checks (`$this->authorize(...)`) prevent cross-user IDOR access; verified by automated cross-tenant intrusion tests in every module.
2. **Database Integrity Constraints:** Foreign keys with explicit `ON DELETE RESTRICT` on financial history tables (`financial_accounts`, `journal_entries`, `transactions`, `categories` with posted transactions) so deleting or archiving never orphans financial history. Soft-archival (`is_archived`, `archived_at`) is strongly preferred over hard deletion of referenced financial entities.
3. **Concurrency Control:** Balance-sensitive operations acquire pessimistic row locks (`SELECT ... FOR UPDATE` on involved `financial_accounts` / `liabilities`) or Redis mutex locks inside `DB::transaction()`.
4. **Document & Upload Hardening:** Server-side magic-byte MIME inspection (`finfo`), max upload size enforcement, random UUID storage filenames, zero execution permissions, private disk storage, and authorized streamed downloads with `Content-Disposition` and `X-Content-Type-Options: nosniff`.
5. **AI Safety & Data Minimization:** AI endpoints strip direct personal identifiers (account numbers, phone numbers, exact street addresses) before external LLM calls, enforce user opt-in settings, and consume pre-computed PHP decimal summaries rather than computing math via LLM tokens.

---

## 6. Performance, Accessibility & Quality Gates (`Cross-Cutting I, J, L`)

- **API Latency Targets (at 100,000 transactions / user):**
  - Core CRUD & Ledger Postings: `p95 < 200ms`
  - Dashboard & Standard Financial Reports: `p95 < 400ms` (assisted by materialized monthly account/category balance rollups invalidated transactionally)
  - Heavy CSV Imports (>5,000 rows) & Multi-Page PDF Exports: Offloaded to Redis background queues with live progress polling (`p95 enqueue < 150ms`).
- **Accessibility (`WCAG 2.1 AA`):** Full keyboard navigation, focus traps in modals/drawers, `aria-live` announcements for validation errors and async loading, visible focus rings, screen-reader labels on icon-only buttons, and `>= 4.5:1` text contrast verified in both Dashtreme dark themes and Light Financial Mode.
- **Mandatory Per-Step Quality Gate:** No mini-step prompt is complete unless Laravel Pint, Larastan/PHPStan, `vue-tsc`, ESLint, Pest backend tests, and Vitest frontend tests pass with **zero regressions**.
