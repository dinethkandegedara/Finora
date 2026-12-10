# FINORA — AUTHORITATIVE FINANCIAL CALCULATION & LEDGER RULES

**Last Updated:** 2026-12-10  
**Current Coverage:** Part 1 (Sections 1–3 — `FIN-P01-S03`)  
**Planned Expansions:** Part 2 Double-Entry Posting Matrices (`FIN-P01-S04`), Part 3 Liability & Gold Pawn Math (`FIN-P01-S05`), Part 4 Net Worth, Envelopes & Cost-Center Math (`FIN-P01-S06`)  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`FINORA_FINANCIAL_DOMAIN_MODEL.md`](../FINORA_FINANCIAL_DOMAIN_MODEL.md) | [`FINORA_PROJECT_GLOSSARY.md`](../FINORA_PROJECT_GLOSSARY.md)

---

## 1. Storage, Computation Precision & Transport Standards

### 1.1 Database Column Precision Standards (MySQL 8.0+ InnoDB)
All migrations in Phase 02+ must strictly adhere to these numeric column types. IEEE-754 `FLOAT` and `DOUBLE` columns are **strictly forbidden** for monetary, FX, interest, or ownership fields.

| Domain Concept | MySQL Column Type | Max Value / Precision | Usage Examples |
| :--- | :--- | :--- | :--- |
| **Standard Monetary Amounts** | `DECIMAL(19, 4)` | `±999,999,999,999,999.9999` | Account balances, transaction amounts, `base_amount`, journal debit/credit lines, budgets, loan principal, asset valuations |
| **Exchange Rates (`fx_rate`)** | `DECIMAL(24, 10)` (positive, `> 0`) | 14 integer digits + 10 fractional digits | `exchange_rates.rate`, `transactions.fx_rate_to_base`, `journal_lines.fx_rate_to_base` |
| **Asset & Security Quantities** | `DECIMAL(24, 10)` | 14 integer digits + 10 fractional digits | Crypto units (`BTC`, `ETH`), fractional stock shares, mutual fund units, gold net weight (grams) |
| **Unit Prices (Securities/Crypto)** | `DECIMAL(24, 8)` | 16 integer digits + 8 fractional digits | Per-unit market quotes or purchase lot unit prices |
| **Interest & Percentage Rates** | `DECIMAL(10, 6)` | `9999.999999%` | Loan APR (`18.500000`), monthly/daily rates (`0.050685`), budget allocation percentages |
| **Ownership Percentages** | `DECIMAL(6, 3)` | `0.001` to `100.000` | `assets.ownership_percentage` |

### 1.2 Computation Engine Rules
1. **No Floating-Point Arithmetic:** PHP `float` / `double` and JavaScript `Number` **must never** be used for authoritative monetary calculations, ledger totals, splits, interest accrual, or FX conversions.
2. **Backend-Only Authority:** All financial math executes on the Laravel backend via `MoneyMathService` using PHP `bcmath` (arbitrary-precision decimal strings) at an **internal working scale of `10` decimal places**, rounding **once** at the final posting/output boundary.
3. **Frontend Presentational Role:** Vue 3 (`FinMoneyInput`, formatting helpers) handles user input formatting and display previews only; backend API responses are always the sole source of financial truth.

### 1.3 Canonical JSON Serialization Contract
Every monetary value serialized across `/api/v1` endpoints MUST use fixed-scale decimal strings—never JSON numbers—to prevent IEEE-754 precision loss in JavaScript clients:

```json
{
  "amount": "12500.50",
  "currency_code": "LKR",
  "minor_unit_scale": 2
}
```

- `amount`: Fixed decimal string formatted to exact `minor_unit_scale` decimal places (e.g., `"2369"` for `JPY` scale `0`, `"12500.50"` for `LKR` scale `2`, `"30.746"` for `KWD` scale `3`), using `.` as decimal separator, optional leading `-` for signed values, and **no** thousands separators or currency symbols.
- `currency_code`: Uppercase 3-character ISO-4217 string (`^[A-Z]{3}$`).
- `minor_unit_scale`: Integer matching `currencies.decimal_digits`.

### 1.4 Monetary Input Validation & Security Controls
All Laravel FormRequests accepting monetary strings, FX rates, or quantities MUST enforce strict regex and domain validation before passing strings to `bcmath`:
1. **Strict Decimal Pattern:** Accept only `^-?\d+(\.\d+)?$` (or `^\d+(\.\d+)?$` where unsigned/positive is required).
2. **Explicit Rejections:** Reject scientific notation (`1e5`, `1E-3`), non-numeric tokens (`NaN`, `Infinity`, `-Infinity`, `null` strings), thousands commas (`1,000.00`), currency symbols (`$100`), leading/trailing whitespace, and negative values on unsigned fields (e.g., transaction `amount`, `fx_rate`, `quantity`).
3. **Precision Ceiling Enforcement:** Reject monetary inputs with more fractional digits than the currency's `minor_unit_scale` (unless the endpoint explicitly accepts high-precision unit prices up to `8` decimals or FX rates/quantities up to `10` decimals).
4. **Overflow Guard:** Reject values exceeding the target column's maximum integer magnitude (`15` integer digits for `DECIMAL(19,4)`, `14` integer digits for `DECIMAL(24,10)`).

---

## 2. Currency Minor-Unit Scales, Rounding & Remainder Allocation

### 2.1 Supported Currency Minor-Unit Scales
Currency decimal precision is data-driven via the `currencies.decimal_digits` table (Principle #8 & #9), never hardcoded to `2`:

| Scale (`decimal_digits`) | Representative Currencies / Assets | Minor Unit ($10^{-s}$) | Example Formatted Amount |
| :---: | :--- | :---: | :---: |
| **`0`** | `JPY`, `KRW`, `VND`, `CLP` | `1` | `"2369"` |
| **`2`** | `LKR`, `USD`, `EUR`, `GBP`, `INR`, `AUD`, `CAD`, `SGD` | `0.01` | `"12500.50"` |
| **`3`** | `KWD`, `BHD`, `OMR`, `JOD`, `TND` | `0.001` | `"30.746"` |
| **`4`–`8`** | Securities unit pricing (`4`), Crypto assets (`BTC`, `ETH` up to `8` display / `10` stored) | `0.0001` – `0.00000001` | `"0.00250000"` |

### 2.2 Commercial `HALF_UP` Rounding Law
Finora's default authoritative rounding mode is **Commercial `HALF_UP` (Round Half Away From Zero)** to scale $s$:
- Inspect digit $d_{s+1}$ (the first digit beyond scale $s$):
  - If $d_{s+1} \ge 5$, increment the magnitude of digit $d_s$ by $1$ minor unit ($+10^{-s}$ for positive numbers, $-10^{-s}$ for negative numbers).
  - If $d_{s+1} < 5$, truncate at scale $s$.
- Examples at scale `2`: `10.005` → `10.01`, `10.004` → `10.00`, `-10.005` → `-10.01`.

### 2.3 Largest Remainder Method (No Lost Pennies — Principle #12)
Whenever an exact total amount $A$ (at currency scale $s$) is allocated across $N \ge 2$ lines (split transactions, percentage budget allocations, shared-expense splits, or equal installments), the sum of allocated parts **must strictly equal $A$**:

$$\sum_{i=0}^{N-1} a_i = A$$

**Deterministic Algorithm (`MoneyMathService::allocate`):**
1. For each item $i \in \{0, \dots, N-1\}$ with positive weight $w_i$ (where $w_i = 1$ for equal splits, and $W = \sum w_i$):
   - Compute exact unrounded quota at internal scale `10`: $q_i = \frac{A \times w_i}{W}$.
2. Truncate each $q_i$ toward zero to currency scale $s$: $f_i = \text{trunc}(q_i, s)$.
3. Compute each item's fractional remainder: $r_i = q_i - f_i$.
4. Compute exact integer minor units left to distribute:
   $$k = \text{int}\Big((A - \sum_{i=0}^{N-1} f_i) \times 10^s\Big)$$
   ($k$ is guaranteed to be an exact integer with $0 \le k < N$).
5. Sort item indices by $r_i$ **descending**; break exact ties deterministically by **original index $i$ ascending** (`0, 1, 2, ...`).
6. Add $1$ minor unit ($10^{-s}$) to the first $k$ sorted items.
7. Return allocations in original index order.

---

## 3. Multi-Currency Architecture & Frozen Historical FX Laws

### 3.1 Native Currency vs. Base Currency
- Every `financial_profile` declares one `base_currency_code` (ISO-4217).
- Every `financial_account`, `transaction`, `asset`, and `liability` carries its own native `currency_code`.
- Every financial event stores both its native monetary value (`currency_code`, `amount`) and its base-currency posting snapshot (`base_currency_code`, `fx_rate_to_base`, `base_amount`).

### 3.2 Deterministic FX Rate Lookup Fallback Order
When `ExchangeRateService::resolveRate(from, to, date, manualRate)` resolves an exchange rate for date $D$:

1. **Identity Rule:** If `from === to`, return `"1.0000000000"` immediately.
2. **User-Supplied Manual Rate:** If the user explicitly provided `manualRate` (`> 0`) on the transaction/event (e.g., actual bank wire or card settlement rate), use `manualRate` as-is (stored to scale `10`).
3. **Exact Date Direct Rate:** Query `exchange_rates` for `(from_currency = from, to_currency = to, rate_date = D)`.
4. **Most Recent Prior Direct Rate:** Query `exchange_rates` for `(from_currency = from, to_currency = to, rate_date <= D)` ordered by `rate_date DESC, id DESC` (limit 1). If found and older than the configured staleness threshold (default 7 days), emit a non-blocking staleness warning flag in metadata.
5. **Inverse Rate Derivation:** Resolve `directInverse = rate(to -> from)` using Step 3 (`= D`), then Step 4 (`<= D`). If found, compute `bcdiv('1', directInverse, 10)`.
6. **Explicit Validation Error (Zero Silent Defaults):** If no rate is found in Steps 1–5, throw a domain validation exception (`HTTP 422`, error code `FX_RATE_UNAVAILABLE`) prompting the user to enter a manual FX rate. **Finora MUST NEVER silently fall back to `1.0`!**

### 3.3 Single-Step Conversion & Frozen Historical Snapshot Law
1. **Single-Step Rounding:** Compute `raw = bcmul(nativeAmount, fxRateToBase, 10)`, then round **once** (`HALF_UP`) to `base_currency_code`'s `minor_unit_scale`.
2. **Historical Immutability (Principles #5 & #6):** Once posted, `transactions.fx_rate_to_base`, `transactions.base_amount`, `journal_lines.fx_rate_to_base`, and `journal_lines.base_amount` are **frozen forever**. Importing newer daily or month-end rates into `exchange_rates` **must never** update historical transactions or posted journal lines.
3. **Unrealized FX Revaluation on Foreign Accounts:** For Net Worth and Balance Sheet views as of evaluation date $E$, a foreign account's current base-currency value is computed live as `native_balance_as_of(E) × resolveRate(account_currency, base_currency, E)`. The delta against historical base-currency book value is surfaced strictly as **Unrealized FX Revaluation**, never altering realized cash flow or historical transactions.

### 3.4 Cross-Currency Transfer FX Variance Handling
- **Case A — One Leg Matches Base Currency (e.g., `USD` account -> `LKR` account on an `LKR` base profile):**
  - The user enters exact source outflow (`100.00 USD`) and exact destination inflow (`30,500.00 LKR`).
  - Implied FX rate = `30500.00 / 100.00 = 305.0000000000`. Both journal legs post at `30,500.00 LKR` (`SUM(DR_base) == SUM(CR_base)`), with zero FX variance.
- **Case B — Neither Leg Matches Base Currency (e.g., `EUR` account -> `USD` account on an `LKR` base profile):**
  - Source outflow converts to base currency via `EUR -> LKR` on date $D$ (`CR Asset:EUR_Account`).
  - Destination inflow converts to base currency via `USD -> LKR` on date $D$ (`DR Asset:USD_Account`).
  - Let $\Delta = \text{DR}_{\text{base}} - \text{CR}_{\text{base}}$:
    - If $\Delta > 0$: post `CR Income:FXRealizedVariance` for $\Delta$.
    - If $\Delta < 0$: post `DR Expense:FXRealizedVariance` for $|\Delta|$.
  - Guarantees `SUM(DR_base) == SUM(CR_base)` strictly to the exact minor unit.

### 3.5 Controlled Base-Currency Change Workflow
If a user changes `financial_profiles.base_currency_code` (e.g., relocating from `LKR` to `EUR`):
1. All native `currency_code` and `amount` values across accounts, transactions, assets, and liabilities remain **100% untouched**.
2. A background re-indexing job validates FX rate availability for all historical posting dates (halting with a missing-dates report if any date lacks a resolvable rate).
3. Historical base-currency reporting projections are re-indexed deterministically using each posting date's historical FX rate, original snapshots are preserved in an audit archive, and the base-currency change is permanently recorded in `audit_logs`.

---

## 4. Authoritative Worked Numerical Test Vectors (Phase 06 Pest Assertions)

Phase 06 unit tests (`MoneyMathServiceTest` and `ExchangeRateServiceTest`) MUST assert all 12 test vectors below verbatim:

| Vector ID | Rule Tested | Inputs | Intermediate Exact Calculation (Scale 10) | Expected Authoritative Output |
| :--- | :--- | :--- | :--- | :--- |
| **`TV-01`** | `HALF_UP` positive halfway | `amount = "10.005"`, `scale = 2` | 3rd decimal digit is `5` → round away from zero | `"10.01"` |
| **`TV-02`** | `HALF_UP` negative halfway | `amount = "-10.005"`, `scale = 2` | 3rd decimal digit is `5` → round away from zero | `"-10.01"` |
| **`TV-03`** | `JPY` 0-decimal FX conversion | `15.35 USD` × `154.3200000000 JPY/USD`, target scale `0` | `2368.8120000000` → round `HALF_UP` to scale `0` | `"2369"` (`JPY`) |
| **`TV-04`** | `KWD` 3-decimal FX conversion | `100.00 USD` × `0.3074550000 KWD/USD`, target scale `3` | `30.7455000000` → round `HALF_UP` to scale `3` | `"30.746"` (`KWD`) |
| **`TV-05`** | Equal 3-way split (2-dec) | `total = "100.00"` (`LKR`), `n = 3` | `q = 33.3333333333`, `f = 33.33`, `k = 1` → index `0` gets `+0.01` | `["33.34", "33.33", "33.33"]` (sum `"100.00"`) |
| **`TV-06`** | Equal 7-way split tie-break | `total = "10.00"` (`USD`), `n = 7` | `q = 1.4285714285`, `f = 1.42`, `k = 6` → indices `0..5` get `+0.01` | `["1.43", "1.43", "1.43", "1.43", "1.43", "1.43", "1.42"]` (sum `"10.00"`) |
| **`TV-07`** | Weighted percentage split | `total = "100.01"` (`USD`), weights `[50, 30, 20]` | `q = [50.005, 30.003, 20.002]`, `f = [50.00, 30.00, 20.00]`, `k = 1`, max rem at idx `0` | `["50.01", "30.00", "20.00"]` (sum `"100.01"`) |
| **`TV-08`** | `JPY` 0-decimal equal split | `total = "1000"` (`JPY`), `n = 3` | `q = 333.3333333333`, `f = 333`, `k = 1` → index `0` gets `+1` | `["334", "333", "333"]` (sum `"1000"`) |
| **`TV-09`** | `KWD` 3-decimal equal split | `total = "10.000"` (`KWD`), `n = 3` | `q = 3.3333333333`, `f = 3.333`, `k = 1` → index `0` gets `+0.001` | `["3.334", "3.333", "3.333"]` (sum `"10.000"`) |
| **`TV-10`** | Single-step FX rounding | `19.99 USD` × `301.2575000000 LKR/USD`, target scale `2` | `6022.1374250000` → round once `HALF_UP` to scale `2` | `"6022.14"` (`LKR`) |
| **`TV-11`** | Inverse FX rate fallback | `15000.00 LKR` → `USD`; stored `USD->LKR = 300.0000000000` | `inv = 0.0033333333`; `15000.00 × 0.0033333333 = 49.9999995000` → `HALF_UP` scale `2` | `"50.00"` (`USD`) |
| **`TV-12`** | Cross-currency `EUR->USD` on `LKR` base | Out `100.00 EUR` (`EUR->LKR = 325.00`), In `108.50 USD` (`USD->LKR = 300.00`) | `CR EUR = 32500.00 LKR`, `DR USD = 32550.00 LKR`, `Δ = +50.00 LKR` → `CR FXRealizedVariance 50.00` | `DR = "32550.00"`, `CR = "32500.00" + "50.00" = "32550.00"` (`LKR`) |
