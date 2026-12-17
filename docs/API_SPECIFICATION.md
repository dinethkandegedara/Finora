# FINORA — VERSIONED REST API SPECIFICATION (`/api/v1`)

**Last Updated:** 2026-12-10  
**Step ID:** `FIN-P02-S08`  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`docs/ARCHITECTURE.md`](ARCHITECTURE.md) | [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) | [`docs/DATABASE_SCHEMA.md`](DATABASE_SCHEMA.md)

---

## 1. Global `/api/v1` Conventions & Transport Laws

- **Base Prefix:** `/api/v1` (all endpoints require `Accept: application/json`; state-changing SPA routes use Sanctum CSRF via `/sanctum/csrf-cookie`).
- **Correlation Header:** Every response includes `X-Request-Id: <UUIDv4>` matching structured server logs and `audit_logs.request_id`.
- **Temporal Serialization:**
  - System timestamps: ISO-8601 UTC (`"2026-12-10T05:00:00Z"`).
  - Business calendar dates: bare SQL `DATE` (`"2026-12-10"` — never timezone-shifted).
- **Monetary String Transport (Zero Floating-Point Law):**
  - Financial endpoints **MUST NEVER** accept or return JSON floats for authoritative monetary totals.
  - Input validation enforces `/^-?\d+(\.\d{1,4})?$/` (unsigned `^\d+(\.\d{1,4})?$` where positive required; up to `10` decimals for `fx_rate` / asset quantities and `8` for unit prices).
  - Output monetary objects follow [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) Section 1.3:
    `{ "amount": "12500.50", "currency_code": "LKR", "minor_unit_scale": 2 }`.

---

## 2. Standard Response Envelopes & Query Parameters

### 2.1 Single Resource (`200 OK` / `201 Created`)
```json
{
  "success": true,
  "data": { "id": 101, "amount": "12500.50", "currency_code": "LKR" },
  "meta": { "request_id": "9f2a7b4c-..." }
}
```

### 2.2 Paginated Collection (`200 OK`)
Supports standard `page=1&per_page=25` (max `100`) plus `cursor=<token>` for high-volume transaction feeds, alongside universal query parameters: `filter[field]=value`, `sort=-transaction_date,id`, `date_from=YYYY-MM-DD`, `date_to=YYYY-MM-DD`, and `search=<query>`.
```json
{
  "success": true,
  "data": [],
  "meta": { "current_page": 1, "per_page": 25, "total": 142, "last_page": 6, "request_id": "..." },
  "links": { "next": "/api/v1/transactions?page=2", "prev": null }
}
```

### 2.3 Asynchronous Job Accepted (`202 Accepted`)
Used for CSV imports, PDF/CSV report exports, full portability ZIP archives, and async AI digests:
```json
{
  "success": true,
  "data": { "job_id": 55, "status": "queued", "poll_url": "/api/v1/exports/55" },
  "meta": { "request_id": "..." }
}
```

### 2.4 Structured Error Envelope (`400`, `401`, `403`, `404`, `409`, `422`, `429`, `500`)
```json
{
  "success": false,
  "error": {
    "code": "FX_RATE_UNAVAILABLE",
    "message": "No exchange rate found for EUR -> LKR on 2026-12-10. Please supply a manual rate.",
    "details": { "fx_rate_to_base": ["A manual exchange rate is required."] }
  },
  "meta": { "request_id": "9f2a7b4c-..." }
}
```

---

## 3. `Idempotency-Key` Replay Contract

All financial `POST` mutation endpoints (transactions, transfers, loan/pawn repayments, asset disposals, reconciliations, imports) accept `Idempotency-Key: <UUIDv4>` backed by `idempotency_records` (`24h` TTL):
1. **First Request:** Executes inside `DB::transaction()`, persists `(user_id, idempotency_key, endpoint_hash, payload_hash, response_status, response_body_json)`, and returns `201`/`200`.
2. **Exact Replay (Same Key + Same Payload Hash within 24h):** Returns the cached original status and body verbatim with header `X-Idempotent-Replay: true` without re-posting to the ledger.
3. **Conflicting Reuse (Same Key + Different Payload Hash):** Rejects with `409 Conflict` (`DUPLICATE_IDEMPOTENCY_CONFLICT`).

---

## 4. Canonical Domain Error Code Registry

| Error Code | HTTP | Trigger Condition |
| :--- | :---: | :--- |
| `VALIDATION_FAILED` | `422` | FormRequest validation failure (including scientific notation/`NaN` monetary strings) |
| `LEDGER_UNBALANCED_ENTRY` | `422` | Internal guard: `SUM(DR_base) != SUM(CR_base)` or `< 2` lines |
| `FX_RATE_UNAVAILABLE` | `422` | 6-step FX lookup found no rate and no manual rate supplied |
| `ACCOUNT_ARCHIVED` | `422` | Attempt to post new financial event into an archived `financial_account` |
| `CATEGORY_ARCHIVED` | `422` | Attempt to post new financial event into an archived `category` |
| `INSUFFICIENT_UNALLOCATED_FUNDS` | `422` | Envelope or goal earmarking exceeds available unallocated account liquidity |
| `HISTORICAL_OCCURRENCE_IMMUTABLE` | `422` | Attempt to mutate a `completed`/`skipped` recurring occurrence via schedule edit |
| `RECONCILED_TRANSACTION_LOCKED` | `409` | Editing/voiding a reconciled transaction without `force_reconciled_override = true` |
| `DUPLICATE_IDEMPOTENCY_CONFLICT` | `409` | Reusing an `Idempotency-Key` with a different request payload hash |
| `PAWN_ALREADY_REDEEMED` | `409` | Attempting renewal or redemption on an already redeemed/forfeited pawn pledge |
| `SCENARIO_WRITE_FORBIDDEN` | `403` | Defensive guard rejecting any write path from scenario/AI contexts to ledger |
| `DOCUMENT_MIME_INVALID` | `422` | Uploaded file magic bytes do not match allowed PDF/JPEG/PNG/WebP types |
| `CROSS_TENANT_FORBIDDEN` | `403`/`404` | Attempt to access or reference another user's resource |
| `RATE_LIMIT_EXCEEDED` | `429` | Tier rate limit exceeded (returns `Retry-After` header) |

---

## 5. Rate-Limiting Tiers

| Tier | Route Scope | Limit | Response Header |
| :--- | :--- | :--- | :--- |
| `auth` | `/api/v1/auth/{login,register,forgot-password,2fa}` | `5–10 req/min` per IP + email | `Retry-After`, `X-RateLimit-Remaining` |
| `standard-api` | General authenticated CRUD & reads | `120 req/min` per user | `X-RateLimit-Remaining` |
| `uploads` | `/api/v1/documents`, `/api/v1/imports` | `20 req/min` per user | `Retry-After` |
| `exports` | `/api/v1/reports/exports`, `/api/v1/portability/exports` | `10 req/min` per user | `Retry-After` |
| `ai` | `/api/v1/ai/*` | `15 req/min` per user (daily token budget) | `Retry-After` |

---

## 6. Complete 16-Module `/api/v1` Route Prefix Catalog

| Module / System | Route Prefix(es) | Primary Operations |
| :--- | :--- | :--- |
| **01. Platform Foundation** | `/api/v1/auth/*`, `/api/v1/profile`, `/api/v1/financial-profile`, `/api/v1/settings`, `/api/v1/sessions`, `/api/v1/onboarding` | Auth, Sanctum sessions, profile/FY/currency/theme/privacy-blur, onboarding, 2FA |
| **System A & C (Ledger/FX)** | `/api/v1/reference/{currencies,countries}`, `/api/v1/exchange-rates`, `/api/v1/ledger/{accounts,journals}` | Reference lookups, FX rates, read-only advanced Ledger Inspector |
| **02. Financial Accounts** | `/api/v1/accounts`, `/api/v1/accounts/{id}/reconciliations`, `/api/v1/transfers` | Account CRUD, archival, transfers, statement reconciliation |
| **03. Transactions & CSV** | `/api/v1/transactions`, `/api/v1/transaction-templates`, `/api/v1/imports/batches` | CRUD, splits, void/revisions, bulk ops, CSV import wizard |
| **04. Categories & Tags** | `/api/v1/categories`, `/api/v1/tags`, `/api/v1/categorization-rules` | Tree CRUD, merge/archive, polymorphic tags, rule engine |
| **05. Income Management** | `/api/v1/income-sources`, `/api/v1/income-records`, `/api/v1/expected-incomes` | Gross-to-net payslips, deductions, expected vs. received, forecasts |
| **06. Expense Management** | `/api/v1/merchants`, `/api/v1/subscriptions`, `/api/v1/shared-expenses`, `/api/v1/spending-limits` | Expense metadata, subscriptions, shared splits & reimbursements, limits |
| **07. Budgeting** | `/api/v1/budgets`, `/api/v1/budget-periods`, `/api/v1/envelopes`, `/api/v1/envelope-movements` | Category/ZBB/Envelope/Percentage budgets, rollover, unallocated funds |
| **08. Liabilities & Gold Pawn** | `/api/v1/liabilities`, `/api/v1/liabilities/{id}/{schedule,payments,settlement-quote}`, `/api/v1/pawn-pledges`, `/api/v1/debt-receivables` | 9 interest engines, repayments, gold pawn renewals & redemption calculators |
| **09. Assets & Net Worth** | `/api/v1/assets`, `/api/v1/assets/{id}/{valuations,dispose}`, `/api/v1/investments/holdings`, `/api/v1/net-worth` | Assets, depreciation, FIFO/WAvg lots, live & historical Net Worth |
| **10. Recurring & Calendar** | `/api/v1/recurring-schedules`, `/api/v1/calendar/occurrences` | Prospective schedule versioning, due/overdue/pay/skip, calendar feed |
| **11. Savings & Goals** | `/api/v1/goals`, `/api/v1/goals/{id}/{funding-accounts,contributions,milestones}` | Multi-account earmarking, pace projections, milestones |
| **12. Cash Flow & Planning** | `/api/v1/planning/{cash-flow,safety-rules,debt-payoff,affordability}`, `/api/v1/scenarios` | Runway forecasts, Avalanche/Snowball optimizer, isolated What-If Sandbox |
| **13. Activities & Vehicles** | `/api/v1/activities`, `/api/v1/activities/{id}/summaries`, `/api/v1/vehicles`, `/api/v1/vehicles/{id}/{odometer,fuel,services,components}` | Summary-first gig logs, vehicle maintenance, cost/km & net/hr |
| **14. Reports & Analytics** | `/api/v1/reports/{income-statement,expenses,cash-flow,net-worth,debt,budgets,ratios}`, `/api/v1/reports/exports` | Financial statements, MoM/YoY comparisons, async CSV/PDF exports |
| **15. Documents Vault** | `/api/v1/documents`, `/api/v1/documents/{id}/{download,attachments}` | Private uploads, polymorphic attach/detach, policy-authorized streaming |
| **16. Automation & AI** | `/api/v1/alerts`, `/api/v1/notification-preferences`, `/api/v1/automation-rules`, `/api/v1/ai/{insights,conversations}` | Alerts, IF/THEN rules, scheduled digests, guardrailed read-only AI |
| **System B & F (Portability/Ops)** | `/api/v1/portability/{exports,migrations}`, `/api/v1/health` | Full JSON/ZIP archive export, multi-entity import, liveness/readiness probes |

### 6.1 Public Readiness Probe (`GET /api/v1/health`)
Unauthenticated readiness endpoint returning `200 OK` (or `503 Service Unavailable` if any critical dependency is degraded), strictly omitting hostnames, credentials, PHP version, and internal paths:
```json
{
  "success": true,
  "data": {
    "status": "ok",
    "checks": { "database": "up", "storage": "up" },
    "version": "1.0.0-dev",
    "timezone": "UTC",
    "timestamp_utc": "2026-12-10T06:12:00+00:00"
  },
  "meta": { "request_id": "..." }
}
```

### 6.2 Public Reference Catalog Endpoints (`FIN-P05-S01`)
Read-only (`GET` only, `throttle:60,1`), cached via `Cache::remember` (24h TTL), supporting optional `?search=` substring filtering:

- **`GET /api/v1/reference/currencies`** — Active ISO-4217 currencies (`48` seeded covering `0`, `2`, and `3` decimal digits):
```json
{
  "success": true,
  "data": [
    { "code": "LKR", "name": "Sri Lankan Rupee", "symbol": "Rs", "decimal_digits": 2, "symbol_position": "prefix" }
  ],
  "meta": { "count": 1, "request_id": "..." }
}
```
- **`GET /api/v1/reference/countries`** — Active ISO-3166-1 alpha-2 countries (`53` seeded with onboarding currency, financial year, locale & timezone defaults):
```json
{
  "success": true,
  "data": [
    {
      "code": "LK",
      "name": "Sri Lanka",
      "default_currency_code": "LKR",
      "default_fy_start_month": 4,
      "default_fy_start_day": 1,
      "default_locale": "en-LK",
      "default_timezone": "Asia/Colombo"
    }
  ],
  "meta": { "count": 1, "request_id": "..." }
}
```
- **`GET /api/v1/reference/timezones`** — Full IANA timezone catalog derived from PHP `DateTimeZone::listIdentifiers()`:
```json
{
  "success": true,
  "data": [
    { "identifier": "Asia/Colombo", "region": "Asia", "utc_offset": "UTC+05:30" }
  ],
  "meta": { "count": 1, "request_id": "..." }
}
```


## User Education & Onboarding Progress (Phase 27)

- `GET /api/v1/education/state` — Auto-provisions and returns the authenticated user's `onboarding_checklist`, `completed_tours` (`completed`, `skipped`), `dismissed_tips`, and `help_preferences`.
- `PATCH /api/v1/education/state` — Merges partial checklist step completions, `complete_tour`, `skip_tour`, `dismiss_tip`, or `help_preferences` with strict allow-listed validation.
- `POST /api/v1/education/reset` — Clears completed/skipped walkthrough tours, dismissed tips, and checklist dismissal so users can replay tutorials cleanly.
