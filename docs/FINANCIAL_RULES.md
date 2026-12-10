# FINORA — AUTHORITATIVE FINANCIAL CALCULATION & LEDGER RULES

**Last Updated:** 2026-12-10  
**Current Coverage:** Complete — Part 1 (Sections 1–3 — `FIN-P01-S03`), Part 2 (Sections 4–5 — `FIN-P01-S04`), Part 3 (Sections 6–7 — `FIN-P01-S05`), Part 4 (Sections 8–10 — `FIN-P01-S06`), Part 5 (Section 11 — `FIN-P01-S07`)  
**Status:** Authoritative Financial & Temporal Integrity Specification Complete (`FIN-P01-S03` – `FIN-P01-S07`)  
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

### 3.6 Authoritative Worked Numerical Test Vectors (Part 1: Precision, Rounding & FX)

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

---

## 4. Double-Entry Ledger Architecture, Classifications & Posting Invariants (Part 2)

Every money-moving module in Finora (Accounts, Transactions, Income, Expenses, Shared Reimbursements, Loans, Gold Pawn, Assets, Investments, and Vehicle Operations) posts exclusively through `LedgerPostingService` inside an atomic MySQL `DB::transaction()`.

### 4.1 The Five Canonical Ledger Classifications

| Classification | Normal Balance | Debit (`DR`) Effect | Credit (`CR`) Effect | Finora Domain Mapping |
| :--- | :---: | :---: | :---: | :--- |
| **`ASSET`** | Debit (`DR`) | Increases (`+`) | Decreases (`-`) | Cash, Bank, Savings, Current, FD, Digital Wallet, Investment Cash, `SharedExpenseReceivable`, `MoneyLentReceivable`, Capitalized Physical & Financial Assets |
| **`LIABILITY`** | Credit (`CR`) | Decreases (`-`) | Increases (`+`) | Credit Cards, Personal Loans, Vehicle Leases, Gold Pawn Loans, Mortgages, Informal Borrowed Money |
| **`EQUITY`** | Credit (`CR`) | Decreases (`-`) | Increases (`+`) | `OpeningBalanceEquity`, `ReconciliationAdjustmentEquity` (non-income/non-expense balance sheet anchors) |
| **`INCOME`** | Credit (`CR`) | Decreases (`-`) | Increases (`+`) | Gross Salary, Freelance, Gig, Business, Rental, Dividends/Interest, Gifts, `RealizedCapitalGain`, positive `FXRealizedVariance` |
| **`EXPENSE`** | Debit (`DR`) | Increases (`+`) | Decreases (`-`) | Personal/Household Categories, Tax/Pension Deductions, `LoanInterestExpense`, `LateFeeExpense`, `TransferFeeExpense`, `RealizedCapitalLoss`, negative `FXRealizedVariance` |

### 4.2 Auto-Provisioned Per-User System Ledger Accounts
When a user's `financial_profile` is created, Finora automatically provisions 10 immutable system ledger accounts (scoped strictly to that `user_id`, `is_system = true`, non-deletable):

| System Account Slug | Display Name | Classification | Primary Purpose |
| :--- | :--- | :---: | :--- |
| `system:opening_balance_equity` | `Opening Balance Equity` | `EQUITY` | Balancing counter-entry for initial account/debt/asset opening balances |
| `system:reconciliation_equity` | `Reconciliation Adjustment Equity` | `EQUITY` | Balancing counter-entry for statement reconciliation discrepancies |
| `system:shared_expense_receivable` | `Shared Expense Receivable` | `ASSET` | Isolates third-party reimbursable shares of shared expenses |
| `system:money_lent_receivable` | `Money Lent Receivable` | `ASSET` | Tracks principal owed to the user from informal/personal lending |
| `system:transfer_fee_expense` | `Transfer Fee Expense` | `EXPENSE` | Captures bank/wallet transfer fees without polluting transfer principal |
| `system:fx_realized_variance` | `FX Realized Variance` | `INCOME` / `EXPENSE` | Balances cross-currency non-base transfer base-currency rounding/rate deltas (`CR` gain / `DR` loss) |
| `system:realized_capital_gain` | `Realized Capital Gain` | `INCOME` | Captures positive `Sale Proceeds - Carrying Cost` on asset/investment disposal |
| `system:realized_capital_loss` | `Realized Capital Loss` | `EXPENSE` | Captures negative `Sale Proceeds - Carrying Cost` on asset/investment disposal |
| `system:loan_interest_expense` | `Loan Interest Expense` | `EXPENSE` | Isolates interest component of loan, lease, mortgage, and gold pawn payments |
| `system:late_fee_penalty_expense` | `Late Fee & Penalty Expense` | `EXPENSE` | Isolates overdue penalties, pawn renewal/ticket fees, and late charges |

### 4.3 Binding Ledger Posting Invariants & Security Controls
1. **Zero-Sum Base-Currency Law:** For every posted `journal_entry`, `SUM(debit_base_amount) - SUM(credit_base_amount) == 0.0000`.
2. **Same-Currency Native Integrity:** If all lines in a `journal_entry` share the same `currency_code`, `SUM(debit_native_amount) - SUM(credit_native_amount) == 0.0000` must also hold.
3. **Line Structure Constraints:**
   - Minimum `2` `journal_lines` per `journal_entry`.
   - Zero-amount lines (`debit == 0.0000 AND credit == 0.0000`) are rejected.
   - Dual-sided lines (`debit > 0 AND credit > 0` on the same row) are rejected.
4. **Archival Posting Guard:** Posting any new event referencing an archived `financial_account` or archived `category` MUST be rejected (`HTTP 422`) until the entity is explicitly unarchived.
5. **Reconciled / Locked Transaction Guard:** Voiding or editing a transaction marked `reconciliation_status = 'reconciled'` is blocked by default (`HTTP 409`). Proceeding requires explicit user override (`force_reconciled_override = true`), writes an `audit_logs` warning, and flags the linked `account_reconciliations` record as `needs_review`.
6. **Strict Tenant Isolation (`user_id` Boundary):** Every `journal_entry` and `journal_line` belongs strictly to one `user_id`. `LedgerPostingService` MUST verify that every referenced `ledger_account_id` belongs to the exact same `user_id` before insert—making cross-user ledger references impossible at both service and database query layers.

### 4.4 Immutable Void, Reversal & Edit-Replacement Mechanics
Posted `journal_entries` (`status = 'posted'`) have **strictly immutable** monetary lines (`journal_lines` are never `UPDATE`d or `DELETE`d):
- **Voiding a Posted Transaction:** Atomically within `DB::transaction()`:
  1. Update original `journal_entry.status = 'reversed'`.
  2. Insert an exact mirror reversal `journal_entry` (`reversal_of_entry_id = original.id`, `status = 'posted'`) swapping `debit` ↔ `credit` on every line while preserving original `currency_code`, `fx_rate_to_base`, and `base_amount`.
  3. Set `transactions.status = 'voided'` and append an immutable `transaction_revisions` audit snapshot.
- **Editing a Posted Transaction:** Atomically within `DB::transaction()`:
  1. Perform the mirror reversal of the prior `journal_entry` (Steps 1–2 above).
  2. Post a new replacement `journal_entry` (`status = 'posted'`) reflecting the edited attributes.
  3. Link both the reversal and replacement entries to the same `transaction_id` revision chain, storing full before/after JSON deltas, actor `user_id`, and timestamp in `transaction_revisions`.

---

## 5. Complete 18-Event Double-Entry Posting Matrix

All examples below use `LKR` as `base_currency_code` (scale `2`) unless noted otherwise. Every template strictly satisfies `SUM(DR_base) - SUM(CR_base) == 0.0000`.

### Event 01 — Positive Account Opening Balance
- **Scenario:** Initialize Bank Savings with `50,000.00 LKR`.
- **Journal Lines:** `DR Asset:BankSavings 50,000.00` | `CR Equity:OpeningBalanceEquity 50,000.00`
- **Balance Proof:** `DR 50,000.00 == CR 50,000.00` (Δ `0.0000`)
- **Statement Impact:** Account Balance `+50,000.00` | Income Statement `0.00` | Cash Flow `0.00` (Opening Balance) | Net Worth `+50,000.00` (initial baseline).

### Event 02 — Credit Card / Loan Opening Balance
- **Scenario:** Initialize Credit Card with `15,000.00 LKR` pre-existing debt.
- **Journal Lines:** `DR Equity:OpeningBalanceEquity 15,000.00` | `CR Liability:CreditCard 15,000.00`
- **Balance Proof:** `DR 15,000.00 == CR 15,000.00` (Δ `0.0000`)
- **Statement Impact:** Credit Card Debt `+15,000.00` | Income Statement `0.00` | Cash Flow `0.00` | Net Worth `-15,000.00` (initial baseline).

### Event 03 — Standard Income
- **Scenario:** Freelance payment of `40,000.00 LKR` deposited to Bank Current.
- **Journal Lines:** `DR Asset:BankCurrent 40,000.00` | `CR Income:Freelance 40,000.00`
- **Balance Proof:** `DR 40,000.00 == CR 40,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `+40,000.00` | Income `+40,000.00` | Operating Cash Flow `+40,000.00` | Net Worth `+40,000.00`.

### Event 04 — Gross-to-Net Salary with Tax & Pension Deductions
- **Scenario:** Gross salary `200,000.00`, Income Tax withheld `25,000.00`, Pension deduction `15,000.00`, Net bank deposit `160,000.00`.
- **Journal Lines:**
  - `DR Asset:BankSalary 160,000.00`
  - `DR Expense:IncomeTaxDeduction 25,000.00`
  - `DR Expense:PensionDeduction 15,000.00` *(or `DR Asset:RetirementAccount 15,000.00` if user tracks pension as a personal asset)*
  - `CR Income:GrossSalary 200,000.00`
- **Balance Proof:** `DR (160,000 + 25,000 + 15,000) = 200,000.00 == CR 200,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `+160,000.00` | Gross Income `+200,000.00`, Deductions/Expenses `+40,000.00` (Net `+160,000.00`) | Cash Flow `+160,000.00` | Net Worth `+160,000.00` (or `+175,000.00` if pension capitalized).

### Event 05 — Standard Expense (Bank / Cash)
- **Scenario:** Groceries paid `8,500.00 LKR` from Cash Wallet.
- **Journal Lines:** `DR Expense:Groceries 8,500.00` | `CR Asset:CashWallet 8,500.00`
- **Balance Proof:** `DR 8,500.00 == CR 8,500.00` (Δ `0.0000`)
- **Statement Impact:** Cash `-8,500.00` | Expense `+8,500.00` | Operating Cash Flow `-8,500.00` | Net Worth `-8,500.00`.

### Event 06 — Credit Card Purchase
- **Scenario:** Electronics bought for `24,000.00 LKR` on Credit Card.
- **Journal Lines:** `DR Expense:Electronics 24,000.00` | `CR Liability:CreditCard 24,000.00`
- **Balance Proof:** `DR 24,000.00 == CR 24,000.00` (Δ `0.0000`)
- **Statement Impact:** Credit Card Debt `+24,000.00` | Expense `+24,000.00` | Cash Flow `0.00` (accrual on credit; cash moves on Event 07) | Net Worth `-24,000.00`.

### Event 07 — Credit Card Bill Payment
- **Scenario:** Pay `24,000.00 LKR` Credit Card bill from Bank Current.
- **Journal Lines:** `DR Liability:CreditCard 24,000.00` | `CR Asset:BankCurrent 24,000.00`
- **Balance Proof:** `DR 24,000.00 == CR 24,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `-24,000.00`, Card Debt `-24,000.00` | Income Statement `0.00` (no double expense!) | Financing Cash Flow `-24,000.00` | Net Worth `0.00`.

### Event 08 — Multi-Category Split Expense
- **Scenario:** Supermarket bill `10,000.00 LKR` split into Groceries `6,500.00`, Household `2,500.00`, Personal Care `1,000.00`.
- **Journal Lines:**
  - `DR Expense:Groceries 6,500.00`
  - `DR Expense:Household 2,500.00`
  - `DR Expense:PersonalCare 1,000.00`
  - `CR Asset:BankCurrent 10,000.00`
- **Balance Proof:** `DR (6,500 + 2,500 + 1,000) = 10,000.00 == CR 10,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `-10,000.00` | Expenses `+10,000.00` across 3 categories | Operating Cash Flow `-10,000.00` | Net Worth `-10,000.00`.

### Event 09 — Same-Currency Transfer (Without Fee & With Fee)
- **9a — Without Fee (`20,000.00 LKR` Bank A → Bank B):**
  - `DR Asset:BankB 20,000.00` | `CR Asset:BankA 20,000.00` → `DR 20,000.00 == CR 20,000.00` (Δ `0.0000`).
  - **Impact:** Bank A `-20,000.00`, Bank B `+20,000.00` | Income Statement `0.00` | Net Cash Flow `0.00` | Net Worth `0.00`.
- **9b — With Transfer Fee (`20,000.00 LKR` Bank A → Bank B + `50.00 LKR` fee):**
  - `DR Asset:BankB 20,000.00`, `DR Expense:TransferFeeExpense 50.00` | `CR Asset:BankA 20,050.00` → `DR 20,050.00 == CR 20,050.00` (Δ `0.0000`).
  - **Impact:** Bank A `-20,050.00`, Bank B `+20,000.00` | Expense `+50.00` (transfer principal excluded) | Cash Flow `-50.00` | Net Worth `-50.00`.

### Event 10 — Cross-Currency Transfer (With FX Variance Check)
- **Scenario (`TV-12`):** Transfer `100.00 EUR` (`EUR->LKR = 325.00`) from EUR Account → `108.50 USD` (`USD->LKR = 300.00`) into USD Account on an `LKR` base profile.
- **Journal Lines:**
  - `DR Asset:USD_Account` (`108.50 USD`, base `32,550.00 LKR`)
  - `CR Asset:EUR_Account` (`100.00 EUR`, base `32,500.00 LKR`)
  - `CR Income:FXRealizedVariance` (`50.00 LKR`, base `50.00 LKR`)
- **Balance Proof:** `DR_base 32,550.00 == CR_base (32,500.00 + 50.00) = 32,550.00` (Δ `0.0000`)
- **Statement Impact:** EUR `-100.00 EUR`, USD `+108.50 USD` | FX Realized Gain `+50.00 LKR` (principal excluded from Income/Expense) | Net Cash Flow `0.00` (FX revaluation `+50.00`) | Net Worth `+50.00 LKR`.

### Event 11 — Expense Refund (Contra-Expense)
- **Scenario:** Merchant refunds `3,000.00 LKR` to Bank Current against a prior Electronics expense.
- **Journal Lines:** `DR Asset:BankCurrent 3,000.00` | `CR Expense:Electronics 3,000.00` *(linked via `parent_transaction_id`)*
- **Balance Proof:** `DR 3,000.00 == CR 3,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `+3,000.00` | Electronics Expense `-3,000.00` (**zero fake Income!**) | Operating Cash Flow `+3,000.00` | Net Worth `+3,000.00`.

### Event 12 — Shared Expense (Personal Share + Third-Party Receivable)
- **Scenario:** User pays `12,000.00 LKR` group dinner (`4,000.00` personal share, `8,000.00` owed by friends).
- **Journal Lines:**
  - `DR Expense:Dining 4,000.00`
  - `DR Asset:SharedExpenseReceivable 8,000.00`
  - `CR Asset:BankCurrent 12,000.00`
- **Balance Proof:** `DR (4,000 + 8,000) = 12,000.00 == CR 12,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `-12,000.00`, Receivable `+8,000.00` | Dining Expense `+4,000.00` (never inflated to `12,000.00`) | Cash Flow `-12,000.00` | Net Worth `-4,000.00`.

### Event 13 — Shared Expense Reimbursement
- **Scenario:** Friends reimburse `8,000.00 LKR` into Bank Current.
- **Journal Lines:** `DR Asset:BankCurrent 8,000.00` | `CR Asset:SharedExpenseReceivable 8,000.00`
- **Balance Proof:** `DR 8,000.00 == CR 8,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `+8,000.00`, Receivable `-8,000.00` | Income Statement `0.00` (never fake Income!) | Cash Flow `+8,000.00` | Net Worth `0.00`.

### Event 14 — Statement Reconciliation Adjustment (Surplus & Deficit)
- **14a — Surplus (`+250.00 LKR` statement higher than book):**
  - `DR Asset:BankCurrent 250.00` | `CR Equity:ReconciliationAdjustmentEquity 250.00` → `DR 250.00 == CR 250.00` (Δ `0.0000`).
  - **Impact:** Bank `+250.00` | Income Statement `0.00` (isolated in Equity unless user recategorizes) | Cash Flow `0.00` (Reconciliation Adj.) | Net Worth `+250.00`.
- **14b — Deficit (`-250.00 LKR` statement lower than book):**
  - `DR Equity:ReconciliationAdjustmentEquity 250.00` | `CR Asset:BankCurrent 250.00` → `DR 250.00 == CR 250.00` (Δ `0.0000`).
  - **Impact:** Bank `-250.00` | Income Statement `0.00` | Cash Flow `0.00` (Reconciliation Adj.) | Net Worth `-250.00`.

### Event 15 — Loan / Gold Pawn Cash Disbursement
- **Scenario:** Gold Pawn loan of `150,000.00 LKR` disbursed in cash.
- **Journal Lines:** `DR Asset:CashWallet 150,000.00` | `CR Liability:GoldPawnLoan 150,000.00`
- **Balance Proof:** `DR 150,000.00 == CR 150,000.00` (Δ `0.0000`)
- **Statement Impact:** Cash `+150,000.00`, Pawn Liability `+150,000.00` | Income Statement `0.00` (borrowed money is not income!) | Financing Cash Flow `+150,000.00` | Net Worth `0.00`.

### Event 16 — Loan / Gold Pawn Repayment (Principal + Interest + Late Fee)
- **Scenario:** Repay `18,500.00 LKR` (`15,000.00` principal, `3,000.00` interest, `500.00` late fee) from Bank Current.
- **Journal Lines:**
  - `DR Liability:GoldPawnLoan 15,000.00`
  - `DR Expense:LoanInterestExpense 3,000.00`
  - `DR Expense:LateFeeExpense 500.00`
  - `CR Asset:BankCurrent 18,500.00`
- **Balance Proof:** `DR (15,000 + 3,000 + 500) = 18,500.00 == CR 18,500.00` (Δ `0.0000`)
- **Statement Impact:** Bank `-18,500.00`, Pawn Principal `-15,000.00` | Expenses `+3,500.00` (interest + fee only) | Cash Flow `-18,500.00` (`-15,000` financing, `-3,500` operating) | Net Worth `-3,500.00`.

### Event 17 — Asset / Investment Purchase (Cash + Financed)
- **Scenario:** Purchase motorcycle for `600,000.00 LKR` (`150,000.00` bank down payment + `450,000.00` vehicle lease).
- **Journal Lines:**
  - `DR Asset:VehicleMotorcycle 600,000.00`
  - `CR Asset:BankCurrent 150,000.00`
  - `CR Liability:VehicleLease 450,000.00`
- **Balance Proof:** `DR 600,000.00 == CR (150,000 + 450,000) = 600,000.00` (Δ `0.0000`)
- **Statement Impact:** Bank `-150,000.00`, Vehicle Asset `+600,000.00`, Lease Liability `+450,000.00` | Income Statement `0.00` | Investing Cash Flow `-150,000.00` | Net Worth `0.00` (Liquid Net Worth `-150,000.00`).

### Event 18 — Asset / Investment Disposal (Realized Gain & Realized Loss)
- **18a — Realized Gain (Carrying Cost `100,000.00`, Sale Proceeds `125,000.00`):**
  - `DR Asset:BankCurrent 125,000.00` | `CR Asset:InvestmentHolding 100,000.00`, `CR Income:RealizedCapitalGain 25,000.00` → `DR 125,000.00 == CR 125,000.00` (Δ `0.0000`).
  - **Impact:** Bank `+125,000.00`, Asset `-100,000.00` | Realized Gain Income `+25,000.00` | Investing Cash Flow `+125,000.00` | Net Worth `+25,000.00`.
- **18b — Realized Loss (Carrying Cost `100,000.00`, Sale Proceeds `85,000.00`):**
  - `DR Asset:BankCurrent 85,000.00`, `DR Expense:RealizedCapitalLoss 15,000.00` | `CR Asset:InvestmentHolding 100,000.00` → `DR 100,000.00 == CR 100,000.00` (Δ `0.0000`).
  - **Impact:** Bank `+85,000.00`, Asset `-100,000.00` | Realized Loss Expense `+15,000.00` | Investing Cash Flow `+85,000.00` | Net Worth `-15,000.00`.

---

## 6. Liability, Loan & Lease Interest Calculation Conventions (Part 3)

Finora **never assumes all loans use a single reducing-balance formula**. Every `liability` row MUST explicitly declare an `interest_convention` enum and `day_count_basis` enum, evaluated by a pluggable `InterestCalculationStrategy` (Phase 13) using `bcmath` at internal scale `10` with final `HALF_UP` rounding.

### 6.1 Supported Day-Count Conventions (`day_count_basis`)

| Basis Enum | Time Fraction Formula $t$ between $d_1$ and $d_2$ | Typical Usage |
| :--- | :--- | :--- |
| **`ACT/365`** | $t = \frac{\text{actual calendar days }(d_2 - d_1)}{365}$ | Standard bank loans, personal loans, gold pawn daily accrual |
| **`ACT/360`** | $t = \frac{\text{actual calendar days }(d_2 - d_1)}{360}$ | Commercial/money-market & short-term credit lines |
| **`30/360`** | $t = \frac{360(Y_2 - Y_1) + 30(M_2 - M_1) + (\min(D_2, 30) - \min(D_1, 30))}{360}$ | Standardized monthly corporate/bond/lease schedules |
| **`WHOLE_MONTHS`** | $t = \frac{m}{12}$ (whole or ceiling-rounded months per lender rule) | Informal monthly lenders & fixed-month pawn schedules |

### 6.2 The Nine Supported Interest Calculation Conventions (`interest_convention`)

1. **`SIMPLE_INTEREST`:**
   $$I = P \times r_{\text{annual}} \times t$$
   Unpaid interest never capitalizes into principal.
2. **`COMPOUND_INTEREST` (`compounding_frequency` ∈ `daily`, `monthly`, `quarterly`, `annually`):**
   $$A = P \left(1 + \frac{r_{\text{annual}}}{m}\right)^{m \cdot t}, \quad I = A - P$$
   Unpaid accrued interest capitalizes into principal at each compounding boundary.
3. **`FIXED_INTEREST_OR_FEE`:**
   Fixed total markup or flat service fee $F \ge 0$ (including `0.00` for interest-free informal loans) allocated across installments or due at maturity.
4. **`REDUCING_BALANCE_AMORTIZED` (Standard EMI Bank Loan / Mortgage / Lease):**
   Periodic rate $i = r_{\text{annual}} / k$ ($k = 12$ monthly, $52$ weekly, etc.):
   $$M = P_0 \times \frac{i(1 + i)^n}{(1 + i)^n - 1}$$
   For each period $t = 1 \dots n - 1$: $I_t = \text{round}_{\text{HALF\_UP}}(P_{t-1} \times i)$, $\text{Principal}_t = M - I_t$, $P_t = P_{t-1} - \text{Principal}_t$.
   - **Final-Installment Rounding Adjustment Law:** On the final period $n$, set $\text{Principal}_n = P_{n-1}$ and $M_n = P_{n-1} + I_n$. This guarantees $\sum_{t=1}^{n} \text{Principal}_t = P_0$ strictly to the exact minor unit with zero residual balance.
5. **`FLAT_RATE_LOAN` (Vehicle Leases, Microfinance & Consumer Finance):**
   Interest is calculated on the **original principal** $P_0$ for the full term:
   $$I_{\text{total}} = P_0 \times r_{\text{flat}} \times \frac{n}{k}, \quad M = \frac{P_0 + I_{\text{total}}}{n}$$
   Per-period principal $= P_0 / n$, per-period interest $= I_{\text{total}} / n$ (final installment absorbs any minor-unit rounding residual).
   - **Mandatory Effective Annual Rate (EAR / IRR) Disclosure:** Solve for periodic IRR $i_{\text{eff}}$ via bisection/Newton-Raphson satisfying $P_0 = \sum_{t=1}^{n} \frac{M}{(1 + i_{\text{eff}})^t}$, then disclose Nominal APR $= i_{\text{eff}} \times k$ and $\text{EAR} = (1 + i_{\text{eff}})^k - 1$.
6. **`DAILY_INTEREST_ACCRUAL`:**
   Accrues $I = P_{\text{current}} \times r_{\text{daily}} \times d$ (where $r_{\text{daily}} = r_{\text{annual}} / 365$ or explicit daily rate) for elapsed days $d$ since last payment/anchor date.
7. **`MONTHLY_INTEREST_ACCRUAL`:**
   Accrues $I = P_{\text{current}} \times r_{\text{monthly}} \times m$ for elapsed billing months $m$ (e.g., `1.5% per month` informal or pawn quotes).
8. **`ANNUAL_INTEREST_ACCRUAL`:**
   Accrues $I = P_{\text{current}} \times r_{\text{annual}} \times y$ per annual cycle or pro-rated fraction.
9. **`CUSTOM_TIERED_LENDER_RULES`:**
   Parameterized JSON rule array of brackets `[{from_day, to_day, rate_basis, rate_value, min_charge_days}]` supporting duration-based rate step-ups, post-maturity penalty rates, and fixed lender/ticket fees.

### 6.3 Repayment Waterfall, Partial Repayments, Prepayments, Missed Payments & Early Settlement
- **Default Repayment Waterfall Order:** `1. Late Fees & Penalties` → `2. Accrued Unpaid Interest` → `3. Unpaid Principal` (configurable per lender rule).
- **Partial Repayment Protection Law:** If a payment $X$ is smaller than `Accrued Late Fees + Accrued Unpaid Interest`, principal reduction is strictly `0.00` (**never negative principal**), and the remaining unpaid interest/fees carry forward explicitly in `accrued_unpaid_interest` / `accrued_unpaid_fees`—never silently forgiven.
- **Advance Principal Prepayments:** Excess payment above scheduled installment reduces `outstanding_principal` immediately and applies the liability's configured `prepayment_mode`:
  - `reduce_term`: keeps scheduled installment $M$ constant and recalculates shorter remaining tenure $n'$.
  - `recast_installment`: keeps maturity date constant and recalculates lower installment $M'$.
- **Missed Payments:** Unpaid interest carries forward; after `grace_period_days`, flat or percentage late fees accrue into `accrued_unpaid_fees`.
- **Early Settlement Payoff Formula:** Every early settlement quote MUST itemize 4 distinct components:
  $$\text{Settlement Payoff} = \text{Unpaid Principal} + \text{Accrued Interest to Settlement Date} + \text{Early Termination Fee} - \text{Unearned Flat-Rate Rebate}$$
  (where unearned flat-rate rebate uses the configured lender method—Actuarial, Pro-Rata, or Rule of 78s—or `0.00` for reducing-balance loans).

### 6.4 Symmetrical Rules for `Money Lent to Others` (`debt_receivables`)
Money lent to family, friends, or borrowers is tracked symmetrically as an `ASSET` (`Money Lent Receivable`):
- Supports `0%` interest informal lending (`FIXED_INTEREST_OR_FEE` with `0.00` fee) as well as interest-bearing personal loans using the same 9 conventions.
- Partial repayments follow the waterfall (`Fees` → `Interest Income` → `Principal Receivable`), reducing `Money Lent Receivable` without inflating personal income (only interest earned posts to `Income:InterestReceived`).

---

## 7. Gold Pawn Accrual, Renewal & Redemption Specification

### 7.1 Pledged Collateral Model & Privacy Controls
A Gold Pawn Loan is a `liabilities` row (`type = 'gold_pawn'`) extended by `pawn_pledges` and `pawn_items`:
- **Collateral Attributes:** Item description, item count, `gross_weight_grams`, `stone_deduction_grams`, `net_gold_weight_grams = gross_weight_grams - stone_deduction_grams` (`DECIMAL(10,4)`), `karat_purity` (`18K`, `21K`, `22K`, `24K`), assessed value at pawn date, lender name, branch, ticket number, `pawn_date`, `accrual_anchor_date`, and `maturity_date`.
- **Sensitive PII & Security Control:** Pawn ticket numbers, lender branch details, and personal borrower/lender contact names are classified as **sensitive personal financial PII**. They require strict `user_id` tenant isolation, private encrypted storage for ticket images/PDFs (Phase 19), and mandatory redaction before constructing any AI assistant context (Phase 22).

### 7.2 Minimum-Interest-Period Floor & Tiered Rate Escalation
Let $d = \max(0, \text{evaluation\_date} - \text{accrual\_anchor\_date})$ be elapsed calendar days since the pawn date (or last renewal anchor):
1. **Minimum-Interest-Period Floor:** Effective chargeable days $d_{\text{eff}} = \max(d, d_{\min})$ (e.g., `15` days or `30` days). Redeeming on Day 5 with a 15-day floor still accrues 15 days of interest.
2. **Tiered / Overdue Escalation:** Interest is summed piecewise across configured day brackets at internal scale `10` before a single final `HALF_UP` rounding:
   - Regular tenure days $1 \dots D_{\text{mat}}$ at regular rate $r_1$.
   - Overdue post-maturity days $> D_{\text{mat}}$ at overdue penalty rate $r_2$.

### 7.3 Interest-Only Renewal vs. Partial-Principal Renewal
- **Interest-Only Renewal:** Pays `accrued_interest + renewal_fee`; appends an immutable `pawn_renewals` row (`cycle_start_date`, `renewal_date`, `interest_paid`, `principal_paid = 0.00`, `fee_paid`, `old_ticket_number`, `new_ticket_number`, `new_maturity_date`); resets `accrual_anchor_date = renewal_date` and extends `maturity_date`; `outstanding_principal` remains unchanged.
- **Partial-Principal Renewal:** Pays `accrued_interest + partial_principal + renewal_fee`; appends immutable `pawn_renewals` row; reduces `outstanding_principal -= partial_principal`; resets `accrual_anchor_date = renewal_date` so Cycle 2 interest accrues strictly on the reduced principal. Historical Cycle 1 interest payments remain preserved forever.

### 7.4 Exact Redemption Payoff Formula & Asset Coupling
$$\text{Redemption Payoff} = \text{Outstanding Principal} + \text{Accrued Unpaid Interest (to Redemption Date)} + \text{Applicable Lender/Ticket Fees} - \text{Credits}$$
Upon full redemption (`outstanding_principal == 0.00`), `pawn_pledges.status` transitions to `'redeemed'` and any linked Module 09 Gold Asset transitions `pledge_status: 'pledged'` → `'free'`.

### 7.5 Authoritative Worked Numerical Test Vectors (Part 3: Loans, Leases & Gold Pawn)

Phase 13 Pest unit tests MUST assert all 9 vectors (`TV-13` – `TV-21`) verbatim:

| Vector ID | Convention / Scenario | Inputs | Exact Authoritative Expected Output |
| :--- | :--- | :--- | :--- |
| **`TV-13`** | Simple Interest (`ACT/365`) | `P = 100,000.00 LKR`, `r = 12%` annual, `100` days | `I = 3,287.67 LKR`; Total Payoff = `103,287.67 LKR` |
| **`TV-14`** | Compound Interest (Monthly, 12m) | `P = 100,000.00 LKR`, `r = 12%` annual (`m = 12`), `1` year | `A = 112,682.50 LKR`; `I = 12,682.50 LKR` |
| **`TV-15`** | 12-Month Reducing-Balance EMI + Final-Installment Adjustment | `P = 120,000.00 LKR`, `r = 12%` annual (`i = 0.01`), `n = 12` | `EMI = 10,661.85`; Month 1: `Prin = 9,461.85`, `Int = 1,200.00`, `Bal = 110,538.15`; Month 12: `Prin = 10,556.35`, `Int = 105.56`, `Pay = 10,661.91`, `Bal = 0.00`; `SUM(Prin) = 120,000.00`, `Total Int = 7,942.26` |
| **`TV-16`** | 24-Month Flat-Rate Vehicle Lease + EAR / IRR Disclosure | `P = 240,000.00 LKR`, `r_flat = 10%` annual, `n = 24` months | `Total Int = 48,000.00`; `EMI = 12,000.00` (`10,000.00` prin + `2,000.00` int); Monthly IRR = `1.513084%`; Nominal APR = `18.16%`; **EAR = `19.75%`** |
| **`TV-17`** | Partial Repayment < Accrued Interest (Waterfall Guard) | `P = 50,000.00`, `Late Fee = 500.00`, `Accrued Int = 2,000.00`, Payment = `1,800.00` | `Fee Paid = 500.00`, `Int Paid = 1,300.00`, `Prin Paid = 0.00`; `Carried Unpaid Int = 700.00`; `Remaining Prin = 50,000.00` |
| **`TV-18`** | 22K Gold Pawn — 15-Day Minimum Floor Early Redemption | `P = 100,000.00`, `r = 18%` (`ACT/365`), `min_days = 15`, `ticket_fee = 250.00`, redeemed Day `5` | `d_eff = 15` days; `I = 739.73`; Redemption Payoff = `100,989.73 LKR` |
| **`TV-19`** | 22K Gold Pawn — Partial-Principal Renewal + Cycle 2 Redemption | `22K` Chain (`gross 18.50g`, `stone 0.50g`, `net 18.00g`), `P = 200,000.00`, `r = 18%` (`ACT/365`). Cycle 1: Renew Day `90` paying `50,000.00` prin + `500.00` fee. Cycle 2: Redeem Day `30`. | Cycle 1 Int = `8,876.71`, Renewal Cash = `59,376.71`, New Prin = `150,000.00`. Cycle 2 Int = `2,219.18`, Redemption Payoff = `152,219.18 LKR`; Asset `pledge_status -> 'free'` |
| **`TV-20`** | Gold Pawn Overdue Tiered Rate Escalation | `P = 100,000.00`, Days `1..90` at `18%`, Days `> 90` at `24%` (`ACT/365`), redeemed Day `110` | `I_reg = 4438.3561643836` + `I_overdue = 1315.0684931507` = `5753.4246575342` → `5,753.42`; Redemption Payoff = `105,753.42 LKR` |
| **`TV-21`** | Money Lent to Others (`0%` Informal Loan) | Lent `30,000.00 LKR` (`0%`), repayments `12,500.00` then `10,000.00` | Remaining `Money Lent Receivable = 7,500.00 LKR`; `Interest Income = 0.00 LKR` |

---

## 8. Anti-Double-Counting Net Worth & Liquid Net Worth Specification (Part 4)

All Net Worth snapshots, asset aggregations, and financial health ratios are strictly scoped to the authenticated `user_id` and converted to `financial_profiles.base_currency_code` at the evaluation date $E$'s FX rate.

### 8.1 Strict Source-of-Value Partition (Anti-Double-Counting Law)
To eliminate double counting across Modules 02, 08, and 09, every store of value belongs to **exactly one** partition:

1. **Liquid & Deposit Accounts (`financial_accounts`):** Cash, Bank, Savings, Current, Fixed Deposits, and Digital Wallets. Their ledger balance contributes directly to Total Assets and is **never** duplicated as rows in `assets`.
2. **Investment / Brokerage Accounts (`financial_accounts` of type `investment`):**
   - Uninvested cash sits in the `financial_accounts` cash ledger balance (**Brokerage Cash Sleeve**).
   - Securities/ETF/mutual-fund/crypto holdings sit in `investment_holdings` / `assets` (`linked_financial_account_id = account.id`) valued at `quantity × unit_price × (ownership_percentage / 100)`.
   - Total Investment Value = `Brokerage Cash Sleeve + SUM(Linked Holdings)`. Finora **never** counts both a lump-sum portfolio balance and its constituent holdings.
3. **Standalone Physical & Direct Assets (`assets` with `linked_financial_account_id = NULL`):** Real property, vehicles, gold & jewellery, business ownership, equipment, and valuables. Each contributes:
   $$\text{Personal Asset Share} = \text{round}_{\text{HALF\_UP}}\!\left(\text{Current Valuation}(E) \times \frac{\text{ownership\_percentage}}{100}\right)$$
   where `ownership_percentage` (`DECIMAL(6,3)`) lies in `[0.001, 100.000]` (default `100.000`).
4. **Pledged Gold Asset ↔ Gold Pawn Liability Pairing:** A Gold Asset linked to an active Gold Pawn Loan (`pledge_status = 'pledged'`) remains in Total Assets at its current market valuation, while the Gold Pawn Liability (`outstanding_principal + accrued_unpaid_interest + fees`) enters Total Liabilities. Net Worth contribution equals `Gold Market Value - Pawn Debt` (true net equity, zero double counting).
5. **Personal Receivables:** Ledger balances of `SharedExpenseReceivable` and `MoneyLentReceivable` enter Total Assets.

### 8.2 Total Net Worth & Liquid Net Worth Formulas
$$\text{Total Assets}(E) = \sum \text{Liquid/Deposit Accounts}(E) + \sum \text{Brokerage Cash Sleeves}(E) + \sum \text{Receivables}(E) + \sum \text{Personal Asset Shares}(E)$$

$$\text{Total Liabilities}(E) = \sum |\text{Credit Card Balances}(E)| + \sum \text{Loan/Lease/Mortgage/Pawn Principal}(E) + \sum \text{Accrued Unpaid Interest/Fees}(E)$$

$$\text{Net Worth}(E) = \text{Total Assets}(E) - \text{Total Liabilities}(E)$$

#### Liquid Net Worth Inclusion / Exclusion Matrix
| Category | Included in Liquid Net Worth? | Rule |
| :--- | :---: | :--- |
| Physical Cash, Bank, Savings, Current, Digital Wallets | **Yes** | 100% of ledger balance at evaluation date $E$ |
| Brokerage Uninvested Cash & Marketable Liquid Securities (`is_liquid = true`) | **Yes** | Listed stocks, ETFs, liquid mutual funds, major crypto |
| Fixed Deposits (FDs) | **Conditional** | Included net of configured `early_withdrawal_penalty` (or excluded if non-breakable) |
| Real Estate, Vehicles, Equipment, Private Business Equity | **No** | Illiquid physical/private assets |
| **Pledged Gold (`pledge_status = 'pledged'`)** | **No** | Encumbered collateral cannot be liquidated without settling pawn debt |
| Credit Cards & Short-Term / Revolving Liabilities (due ≤ 12m, incl. active Pawn) | **Subtracted** | Deducted directly from Liquid Assets |

### 8.3 Historical Point-in-Time Net Worth Reconstruction
To compute Net Worth at any past date $D$:
- Resolve every account and liability ledger balance by summing posted `journal_lines` where `entry_date <= D`.
- Resolve every asset's valuation from the latest `asset_valuations` row where `valuation_date <= D` (falling back to `assets.acquisition_cost` if `acquisition_date <= D` and no valuation record exists yet).
- Convert foreign balances using `ExchangeRateService::resolveRate(currency, base_currency, D)`.

---

## 9. Asset Depreciation, Non-Destructive Valuations & Investment Cost Basis

### 9.1 Immutable Acquisition Cost & Valuation History
- `assets.acquisition_cost` and `assets.acquisition_date` are **immutable historical facts**—never overwritten by appraisals or depreciation runs.
- Every appraisal, market quote, or depreciation calculation appends a dated record to `asset_valuations` (`valuation_date`, `valued_amount`, `valuation_method`).

### 9.2 Depreciation Formulas & Salvage Floor Law
For any depreciable asset with `acquisition_cost` $C$, `salvage_value` $S \ge 0$ (default `0.0000`), and `useful_life_years` $L > 0$:
1. **Straight-Line (`straight_line`):**
   $$\text{Annual Dep} = \frac{C - S}{L}, \quad \text{Book Value}(t) = \max\!\big(S,\; C - \text{Annual Dep} \times t\big)$$
2. **Declining Balance (`declining_balance`, annual rate $d \in (0, 1)$):**
   $$\text{Dep}_k = \text{round}_{\text{HALF\_UP}}(\text{Book Value}_{k-1} \times d), \quad \text{Book Value}_k = \max\!\big(S,\; \text{Book Value}_{k-1} - \text{Dep}_k\big)$$
3. **Salvage Floor Invariant:** Depreciated book value **must never fall below `salvage_value`**.

### 9.3 Investment Cost Basis (`FIFO` & `WEIGHTED_AVERAGE`) & Disposal Gain/Loss
When disposing $Q$ units of a security or crypto holding:
- **`FIFO` (First-In, First-Out):** Consume oldest open `investment_lots` (`remaining_qty > 0`, ordered by `purchase_date ASC, id ASC`); `Cost Basis Sold = SUM(consumed_qty × lot_unit_cost)`.
- **`WEIGHTED_AVERAGE`:** `Avg Unit Cost = Total Open Cost Basis / Total Open Quantity` (internal scale `10`); `Cost Basis Sold = round_HALF_UP(Q × Avg Unit Cost)`.
- **Realized Gain / Loss:** $\text{Realized Gain/Loss} = (\text{Gross Sale Proceeds} - \text{Selling Fees}) - \text{Cost Basis Sold}$, posted via Event 18 (`RealizedCapitalGain` / `RealizedCapitalLoss`).

---

## 10. Income Activity, Vehicle Cost-Center Economics & Financial Health Ratios

### 10.1 Anti-Double-Counting Expense Attribution
Direct vehicle and activity operating expenses (fuel, engine oil, filters, tyres, chain/sprockets, brake pads, bearings, cables, servicing, repairs, insurance, licensing) are recorded as **standard Expense Transactions** tagged with `income_activity_id` and/or `vehicle_id`:
- They post to the double-entry ledger **once** (no duplicate personal cash-flow outflow).
- Cost-Center P&L aggregates those tagged transactions alongside non-cash economic allocations (**Maintenance Reserve** and **Vehicle Depreciation**).

### 10.2 Vehicle & Activity Unit-Economics Formulas
1. **Maintenance Reserve per km:**
   $$\text{Maintenance Reserve per km} = \sum_{c \in \text{components}} \frac{\text{Estimated Replacement Cost}_c}{\text{Expected Lifespan km}_c}$$
2. **Operating Cost per km:**
   $$\text{Operating Cost per km} = \frac{\text{Direct Cash Vehicle Expenses} + (\text{Reserve/km} \times \Delta \text{km}) + \text{Period Depreciation}}{\Delta \text{Odometer km}}$$
3. **True Net Activity Profit:**
   $$\text{Net Activity Profit} = (\text{Gross Revenue} + \text{Tips} - \text{Platform Commissions}) - \text{Direct Activity/Vehicle Expenses} - \text{Maintenance Reserve} - \text{Allocated Depreciation}$$
4. **Net Earnings per Working Hour:**
   $$\text{Net Earnings per Hour} = \frac{\text{Net Activity Profit}}{\text{Total Working Hours}}$$

### 10.3 Executive Financial Health Ratios & Zero-Denominator Guardrails
Every ratio and unit-economics service MUST test `bccomp($denominator, '0', 10) <= 0` and return `null` (rendered as `"N/A"` in UI)—**never** throwing `DivisionByZeroError` or returning `Infinity`/`NaN`:

| Metric | Formula | Zero-Denominator Guard (`return null`) |
| :--- | :--- | :--- |
| **Savings Rate (%)** | $\frac{\text{Net Income} - \text{Total Expenses}}{\text{Net Income}} \times 100$ | `Net Income <= 0` |
| **Debt-to-Asset Ratio (%)** | $\frac{\text{Total Liabilities}}{\text{Total Assets}} \times 100$ | `Total Assets <= 0` |
| **Debt-to-Income Ratio (DTI, %)** | $\frac{\text{Monthly Scheduled Debt Payments}}{\text{Monthly Gross Income}} \times 100$ | `Monthly Gross Income <= 0` |
| **Liquid Runway (Months)** | $\frac{\text{Liquid Assets}}{\text{Average Monthly Essential Expenses}}$ | `Avg Monthly Essential Expenses <= 0` |
| **Operating Cost per km** | $\frac{\text{Total Vehicle Operating Cost}}{\Delta \text{Odometer km}}$ | `Delta Odometer km <= 0` |
| **Net Earnings per Hour** | $\frac{\text{Net Activity Profit}}{\text{Total Working Hours}}$ | `Total Working Hours <= 0` |

### 10.4 Authoritative Worked Numerical Test Vectors (Part 4: Net Worth, Assets & Cost Centers)

Phase 14, 18, and 20 Pest unit tests MUST assert all 8 vectors (`TV-22` – `TV-29`) verbatim:

| Vector ID | Rule / Formula Tested | Inputs | Exact Authoritative Expected Output |
| :--- | :--- | :--- | :--- |
| **`TV-22`** | Anti-Double-Counting Investment Account | Brokerage cash `$2,000.00` + linked ETF holdings `$8,000.00` | Total Investment Assets = **`$10,000.00`** (never `$18,000.00`) |
| **`TV-23`** | Co-Owned Property + Mortgage Share | Property `10,000,000.00 LKR` (`50.000%` owned) + `3,000,000.00 LKR` (`50%` share of `6M` mortgage) | Personal Asset Share = `5,000,000.00`; Net Equity = **`2,000,000.00 LKR`** |
| **`TV-24`** | Pledged Gold Asset ↔ Gold Pawn Liability | Gold valued `500,000.00 LKR` (`pledged`), Pawn Debt `300,000.00 LKR` | Total Net Worth contribution = **`+200,000.00 LKR`**; Liquid Net Worth contribution = **`-300,000.00 LKR`** |
| **`TV-25`** | Depreciation & Salvage Floor | Cost `600,000.00`, Salvage `100,000.00`, Life `5 yrs`, DB rate `20%` | SL: `100,000/yr`, Yr 3 = `300,000.00`, Yr 6 = **`100,000.00`** (salvage floor). DB: Yr 1 = `480,000.00`, Yr 2 = `384,000.00` |
| **`TV-26`** | Investment Disposal (`FIFO` vs `Weighted Avg`) | Buy `10 @ $100` + `10 @ $120`; Sell `12 @ $130` (`$1,560.00`, `$0` fee) | `FIFO`: Cost `$1,240.00`, Gain **`$320.00`**; `Weighted Avg`: Cost `$1,320.00`, Gain **`$240.00`** |
| **`TV-27`** | Ride-Hailing Weekly Summary & Vehicle Unit Econ | Gross `35,000`, Tips `2,000`, Fee `5,250`, `500 km`, `40 hrs`; Fuel `6,500`, Oil `1,500`, Reserve `5.00/km` (`2,500`), Dep `1,500` | Net Payout `31,750.00`; Total Ops Cost `12,000.00`; **Cost/km = `24.00 LKR`**; **Net Profit = `19,750.00 LKR`**; **Net/hr = `493.75 LKR`** |
| **`TV-28`** | Executive Financial Health Ratios | Gross `200k`, Net `160k`, Exp `120k`, Debt Pmt `30k`, Assets `2,000k`, Liquid `450k`, Debt `500k`, Essential Exp `90k` | Savings Rate = **`25.00%`**; Debt-to-Asset = **`25.00%`**; DTI = **`15.00%`**; Liquid Runway = **`5.00 months`** |
| **`TV-29`** | Zero-Denominator Guardrails | `Net Income = 0`, `Delta km = 0`, `Working Hours = 0`, `Total Assets = 0` | All return **`null`** (`"N/A"` in UI); zero division-by-zero exceptions |

---

## 11. Historical Immutability, Schedule Versioning & Scenario Isolation Rules (Part 5)

To uphold **Product Principles #5 (Historical Preservation) & #6 (Current Estimates Never Overwrite Historical Facts)**, Finora enforces strict temporal immutability and sandbox isolation boundaries across recurring schedules, budgets, what-if planning, and AI services.

### 11.1 Recurring Schedule Versioning & Occurrence State Machine
Every `recurring_schedules` rule generates dated `schedule_occurrences`. Historical occurrences are **strictly immutable** once resolved.

#### Occurrence State Machine
```text
upcoming ──▶ due ──▶ overdue ──▶ completed (linked to posted transaction_id)
   │          │         │
   │          │         └──▶ skipped (explicit user skip with optional reason)
   │          └──▶ completed | skipped | cancelled (only if parent schedule deleted)
   └──▶ completed (early payment) | skipped | cancelled (only if parent schedule deleted)
```

| Current State | Allowed Transitions | Forbidden Transitions |
| :--- | :--- | :--- |
| **`upcoming`** | `due`, `completed` (early pay), `skipped`, `cancelled` | — |
| **`due`** | `overdue`, `completed`, `skipped`, `cancelled` | `upcoming` |
| **`overdue`** | `completed` (late pay), `skipped` | `upcoming`, `due` |
| **`completed`** *(Terminal)* | None via schedule edits (linked transaction uses Section 4.4 void/reversal) | Any mutation by schedule edit or schedule deletion |
| **`skipped`** *(Terminal)* | `completed` (only via explicit user "Undo Skip & Pay") | Silent overwrite by schedule edit |

#### Edit Modes & Mandatory UX Confirmation Semantics
Whenever a user edits a recurring schedule's amount, category, account, or cadence, the UI MUST present an explicit two-option confirmation dialog:
1. **`single_occurrence_override` ("Update only this occurrence"):** Modifies only the selected `upcoming`/`due`/`overdue` occurrence row; does not alter the parent schedule or sibling occurrences.
2. **`prospective_version_split` ("Update this and all future occurrences"):** Sets `effective_to_date = effective_from_date - 1 day` on the prior `recurring_schedule_versions` row, inserts a new version starting at `effective_from_date`, and regenerates only unposted occurrences `>= effective_from_date`. **Retroactive modification of `completed` or `skipped` occurrences is strictly prohibited (`HTTP 422 HISTORICAL_OCCURRENCE_IMMUTABLE`).**

#### Schedule Deletion Law
Deleting or deactivating a `recurring_schedule` cancels **only** unposted `upcoming` and `due` occurrences (`status = 'cancelled'`). All past `completed` occurrences and their linked posted `transactions` remain intact permanently.

### 11.2 Budget Period Closure & Backdated Transaction Policy
- When a `budget_period` closes and its configured rollover rule (`reset`, `carry_surplus`, `carry_deficit_and_surplus`, `sweep_surplus_to_goal`) settles, its closed planned/actual summary is stored as an immutable `closed` snapshot.
- If a user later posts an explicit backdated transaction inside a closed period, Finora **does not** silently overwrite the original closure record: it triggers a deterministic `budget_period_recalculation` job, appends an `audit_logs` trace capturing original vs. revised variance and rollover delta, and surfaces a clear recalculation notice.

### 11.3 Historical Valuations, FX & Ledger Immutability Cross-Reference
- **FX Snapshots (Section 3.3):** Newer `exchange_rates` never alter posted `transactions.base_amount` or `journal_lines.base_amount`.
- **Ledger Entries (Section 4.4):** Posted `journal_lines` are never `UPDATE`d or `DELETE`d; corrections post mirror reversals (`reversal_of_entry_id`) + replacement entries linked via `transaction_revisions`.
- **Asset Valuations (Section 9.1):** `assets.acquisition_cost` is immutable; market updates append dated rows to `asset_valuations`.

### 11.4 What-If Scenario Sandbox Isolation Contract (`Module 12`)
What-If simulations (`financial_scenarios` + `scenario_adjustments`) execute strictly inside an isolated, read-only projection layer:

| Boundary | Binding Specification |
| :--- | :--- |
| **Allowed Read-Only Inputs** | Live `financial_accounts` balances, `recurring_schedules`, `liabilities` / `pawn_pledges` schedules, `budgets`, and `financial_goals` (read via immutable snapshot DTOs). |
| **Strictly Forbidden Write Paths** | **Zero write paths** to `journal_entries`, `journal_lines`, `transactions`, `financial_accounts`, `liabilities`, `pawn_pledges`, `assets`, `budgets`, or `financial_goals`. |
| **Scenario Lifecycle Freedom** | Scenarios may be created, edited, duplicated, compared side-by-side, or deleted freely with **zero side effects** on real financial records. |
| **UX Visual Boundary Rule** | Every scenario view, projection chart, comparison table, and exported summary MUST render a persistent **"SANDBOX SIMULATION"** badge/banner clearly distinguishing simulated balances from live Cash-Flow forecasts. |
| **Service Architecture Enforcement** | `App\Domains\Planning\Services\ScenarioSimulatorService` MUST receive strictly read-only repository interfaces and MUST NEVER inject, instantiate, or invoke `LedgerPostingService`. |

### 11.5 AI Authority Boundary & Read-Only Contract (`Module 16`)
- All services under `App\Domains\Intelligence\*` MUST receive strictly read-only repository interfaces with **zero write access** to `LedgerPostingService` or any financial domain table.
- AI prompts consume **only** pre-computed, backend-verified PHP `bcmath` decimal DTOs (after PII redaction per Section 7.1).
- AI outputs are strictly explanatory narratives and are **never** authoritative for monetary balances, interest payoffs, net worth, or tax/budget totals.

### 11.6 Authoritative Negative Test Scenarios (Phases 15, 17 & 22)
Pest feature and architecture tests MUST assert all 6 negative invariants below:

| Test ID | Invariant Tested | Scenario & Required Assertion |
| :--- | :--- | :--- |
| **`NT-01`** | Prospective schedule split | Editing rent from `45,000.00` to `50,000.00` effective `2027-01-01` leaves `2026-12-01` (`completed`) at `45,000.00` and updates `2027-01-01`+ (`upcoming`) to `50,000.00`. |
| **`NT-02`** | Non-destructive schedule deletion | Deleting a recurring schedule cancels `upcoming`/`due` occurrences while leaving all historical `completed` occurrences and linked `transactions` intact. |
| **`NT-03`** | Completed occurrence guard | Attempting to overwrite a `completed` occurrence via schedule-edit API returns `HTTP 422` (`HISTORICAL_OCCURRENCE_IMMUTABLE`). |
| **`NT-04`** | Scenario zero-write guarantee | Executing a 24-month What-If purchase + lease simulation leaves `journal_entries`, `journal_lines`, `transactions`, and `financial_accounts` row counts and balances 100% identical before and after. |
| **`NT-05`** | Scenario deletion isolation | Deleting a `financial_scenarios` record leaves all live accounts, liabilities, and schedules untouched. |
| **`NT-06`** | DI / Architecture boundary check | Pest architecture test (`arch()`) asserts `ScenarioSimulatorService` and `App\Domains\Intelligence\*` have zero dependency on `LedgerPostingService`. |
