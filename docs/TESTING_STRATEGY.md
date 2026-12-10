# FINORA — MASTER QUALITY ASSURANCE & FINANCIAL VERIFICATION STRATEGY

**Last Updated:** 2026-12-10  
**Step ID:** `FIN-P01-S09`  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) | [`FINORA_TECHNICAL_REQUIREMENTS.md`](../FINORA_TECHNICAL_REQUIREMENTS.md)

---

## 1. Core Quality Laws & Completion Gate

1. **Zero-Failure Gate:** No mini-step (Phases 04–25) may be marked `Completed` in [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md) if any existing or newly added test, linter, or static-analysis check fails.
2. **Exact Decimal String Assertion Law:** Tests verifying monetary calculations MUST assert **exact string equality** (e.g., `expect($result)->toBe('33.34')` or `'33.3400'`). Loose floating-point delta assertions (`assertEqualsWithDelta`) are **strictly forbidden** for currency amounts.
3. **Dedicated MySQL 8.0 Test Database Policy (`finora_testing`):** Backend integration and feature tests MUST run against a dedicated **MySQL 8.0+ (`finora_testing`)** database using `RefreshDatabase` with `STRICT_TRANS_TABLES` enabled—**never SQLite**—so MySQL `DECIMAL(19,4)`, `DECIMAL(24,10)`, `ENUM`, `CHAR(3)`, composite indexes, and foreign-key constraints are genuinely exercised.

---

## 2. The Five Testing Layers (Finora Test Pyramid)

| Layer | Location | Tooling | Execution Scope & Guarantees |
| :--- | :--- | :--- | :--- |
| **1. Pure Financial Math Unit Tests** | `backend/tests/Unit/Domains/...` | Pest (zero DB) | Asserts every worked test vector (`TV-01`–`TV-29`) in [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md), rounding, Largest Remainder splits, FX fallbacks, all 9 loan/pawn conventions, depreciation, FIFO/Weighted Avg, and zero-denominator `null` guards. |
| **2. Ledger, Concurrency & Arch Integration Tests** | `backend/tests/Integration/...` | Pest + MySQL `finora_testing` | Verifies zero-sum `journal_lines`, atomic `DB::transaction()` rollback on injected failure, `Idempotency-Key` replay safety, mirror reversal immutability, prospective schedule versioning (`NT-01`–`NT-05`), and Pest `arch()` boundary rules (`NT-06`). |
| **3. API Feature & Cross-Tenant Security Tests** | `backend/tests/Feature/Api/V1/...` | Pest + Sanctum + MySQL | Tests every `/api/v1` endpoint for happy paths, `401` unauthenticated, `403`/`404` cross-tenant IDOR denial, `422` validation envelopes (scientific notation, `NaN`, archived accounts), and canonical string-backed JSON monetary payloads. |
| **4. Frontend Unit & Component Tests** | `frontend/tests/...` | Vitest + Vue Test Utils | Verifies Pinia stores, progressive disclosure (`essential`/`balanced`/`advanced` + Data-Presence rule), Privacy-Blur toggle, form validation, loading/empty/error states, and `FinMoneyInput` string precision. |
| **5. End-to-End Critical Financial Journeys** | `e2e/tests/...` (Phase 24) | Playwright | Exercises full browser flows: onboarding, multi-currency transfer, split expense, CSV import, gold pawn renewal/redemption, net worth verification, and PDF/CSV report export. |

---

## 3. Reusable Financial Invariant Assertion Helpers (Built in Phase 06)

Phase 06 implements shared Pest assertion helpers under `backend/tests/Support/FinancialAssertions.php`, reused across Phases 07–24:
- **`assertLedgerBalanced(User $user): void`** — Queries every posted `journal_entry` for `$user` and asserts `bccomp(SUM(debit_base_amount), SUM(credit_base_amount), 4) === 0`, minimum 2 lines, zero dual-sided lines, and zero-amount line absence.
- **`assertAccountMatchesLedger(FinancialAccount $account): void`** — Asserts the account's current balance matches the exact `bcmath` sum of all posted `journal_lines` for that account's linked `ledger_account_id`.
- **`assertScenarioZeroLedgerMutation(callable $fn): void`** — Snapshots `journal_entries`, `journal_lines`, `transactions`, and `financial_accounts` counts/checksums before and after executing `$fn`, asserting 100% immutability.

---

## 4. Mandatory Cross-Tenant IDOR Security Checklist

Every resource controller and nested child route added in Phases 05–23 MUST ship with negative authorization tests covering all 5 checks:

| Check | Actor & Action | Required HTTP Response & Side-Effect Assertion |
| :--- | :--- | :--- |
| **1. Unauthenticated** | Guest calls any protected route | `401 Unauthorized` |
| **2. Index Isolation** | User B calls `GET /api/v1/{resource}` | `200 OK` returning **zero** records belonging to User A |
| **3. Direct Object Access** | User B calls `GET / PUT / PATCH / DELETE` on User A's `{id}` | `403 Forbidden` or `404 Not Found`; User A's DB row remains 100% unchanged |
| **4. Nested Child Route** | User B calls `POST/GET/DELETE` on User A's nested sub-resource (e.g., `/liabilities/{A_id}/payments`) | `403` or `404`; zero child rows created or leaked |
| **5. Foreign-Key Injection** | User B submits `POST`/`PUT` referencing User A's `account_id`, `category_id`, `asset_id`, or `document_id` | `422 Unprocessable Entity` or `403 Forbidden`; zero cross-tenant linkage |

---

## 5. Static Analysis, Formatting & Factory Standards

### Mandatory Static Analysis & Formatting Gates
- **Backend Formatting:** `composer lint` (`./vendor/bin/pint --test` using `backend/pint.json`, zero style drift; `composer lint:fix` to auto-format).
- **Backend Static Analysis:** `composer analyse` (`./vendor/bin/phpstan analyse` using `backend/phpstan.neon`, Larastan **Level 6+**, zero errors).
- **Backend Test Suite:** `composer test` (`./vendor/bin/pest` against MySQL `finora_testing`).
- **Combined Backend Quality Gate:** `composer quality` (runs `@lint`, `@analyse`, `@test` sequentially; fails fast on any error).
- **Frontend Type Checking:** `npm run type-check` (`vue-tsc --noEmit`, strict TypeScript mode, zero errors).
- **Frontend Linting:** `npm run lint` (ESLint Vue 3 + TypeScript rules, zero errors).

### Test Data Factory Standards
- Every domain model provides a deterministic Laravel Factory (`FinancialAccountFactory`, `TransactionFactory`, `LiabilityFactory`, `PawnPledgeFactory`, `AssetFactory`, `VehicleFactory`).
- Factories use explicit, relative, or injected `CarbonImmutable` dates (never brittle hardcoded current-month assumptions) and generate realistic multi-currency, 0/2/3-decimal, and valid `DECIMAL` string values.

---

## 6. Financial Rules Coverage Cross-Check (`docs/FINANCIAL_RULES.md`)

| `FINANCIAL_RULES.md` Section | Designated Test Layer(s) | Primary Verification Target |
| :--- | :--- | :--- |
| **Sec 1** Precision, JSON Contract & Input Security | Layer 1 (Unit) + Layer 3 (API Feature) | `DECIMAL` ceilings, string JSON contract, reject `1e5`/`NaN`/`Infinity` |
| **Sec 2** Minor Units, `HALF_UP` & Largest Remainder | Layer 1 (Unit) | `TV-01`–`TV-09` (`JPY`, `KWD`, `100.00/3`, 7-way tie-break) |
| **Sec 3** Multi-Currency FX & Frozen Snapshots | Layer 1 (Unit) + Layer 2 (Integration) | `TV-10`–`TV-12`, 6-step FX fallback, `HTTP 422 FX_RATE_UNAVAILABLE` |
| **Sec 4–5** Double-Entry Matrix & Reversals | Layer 2 (Integration) + Layer 3 (Feature) | All 18 posting events, `assertLedgerBalanced`, mirror reversals, tenant isolation |
| **Sec 6–7** Loans, Leases & Gold Pawn Math | Layer 1 (Unit) + Layer 2 (Integration) | `TV-13`–`TV-21`, all 9 conventions, EAR/IRR, pawn renewal/redemption |
| **Sec 8–9** Net Worth, Valuations & Cost Basis | Layer 1 (Unit) + Layer 2 (Integration) | `TV-22`–`TV-26`, anti-double-counting, salvage floor, `FIFO`/`Weighted Avg` |
| **Sec 10** Cost Centers & Financial Ratios | Layer 1 (Unit) + Layer 3 (Feature) | `TV-27`–`TV-29`, `cost/km`, `net/hr`, zero-denominator `null` guards |
| **Sec 11** Temporal Immutability & Sandbox Isolation | Layer 2 (Integration) + `arch()` | `NT-01`–`NT-06`, schedule versioning, `assertScenarioZeroLedgerMutation` |
