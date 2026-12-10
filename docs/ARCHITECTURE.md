# FINORA — SYSTEM ARCHITECTURE & MODULAR MONOLITH SPECIFICATION

**Last Updated:** 2026-12-10  
**Current Coverage:** Complete — Part 1 (`FIN-P02-S01`), Part 2 (`FIN-P02-S02`), Part 3 (`FIN-P02-S03`), Part 4 (Security, Concurrency & Audit — `FIN-P02-S09`)  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`docs/DECISION_LOG.md`](DECISION_LOG.md) | [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) | [`FINORA_TECHNICAL_REQUIREMENTS.md`](../FINORA_TECHNICAL_REQUIREMENTS.md)

---

## 1. Modular Monolith & Monorepo Directory Architecture (Part 1)

Finora is engineered as a **Modular Monolith** ([`ADR-001`](DECISION_LOG.md#adr-001--modular-monolith-architecture-over-microservices)) inside a single Git monorepo combining a Laravel 11+ backend API (`backend/`) and a Vue 3 + TypeScript SPA (`frontend/`).

### 1.1 Canonical Monorepo Tree
```text
Finora/
├── backend/                                   # Laravel 11+ (PHP 8.3+, MySQL 8.0, Redis 7)
│   ├── app/
│   │   ├── Domains/
│   │   │   └── <Domain>/                      # 20 bounded domain namespaces
│   │   │       ├── Actions/                   # Single-purpose transactional use cases
│   │   │       ├── Contracts/                 # Public read/write interfaces for other domains
│   │   │       ├── DTOs/                      # Strict typed immutable data transfer objects
│   │   │       ├── Events/                    # Domain events dispatched afterCommit()
│   │   │       ├── Http/
│   │   │       │   ├── Controllers/           # Thin controllers (Policy + FormRequest + Service)
│   │   │       │   ├── Requests/              # FormRequest validation with user-scoped exists
│   │   │       │   └── Resources/             # JSON API resources (decimal strings only)
│   │   │       ├── Jobs/                      # Queued background workers
│   │   │       ├── Listeners/                 # Event subscribers
│   │   │       ├── Models/                    # Domain-owned Eloquent models (BelongsToUser)
│   │   │       ├── Policies/                  # Authorization policies ($model->user_id === $user->id)
│   │   │       └── Services/                  # Pure calculation & orchestration services
│   │   └── Shared/                            # Cross-domain shared primitives
│   │       ├── Concerns/BelongsToUser.php     # Tenant global scope & auto-assignment trait
│   │       ├── Exceptions/                    # DomainException hierarchy -> canonical API codes
│   │       ├── Http/ApiResponder.php          # Standardized /api/v1 success/error envelopes
│   │       ├── Middleware/IdempotencyGuard.php# Idempotency-Key deduplication guard
│   │       ├── Services/AuditLogger.php       # Append-only audit_logs writer
│   │       └── ValueObjects/Money.php         # Decimal-safe bcmath/brick wrapper
│   ├── database/{migrations,seeders,factories}/
│   ├── lang/                                  # Externalized Laravel i18n catalogs
│   ├── routes/api.php                         # Versioned /api/v1 route registrations
│   └── tests/{Unit,Integration,Feature,Support}/
├── frontend/                                  # Vue 3 + TypeScript + Pinia + Tailwind + Vite
│   └── src/
│       ├── assets/                            # Static Finora icons/theme textures
│       ├── components/ui/                     # Reusable Dashtreme-adapted UI primitives
│       ├── composables/                       # Pure Vue reactive helpers (zero jQuery)
│       ├── layouts/                           # AuthLayout, AppShellLayout (sidebar/topbar/drawer)
│       ├── locales/                           # vue-i18n message catalogs
│       ├── modules/<domain>/                  # Feature-scoped views, components, composables
│       ├── router/                            # Vue Router 4 routes & navigation guards
│       ├── services/api/                      # Typed Axios /api/v1 client & endpoint adapters
│       ├── stores/                            # Pinia stores (auth, profile, ui, domain stores)
│       ├── styles/                            # Dashtreme tokens, theme1..15 + theme-light CSS
│       ├── types/                             # Shared TypeScript DTOs (DecimalString)
│       └── utils/                             # Locale formatters & non-authoritative UI helpers
└── docs/                                      # Living technical specifications & status tracker
```

---

## 2. The 20 Backend Domain Namespaces (`App\Domains\*`)

Every product module (`MODULE 01`–`MODULE 16`) and cross-cutting system (`SYSTEM A`–`SYSTEM L`) maps cleanly to an owning domain namespace with zero orphan modules:

| # | Namespace (`App\Domains\...`) | Owns Modules / Systems | Primary Responsibility |
| :---: | :--- | :--- | :--- |
| 1 | `Identity` | Module 01, System D | Auth, Sanctum sessions, profiles, financial profiles, settings, onboarding, 2FA |
| 2 | `Reference` | System C | ISO-4217 `currencies`, ISO-3166-1 `countries`, `exchange_rates` |
| 3 | `Ledger` | System A | `MoneyMathService`, `ExchangeRateService`, `LedgerPostingService`, `journal_entries`, `journal_lines`, snapshots |
| 4 | `Accounts` | Module 02 | `financial_accounts`, transfers, opening balances, statement reconciliations |
| 5 | `Categories` | Module 04 | Hierarchical `categories`, polymorphic `tags`, `categorization_rules` |
| 6 | `Transactions` | Module 03, System B | `transactions`, splits, templates, revisions, CSV `import_batches` & duplicate detection |
| 7 | `Income` | Module 05 | `income_sources`, gross-to-net `income_records`, `income_deductions`, `expected_incomes` |
| 8 | `Expenses` | Module 06 | `merchants`, `expense_details`, `subscriptions`, `shared_expense_splits`, `expense_reimbursements`, `spending_limits` |
| 9 | `Budgets` | Module 07 | `budgets`, `budget_periods`, `budget_allocations`, virtual `budget_envelopes`, rollover settlement |
| 10 | `Liabilities` | Module 08 | `liabilities`, 9 `InterestCalculationStrategy` classes, `pawn_pledges`, `pawn_items`, `pawn_renewals`, `debt_receivables` |
| 11 | `Assets` | Module 09 | `assets`, `asset_valuations`, `investment_holdings`, `investment_lots`, `net_worth_snapshots` |
| 12 | `Calendar` | Module 10 | `recurring_schedules`, `recurring_schedule_versions`, `schedule_occurrences`, calendar projections |
| 13 | `Goals` | Module 11 | `financial_goals`, `goal_funding_accounts`, `goal_contributions`, `goal_milestones` |
| 14 | `Planning` | Module 12 | Cash-flow runway, safety rules, debt payoff optimizer, isolated `ScenarioSimulatorService` (Read-Only) |
| 15 | `Activities` | Module 13 | `income_activities`, `activity_summaries`, `vehicles`, odometer/fuel/service logs, unit economics |
| 16 | `Documents` | Module 15, System D | Private `financial_documents`, polymorphic `document_attachments`, `document_access_logs` |
| 17 | `Reports` | Module 14, System J | Income, Expense, Cash-Flow, Net Worth, Debt, Budget, Activity statements & CSV/PDF exports |
| 18 | `Automation` | Module 16.1, System E | `notification_preferences`, `financial_alerts`, `automation_rules`, scheduled digests |
| 19 | `Intelligence` | Module 16.2 | Guardrailed `financial_insights`, `ai_conversations`, PII-redacted read-only AI narratives |
| 20 | `Portability` | System B, F, H | Full user archive `portability_exports`, `migration_jobs`, ops health & backup helpers |

---

## 3. Inter-Domain Communication, Sync vs. Async & Security Rules

### 3.1 Strict Ownership & Anti-Corruption Contracts
1. **Exclusive Model Ownership:** Each domain owns its Eloquent models and MySQL tables exclusively. External domains MUST NEVER execute raw `UPDATE`/`DELETE` queries against another domain's tables; cross-domain mutations go strictly through public `*Service` or `*Action` classes (or `Contracts\*Interface`).
2. **Allowed Dependency Matrix:**
   - `Shared` & `Reference` → depended on by all domains; depend on nothing domain-specific.
   - `Ledger` → depended on by `Accounts`, `Transactions`, `Income`, `Expenses`, `Liabilities`, `Assets`, `Activities`.
   - `Transactions` → orchestrates `Ledger`, `Accounts`, `Categories`, and triggers `afterCommit()` events consumed by `Budgets`, `Automation`, and `Reports` cache invalidators.
   - `Planning` (`ScenarioSimulatorService`) & `Intelligence` (`App\Domains\Intelligence\*`) → **Strictly Read-Only Contracts**. They MAY inject read-only query repositories from other domains and MUST NEVER inject or call `LedgerPostingService` or any state-mutating financial service (enforced via Pest `arch()` test `NT-06`).
   - `Documents` → exposes polymorphic attachment service; never couples back to financial posting logic.

### 3.2 Synchronous ACID Writes vs. `afterCommit()` Asynchronous Jobs
- **Synchronous Inside `DB::transaction()`:** All ledger journal postings, account balance updates, split allocations, loan/pawn principal updates, reversal entries, and idempotency record writes execute synchronously inside a single MySQL ACID transaction. Core balances NEVER rely on eventual consistency.
- **Asynchronous via `->afterCommit()`:** Emails, push/in-app alert fan-out, anomaly scans, PDF/CSV report exports, AI insight generation, and read-model cache invalidations MUST dispatch with `->afterCommit()` so rolled-back transactions never trigger ghost side effects.

### 3.3 Mandatory Controller Security Pipeline
Every HTTP controller under `App\Domains\*\Http\Controllers` MUST follow a uniform 3-step pipeline:
1. Validate input exclusively via a dedicated `FormRequest` (never `$request->all()`).
2. Enforce authorization via Laravel Policies (`$this->authorize(...)`).
3. Delegate business logic to a domain `Action` / `Service` and format output through `ApiResponder` + a domain `JsonResource`.

---

## 4. Backend Runtime, Redis Queue Topology & Caching Architecture (Part 2)

Governed by [`ADR-006`](DECISION_LOG.md#adr-006--decimal-arithmetic-via-brickmoney-brickmath-and-ext-bcmath) through [`ADR-011`](DECISION_LOG.md#adr-011--private-non-public-file-storage-with-magic-byte-verification--policy-streaming).

### 4.1 Redis Queue Lanes & Retry Policy
| Queue Lane | Priority | Workloads | Max Tries / Backoff |
| :--- | :---: | :--- | :--- |
| `critical-ledger` | 1 (Highest) | Post-commit balance snapshot updates, closed budget period recalculation | `3` / `[10s, 30s, 60s]` |
| `notifications` | 2 | Due-date reminders, pawn maturity alerts, auth & digest emails | `3` / `[15s, 60s, 300s]` |
| `imports` | 3 | Large CSV transaction ingestion & duplicate fingerprinting | `2` / `[30s, 120s]` |
| `exports` | 4 | PDF/CSV financial statement generation & full ZIP portability archives | `2` / `[30s, 120s]` |
| `ai` | 5 | Non-authoritative AI insight generation & narrative summaries | `2` / `[15s, 60s]` |
| `default` | 6 | Cleanup jobs, stale idempotency pruning, housekeeping | `3` / `[30s, 120s, 300s]` |

### 4.2 Tenant-Scoped Cache Keys & Graceful Fallback
- **Key Namespace:** `finora:u:{user_id}:{domain}:v{ledger_version}:{params_hash}` (e.g., `finora:u:42:networth:v17:2026-12`).
- **Invalidation Trigger:** Every committed `LedgerPostingService` write dispatches `LedgerCommittedEvent` (`afterCommit()`), incrementing `finora:u:{user_id}:ledger_version` atomically so all stale dashboard/report caches expire in $O(1)$ without wildcard `KEYS` scans.
- **Graceful Degradation:** Read-model cache wrappers catch Redis connection exceptions, log a structured warning, and fall back transparently to direct MySQL queries.

### 4.3 Distributed Ledger Lock Naming & Budgets
- **Lock Key:** `finora:lock:ledger:u:{user_id}` (TTL `10s`, wait timeout `5s`), complementing MySQL InnoDB `SELECT ... FOR UPDATE` row locks on involved `financial_accounts` (always sorted `ORDER BY id ASC` to prevent deadlocks).
- **Transport & Cookie Security:** Stateful SPA routes enforce CSRF verification and `HttpOnly`, `SameSite=Lax`, `Secure` (production) cookies; outbound FX and AI HTTP clients enforce TLS 1.2+ with strict timeouts.

---

## 5. Vue 3 + TypeScript SPA Architecture (Part 3)

Governed by [`ADR-012`](DECISION_LOG.md#adr-012--vue-3-script-setup-langts--strict-typescript-decimalstring) through [`ADR-016`](DECISION_LOG.md#adr-016--pure-vue-3-dashtreme-adaptation-without-jquery--strict-xsscsp-hygiene).

### 5.1 Frontend Source Structure (`frontend/src/`)
- `assets/` — Finora brand marks and self-hosted Dashtreme Gaussian background textures (`bg-theme1`–`bg-theme6`).
- `components/ui/` — Reusable Dashtreme-adapted primitives (`FinCard`, `FinKpiStrip`, `FinDataTable`, `FinMoneyInput`, `FinDrawer`, `FinConfirmDialog`, `FinEmptyState`, `FinSkeleton`).
- `composables/` — `useTheme`, `usePrivacyBlur`, `useProgressiveDisclosure`, `useUnsavedChangesGuard`, `useMoneyFormatter`.
- `layouts/` — `AuthLayout.vue` (`.card-authentication1` centered glass card) and `AppShellLayout.vue` (250px sidebar, 60px topbar, 260px theme-switcher drawer).
- `modules/<domain>/` — Lazy-loaded domain views, forms, and local sub-components for all 16 modules.
- `router/` — Vue Router 4 definitions enforcing `requiresAuth`, `guestOnly`, and `requiresOnboardingComplete`.
- `services/api/` — Typed Axios client (`http.ts`) + per-domain API adapters.
- `stores/` — Pinia stores (`useAuthStore`, `useProfileStore`, `useUiStore`, and module stores).
- `types/` — Shared TypeScript DTOs defining `export type DecimalString = string` and `MonetaryValue`.
- `utils/` — Locale-aware `Intl.NumberFormat` helpers and non-authoritative preview calculators.

### 5.2 Theme Persistence, `DecimalString` & Axios Interceptor Contracts
1. **Theme & Privacy-Blur Sync (`useUiStore`):** Persists active theme (`bg-theme1`–`bg-theme15` or `bg-theme-light`) and `privacy_blur_enabled` in `localStorage` for instant zero-flash pre-auth paint, and syncs to `user_settings` via `/api/v1/settings` upon authentication.
2. **Strict `DecimalString` Transport:** Every monetary, FX, interest, and quantity field in TypeScript interfaces uses `DecimalString` (`string`), never `number`. Live form previews (e.g., split-sum remainder) are visual guidance only; the backend response is authoritative.
3. **Axios Interceptors (`http.ts`):** Bootstraps `/sanctum/csrf-cookie`, injects `Idempotency-Key: <UUIDv4>` on financial `POST` mutations, maps `422` validation errors directly to form field error bags, and clears Pinia auth state + redirects to `/login` on `401`.
4. **XSS & CSP Hygiene:** Zero `v-html` on untrusted user or AI strings; dirty financial forms prompt confirmation on route leave (`useUnsavedChangesGuard`).

---

## 6. Security, Tenant Isolation, Concurrency Locking & Audit Architecture (Part 4)

### 6.1 Three-Layer Tenant Isolation & Anti-Enumeration Policy
1. **Layer 1 — Eloquent Global Scope (`BelongsToUser`):** Every user-owned model applies `where('user_id', auth()->id())` automatically on reads and assigns `user_id` on writes. Scoped route-model binding returns **`404 Not Found`** when User B requests User A's resource ID, preventing cross-user ID enumeration.
2. **Layer 2 — Explicit Laravel Policies:** Every controller invokes `$this->authorize(...)` verifying `$model->user_id === $user->id` (returning `403 Forbidden` on explicit policy denial).
3. **Layer 3 — Scoped Foreign-Key Validation (`FormRequest`):** Every foreign key accepted in a request body (`financial_account_id`, `counter_account_id`, `category_id`, `liability_id`, `asset_id`, `document_id`, `income_activity_id`) MUST validate with `Rule::exists('<table>', 'id')->where('user_id', $request->user()->id)` so User B can never link User A's records.

### 6.2 Deadlock-Safe Financial Concurrency Control
Whenever an operation mutates two or more `financial_accounts` (e.g., Transfer `Account A -> Account B`, or concurrent repayments):
1. Acquire optional user-level Redis mutex `finora:lock:ledger:u:{user_id}` (TTL `10s`, wait `5s`).
2. Inside `DB::transaction()`, collect all involved `financial_accounts.id` values, **sort strictly ascending (`ORDER BY id ASC`)**, and execute `FinancialAccount::whereIn('id', $sortedIds)->orderBy('id')->lockForUpdate()->get()`.
3. Uniform ascending lock order mathematically eliminates AB/BA InnoDB deadlocks under concurrent transfers.

### 6.3 Audit Trail & Zero-Secret Logging Law
- **Events Recorded in `audit_logs` (Append-Only):** Authentication (login, logout, failed login, password reset, 2FA, session revocation), profile/base-currency/FY changes, account archival, reconciliation adjustments, transaction void/edit reversals, reconciled-override actions, data exports/purges, and document access (`document_access_logs`).
- **Zero-Leakage Logging Law:** Passwords, Sanctum tokens, TOTP secrets, recovery codes, and raw personal financial balances **MUST NEVER** be written to `storage/logs/laravel.log` or unredacted `audit_logs.metadata_json`.

### 6.4 Private Document Upload Threat Model
- Allowed formats strictly restricted to `PDF`, `JPEG`, `PNG`, `WebP` verified by server-side magic-byte inspection (`finfo_file`)—never trusting client `Content-Type` or filename extension.
- Files stored on `Storage::disk('private')` outside webroot under randomized UUID paths (eliminating path traversal and direct URL guessing); streamed with `X-Content-Type-Options: nosniff` and safe `Content-Disposition`.

### 6.5 AI Privacy, PII Redaction & Prompt-Injection Defense
- Before sending any financial context to an external/local LLM gateway (Phase 22), `AiContextRedactor` strips all PII fields (`email`, `phone`, `account_number_last4`, `lender_name`, `branch_name`, `ticket_number`, `counterparty_name`, `participant_name`, `registration_number`, raw notes containing personal identifiers) and passes only anonymized category/account labels and pre-computed PHP decimal DTOs.
- AI tool schemas are strictly read-only (`App\Domains\Intelligence\*` has zero dependency on `LedgerPostingService`, verified by Pest `arch()` test `NT-06`).

### 6.6 OWASP Top 10 / ASVS Level 2 Control Mapping
| OWASP / ASVS Risk | Finora Architectural Control | Verification in [`docs/TESTING_STRATEGY.md`](TESTING_STRATEGY.md) |
| :--- | :--- | :--- |
| **Broken Access Control (IDOR)** | `BelongsToUser` + Policies + user-scoped `Rule::exists` | Layer 3: 5-Point Cross-Tenant IDOR Checklist |
| **Injection (SQL / Path)** | Eloquent parameterized queries + allow-listed locales/timezones + UUID paths | Layer 3: Feature & Validation Tests (`LOC-06`) |
| **CSRF & Session Hijacking** | Sanctum SPA CSRF + `HttpOnly`/`Secure`/`SameSite=Lax` + revocable `user_sessions` | Layer 3: Auth & Session Feature Tests |
| **XSS & CSP** | Vue text interpolation, zero `v-html` on untrusted strings, strict CSP | Layer 4: Vitest Component Tests + Phase 24 Audit |
| **Cryptographic & Secret Storage** | Argon2id/Bcrypt passwords, encrypted TOTP/recovery codes, zero-secret logs | Layer 3: Security & Serialization Assertions |
| **Insecure File Uploads** | Magic-byte MIME check, `Storage::disk('private')`, `nosniff`, access logs | Layer 3: Document Vault Security Tests |
| **Rate Limiting & Abuse** | Tiered Redis throttlers (`auth`, `standard-api`, `uploads`, `exports`, `ai`) | Layer 3: `429` & `Retry-After` Feature Tests |
