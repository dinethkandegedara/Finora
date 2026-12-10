# FINORA — INTERNATIONALIZATION, REGIONAL FINANCIAL YEAR & NON-HARDCODING SPECIFICATION

**Last Updated:** 2026-12-10  
**Step ID:** `FIN-P01-S08`  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`FINORA_PRODUCT_VISION.md`](../FINORA_PRODUCT_VISION.md) (Principles #8 & #9) | [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md)

---

## 1. ISO & International Standards (Database & API Contracts)

All regional, currency, language, and timezone identifiers follow strict international standards—never free-text country names or ad-hoc abbreviations:

| Domain | Standard | MySQL Column Type | Format & Example | Validation Source |
| :--- | :--- | :--- | :--- | :--- |
| **Currency** | `ISO-4217` | `CHAR(3)` uppercase | `LKR`, `USD`, `EUR`, `GBP`, `JPY`, `KWD` | `currencies` reference table (`decimal_digits`, `symbol`, `symbol_position`) |
| **Country** | `ISO-3166-1 alpha-2` | `CHAR(2)` uppercase | `LK`, `US`, `GB`, `AU`, `IN`, `AE` | `countries` reference table |
| **Locale / Language** | `BCP-47` | `VARCHAR(16)` | `en-US`, `en-GB`, `si-LK`, `ta-LK`, `ar-AE` | Strict allow-list of supported `BCP-47` locale catalogs |
| **Timezone** | `IANA TZ Database` | `VARCHAR(64)` | `Asia/Colombo`, `UTC`, `America/New_York` | PHP `DateTimeZone::listIdentifiers()` allow-list |

### Security Validation Control
Locale and timezone inputs submitted via profile or API headers (`Accept-Language`, `X-Timezone`) MUST be validated strictly against the allow-listed `BCP-47` catalog and `DateTimeZone::listIdentifiers()` respectively to prevent path traversal (e.g., `../../etc/passwd` in translation loaders) or HTTP header injection.

---

## 2. Zero Hardcoded Country Financial Rules (Principle #9)

Core Finora domain services (`LedgerPostingService`, `InterestCalculationStrategy`, `IncomeService`, `Tax/Deduction` calculations, `BudgetService`, `ReportService`) **MUST NEVER** branch on `country_code` (e.g., `if ($profile->country_code === 'US')` is strictly forbidden):
1. **User-Configurable Deductions:** Income deductions (`tax`, `pension`, `insurance`, `platform_fee`, `other`) are user-defined records in `income_deductions` with custom labels (e.g., `EPF`, `PAYE`, `401(k)`, `NI`, `Superannuation`).
2. **User-Configurable Debt & Pawn Rules:** Loan and gold pawn interest conventions, day-count bases, minimum-period floors, and tiered rates are parameterized per `liability` / `pawn_pledge` record.
3. **Permitted Use of `country_code`:** `country_code` may be used **exclusively** during onboarding to suggest editable starter defaults (default base currency, default financial year start month/day, starter category names) that the user can freely customize at any time.

---

## 3. Configurable Financial Year & Quarter Resolution

Every `financial_profile` configures:
- `financial_year_start_month`: integer `1`–`12` (e.g., `1` for Global/US Jan 1, `4` for Sri Lanka/India/UK Apr 1, `7` for Australia Jul 1).
- `financial_year_start_day`: integer `1`–`28` (capped at `28` so every calendar year has an unambiguous start date with zero leap-year drift).

### 3.1 Deterministic Resolution Algorithm
Given any business date $D = (Y, M, d)$ and profile settings $(M_{\text{fy}}, d_{\text{fy}})$:
1. Construct candidate start date in year $Y$: $S_Y = \text{Date}(Y, M_{\text{fy}}, d_{\text{fy}})$.
2. **Current Financial Year Start (`fy_start`):**
   - If $D \ge S_Y$: $\text{fy\_start} = S_Y$, $\text{fy\_end} = \text{Date}(Y + 1, M_{\text{fy}}, d_{\text{fy}}) - 1\text{ day}$.
   - If $D < S_Y$: $\text{fy\_start} = \text{Date}(Y - 1, M_{\text{fy}}, d_{\text{fy}})$, $\text{fy\_end} = S_Y - 1\text{ day}$.
3. **Display Label:** If $M_{\text{fy}} = 1 \land d_{\text{fy}} = 1$, label is `FY YYYY`; otherwise `FY YYYY/(YYYY+1)` (using `fy_start.year` and `fy_end.year`).
4. **Previous Financial Year:** Subtract 1 calendar year from both `fy_start` and `fy_end` (adjusting `fy_end` to `next_fy_start - 1 day` for leap years).
5. **Financial Quarters (`Q1`–`Q4`):**
   - `Q1`: `[fy_start, addMonths(fy_start, 3) - 1 day]`
   - `Q2`: `[addMonths(fy_start, 3), addMonths(fy_start, 6) - 1 day]`
   - `Q3`: `[addMonths(fy_start, 6), addMonths(fy_start, 9) - 1 day]`
   - `Q4`: `[addMonths(fy_start, 9), fy_end]`

---

## 4. Date, Timezone & Leap-Year Recurrence Laws

### 4.1 UTC Timestamps vs. Timezone-Independent Business `DATE`s
1. **Audit & System Timestamps:** `created_at`, `updated_at`, `posted_at`, `deleted_at`, and `last_login_at` are stored in MySQL `TIMESTAMP`/`DATETIME` strictly in **`UTC`** and rendered in the user's IANA timezone on the client.
2. **Business Calendar Dates:** `transaction_date`, `due_date`, `valuation_date`, `pawn_date`, `maturity_date`, `acquisition_date`, and `rate_date` are stored as timezone-independent SQL **`DATE` (`YYYY-MM-DD`)** and serialized in JSON as bare `YYYY-MM-DD` strings (never `YYYY-MM-DDT00:00:00Z`).
3. **Zero ±1 Day Shift Law:** Changing `user_profiles.timezone` (e.g., traveling from `Asia/Colombo` UTC+5:30 to `America/New_York` UTC-5:00) MUST NEVER shift any historical `transaction_date` or `due_date` by ±1 day.

### 4.2 Month-End & Leap-Year (`Feb 29`) Recurrence Clamping
When a recurring schedule specifies day-of-month $d_{\text{rule}} \in \{29, 30, 31\}$ (e.g., monthly bill on the 31st or annual renewal on Feb 29):
- For any target month $(Y, M)$ with $\text{daysInMonth}(Y, M) < d_{\text{rule}}$, the generated occurrence date clamps deterministically to the **last valid day of that month** (`min(d_rule, daysInMonth(Y, M))`).
- Example: Annual Feb 29 schedule fires on `2026-02-28`, `2027-02-28`, and `2028-02-29`—never skipping February and never spilling into March 1.

---

## 5. Locale-Aware Monetary Formatting, i18n & RTL Readiness

### 5.1 Monetary Display Formatting (`Intl.NumberFormat`)
Frontend display helpers format backend decimal strings using the user's `BCP-47` locale for grouping/decimal separators while **strictly preserving the currency's ISO-4217 `decimal_digits`**:
- `minimumFractionDigits = currency.decimal_digits` and `maximumFractionDigits = currency.decimal_digits` (e.g., `JPY` always displays `0` decimals, `LKR`/`USD` display `2`, `KWD` displays `3`).
- Numeric tables and KPI cards apply `font-variant-numeric: tabular-nums` so decimal points and digits align vertically across locales.

### 5.2 String Externalization & RTL Layout Guidelines
- **Backend (`Laravel`):** All validation messages, notification templates, and report headings use Laravel translation keys under `backend/lang/{locale}/`.
- **Frontend (`Vue 3`):** All UI copy, labels, empty states, and ARIA descriptions use `vue-i18n` keys (wired in Phase 23; English `en` baseline keys structured from Phase 04 onward).
- **RTL Readiness:** All custom CSS and Tailwind utilities prefer **CSS Logical Properties** (`ms-*`/`me-*`, `ps-*`/`pe-*`, `start-*`/`end-*`, `text-start`/`text-end`, `margin-inline-start`, `padding-inline-end`) rather than physical `left`/`right`, ensuring clean `dir="rtl"` mirroring for Arabic/Hebrew/Urdu locales without stylesheet rewrites.

---

## 6. Worked Boundary Test Cases (Phases 05, 15 & 23)

| Case ID | Scenario | Input | Exact Expected Result |
| :--- | :--- | :--- | :--- |
| **`LOC-01`** | Apr 1 FY — Last day of prior FY | `fy = (4, 1)`, `D = 2026-03-31` | `FY 2025/2026` (`2025-04-01` – `2026-03-31`), Quarter = **`Q4`** |
| **`LOC-02`** | Apr 1 FY — First day of new FY | `fy = (4, 1)`, `D = 2026-04-01` | `FY 2026/2027` (`2026-04-01` – `2027-03-31`), Quarter = **`Q1`** |
| **`LOC-03`** | Jul 1 FY — Boundary transition | `fy = (7, 1)`, `D = 2026-06-30` vs `2026-07-01` | `2026-06-30` → `FY 2025/2026 (Q4)`; `2026-07-01` → `FY 2026/2027 (Q1)` |
| **`LOC-04`** | Leap-year Feb 29 annual recurrence | Anchor `2024-02-29`, targets `2025`–`2028` | `2025-02-28`, `2026-02-28`, `2027-02-28`, `2028-02-29` |
| **`LOC-05`** | Timezone change immutability | `transaction_date = "2026-12-10"`, switch `Asia/Colombo` → `America/New_York` | `transaction_date` remains `"2026-12-10"` (zero ±1 day shift) |
| **`LOC-06`** | Invalid timezone / locale rejection | `timezone = "Mars/Olympus"`, `locale = "../../etc"` | Rejected with `HTTP 422` allow-list validation error |
