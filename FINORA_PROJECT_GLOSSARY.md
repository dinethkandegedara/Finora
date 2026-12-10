# FINORA — PROJECT GLOSSARY & CANONICAL TERMINOLOGY

**Document ID:** `FINORA-DOC-07`  
**Status:** Baseline Approved  
**Related Documents:** [FINORA_PRODUCT_VISION.md](FINORA_PRODUCT_VISION.md) | [FINORA_FINANCIAL_DOMAIN_MODEL.md](FINORA_FINANCIAL_DOMAIN_MODEL.md) | [FINORA_MASTER_MODULES.md](FINORA_MASTER_MODULES.md)

---

## Purpose

This glossary establishes **one canonical ubiquitous language** across database tables, Laravel domain services, `/api/v1` JSON contracts, Vue 3 TypeScript interfaces, and user-facing labels. Developers and AI agents executing `INSTRUCTION_PROMPTS.md` must use these exact definitions and never invent conflicting synonyms.

---

## A — Accounting & Ledger Terms

| Term | Canonical Definition in Finora |
| :--- | :--- |
| **Base Currency** | The primary ISO-4217 currency selected in a user's `financial_profile` (e.g., `LKR`, `USD`, `EUR`) into which multi-currency balances, reports, and net worth statements are normalized. |
| **Native Currency** | The ISO-4217 currency of a specific `financial_account`, `transaction`, `asset`, or `liability` before conversion to Base Currency. |
| **Minor Unit / Scale** | The smallest indivisible subdivision of an ISO-4217 currency (e.g., `2` decimal digits for `USD`/`LKR`, `0` for `JPY`, `3` for `KWD`). |
| **FX Snapshot (`fx_rate_to_base`)** | The frozen exchange rate recorded on a `transaction` or `journal_line` at posting time. Never overwritten by future exchange rate updates. |
| **Journal Entry (`journal_entries`)** | An atomic, immutable double-entry accounting header representing one balanced financial event (`status`: `posted`, `reversed`). |
| **Journal Line (`journal_lines`)** | An individual debit (`DR`) or credit (`CR`) leg belonging to a `journal_entry`. Within any posted `journal_entry`, `SUM(debit_base_amount) == SUM(credit_base_amount)`. |
| **Reversal Entry** | An immutable compensating `journal_entry` with inverted debits and credits created when voiding or editing a previously posted transaction. |
| **Opening Balance Equity** | The internal `EQUITY` ledger account used as the balancing counter-entry when initializing pre-existing account, asset, or liability balances during onboarding. |
| **Reconciliation** | The workflow comparing Finora's posted account register against an external bank/card statement balance as of a statement cutoff date, marking cleared items and posting explicit `reconciliation_adjustment` entries if discrepancies exist. |

---

## B — Accounts, Transactions & Organization Terms

| Term | Canonical Definition in Finora |
| :--- | :--- |
| **Financial Account (`financial_accounts`)** | A liquid, deposit, credit, or brokerage cash container (`cash`, `bank`, `savings`, `current`, `fixed_deposit`, `digital_wallet`, `credit_card`, `investment`, `foreign_currency`). |
| **Current Balance** | The authoritative sum of all posted ledger movements up to the current date on a `financial_account`. |
| **Available Balance** | Usable spendable liquidity on an account (e.g., `Current Balance - Minimum Hold - Pending Outflows`, or `Credit Limit - Current Debt` on credit cards). |
| **Transfer** | A movement of funds between two `financial_accounts` (same or cross-currency). Transfers affect neither Income nor Expense totals (except explicit transfer fees). |
| **Split Transaction (`transaction_splits`)** | A single payment or receipt whose total amount is allocated across two or more Categories, Tags, or Cost Centers while exactly summing to the parent transaction total. |
| **Refund** | A return of money linked (optionally or explicitly) to a prior Expense, posted as a contra-expense so category spending is not overstated and income is not artificially inflated. |
| **Shared Expense & Reimbursement** | An expense paid on behalf of others where only the user's personal share posts to `Expense`, while the third-party share posts to `SharedExpenseReceivable` until reimbursed. |
| **Duplicate Fingerprint** | A deterministic hash derived from `(user_id, account_id, transaction_date, amount, normalized_description)` used during manual entry and CSV import to warn against duplicate records. |

---

## C — Income, Budgeting & Planning Terms

| Term | Canonical Definition in Finora |
| :--- | :--- |
| **Gross Income** | Total pre-deduction earnings (e.g., gross salary or gross gig fare before tax, pension, insurance, or platform commission deductions). |
| **Income Deduction (`income_deductions`)** | Withholdings subtracted from Gross Income prior to deposit (taxes, EPF/ETF/401k, health insurance, platform fees), explicitly recorded so `Gross - Deductions = Net Deposited`. |
| **Zero-Based Budgeting (ZBB)** | A budgeting methodology where every unit of expected/available period income is explicitly assigned across expense categories, debt payments, and savings goals (`Unassigned = 0`). |
| **Envelope Budgeting** | Virtual earmarking of available liquid funds into category spending buckets (`budget_envelopes`) with configurable period rollover, strictly decoupled from physical bank balances. |
| **Budget Rollover** | The rule governing how unspent (or overspent) category budget variance at period close carries forward into the next budget period (`reset`, `carry_surplus`, `carry_deficit_and_surplus`, `sweep_surplus_to_goal`). |
| **Unallocated Funds** | Liquid budgetable account money that has not yet been earmarked into active budget envelopes or account-linked savings goals. |
| **Recurring Schedule (`recurring_schedules`)** | A versioned recurrence rule generating dated `schedule_occurrences`. Editing a schedule creates/updates future occurrences from an effective date without altering past occurrences. |
| **Financial Safety Margin** | The user-configured minimum cash buffer (fixed amount or days of expenses) below which forecasted daily cash balances trigger a shortfall warning. |
| **What-If Scenario (`financial_scenarios`)** | A completely isolated, non-destructive sandbox simulation layer applying hypothetical adjustments (new purchase, loan, income drop, extra debt payment) over read-only financial projections. |

---

## D — Liabilities, Gold Pawn, Assets & Cost-Center Terms

| Term | Canonical Definition in Finora |
| :--- | :--- |
| **Liability (`liabilities`)** | A financial debt obligation owed by the user (`personal_loan`, `vehicle_lease`, `gold_pawn`, `credit_card`, `borrowed_money`, `mortgage`, `business_personal_liability`, `custom`)—plus symmetrical tracking of `money_lent` receivables under debt/loan tracking. |
| **Reducing Balance Interest** | Interest convention where periodic interest accrues solely on the remaining unpaid principal balance. |
| **Flat-Rate Interest** | Interest convention where periodic interest is calculated on the original initial principal throughout the entire loan tenure. |
| **Gold Pawn Pledge (`pawn_pledges`)** | A collateralized gold loan recording pledged jewellery items, gross/net gold weight (grams), karat purity, lender, pawn ticket number, pawn date, maturity date, renewal history, and redemption payoff calculation. |
| **Pawn Renewal** | Paying accrued pawn interest (and optional partial principal + renewal fee) to extend a gold pawn loan's maturity date under a renewed ticket cycle. |
| **Pawn Redemption** | Final settlement of outstanding pawn principal, accrued interest, and fees to release pledged gold collateral back to `'free'` asset status. |
| **Asset (`assets`)** | A non-bank-account store of economic value (`vehicle`, `property`, `gold_jewellery`, `stock`, `bond`, `mutual_fund`, `cryptocurrency`, `business_ownership`, `equipment`, `other_valuable`). |
| **Ownership Percentage** | The user's fractional legal/economic share (`0.001%`–`100.000%`) of a co-owned asset, scaling its contribution to personal Net Worth. |
| **Net Worth** | `Total Assets (at current valuation × ownership %) - Total Liabilities (principal + unpaid accrued interest/fees)` in Base Currency, strictly deduplicated. |
| **Liquid Net Worth** | Immediately accessible cash, deposits, and marketable liquid investments (net of early-liquidation penalties) minus short-term/revolving liabilities. |
| **Income Activity / Cost Center (`income_activities`)** | A user-defined income-generating pursuit (e.g., Uber/PickMe ride-hailing, food delivery, freelance consulting, rental unit) tracking dedicated revenues, direct operating expenses, working hours, and net profitability. |
| **Maintenance Reserve** | An estimated per-kilometre or periodic wear allowance set aside for upcoming vehicle component replacements (tyres, chain/sprockets, brake pads, major service) so short-term gig cash flow is not mistaken for pure profit. |
| **Progressive Disclosure Tier** | The UI complexity setting (`essential`, `balanced`, `advanced`) controlling whether advanced accounting, interest, valuation, and ledger controls are collapsed behind opt-in expanders or shown inline. |
