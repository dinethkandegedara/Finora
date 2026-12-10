# FINORA — FINANCIAL DOMAIN MODEL & CALCULATION LAWS

**Document ID:** `FINORA-DOC-06`  
**Status:** Baseline Approved  
**Related Documents:** [FINORA_PRODUCT_VISION.md](FINORA_PRODUCT_VISION.md) | [FINORA_MASTER_MODULES.md](FINORA_MASTER_MODULES.md) | [FINORA_TECHNICAL_REQUIREMENTS.md](FINORA_TECHNICAL_REQUIREMENTS.md) | [FINORA_PROJECT_GLOSSARY.md](FINORA_PROJECT_GLOSSARY.md)

---

## 1. Purpose of the Financial Domain Model

Finora manages real personal money, multi-currency accounts, loans, gold pawn pledges, investments, physical assets, and income-generating cost centers. To uphold **Product Principles #1–#12**, all modules operate on a single canonical financial domain model where:

1. **Authoritative monetary math** executes exclusively on the Laravel backend using arbitrary-precision decimal arithmetic (`bcmath` / `brick/money`), never IEEE-754 `float` / `double`, and never trusting client-computed totals.
2. **Every balance-changing financial event** posts an atomic, balanced **Double-Entry Journal Entry** (`journal_entries` + `journal_lines`).
3. **Every domain aggregate** (Account, Transaction, Income Record, Expense, Budget Envelope, Liability, Pawn Pledge, Asset, Goal, Cost Center) has explicit ownership, lifecycle rules, and anti-double-counting invariants.

---

## 2. Monetary Representation, Precision & Multi-Currency Rules

### 2.1 Storage & Precision Standard
- **Standard Monetary Columns:** `DECIMAL(19, 4)` signed/unsigned as appropriate, supporting amounts up to `999,999,999,999,999.9999` (covering 0-decimal currencies like `JPY`, 2-decimal like `USD`/`LKR`/`EUR`/`GBP`, 3-decimal like `KWD`/`BHD`, and 4-decimal unit pricing).
- **Cryptocurrency & Security Unit Quantities:** `DECIMAL(24, 10)` for fractional asset units/shares (`quantity`), paired with `DECIMAL(19, 4)` or `DECIMAL(24, 8)` unit prices.
- **Exchange Rates (`fx_rate`):** `DECIMAL(24, 10)` positive non-zero (`> 0`), representing `1 unit of source_currency = fx_rate units of target_currency`.
- **Interest & Percentage Rates:** `DECIMAL(10, 6)` (e.g., `18.500000` for `18.5%` or `0.050685` daily rate), paired with an explicit basis enum (`APR`, `MONTHLY`, `DAILY`, `FLAT_TERM`).

### 2.2 Rounding & Penny/Minor-Unit Allocation Law
- Default currency rounding mode: **`HALF_UP` (Banker's or Commercial Half-Up configurable per calculation rule; commercial `HALF_UP` to the currency's ISO-4217 minor unit `decimal_digits` for display/posting, e.g., 2 decimals for `LKR`/`USD`, 0 for `JPY`, 3 for `BHD`)**.
- **Remainder Allocation Invariant (No Lost Pennies — Principle #12):**
  Whenever an amount $A$ is divided across $N$ splits, percentage allocations, shared-expense participants, or loan installments:
  $$\sum_{i=1}^{N} a_i = A$$
  Any rounding remainder $R = A - \sum_{i=1}^{N} \text{round}(a_i)$ is deterministically distributed by `1 minor unit` (`0.01` for 2-decimal currencies) across the largest fractional remainders (Largest Remainder Method) or assigned to the final installment, so the sum **always equals $A$ to the exact minor unit**.

### 2.3 Historical FX Snapshot Invariant (Principle #5 & #6)
- Every user financial profile defines one `base_currency_code` (changeable only via a controlled base-currency re-indexing workflow, never silently mutating recorded account currencies).
- Every transaction in a foreign currency stores:
  - `currency_code` (native transaction/account currency)
  - `amount` (in native currency)
  - `base_currency_code` (user's base currency at posting time)
  - `fx_rate_to_base` (`DECIMAL(24,10)`, frozen snapshot at transaction timestamp or user-supplied actual bank rate)
  - `base_amount` (`DECIMAL(19,4)`, deterministic rounded product)
- Updating live or end-of-month FX rates in `exchange_rates` updates **current unrealized base-currency valuation** of foreign accounts/assets for net-worth dashboards, while **never mutating** historical posted `transactions.base_amount` or `journal_lines.base_amount`.

---

## 3. Double-Entry Accounting & Ledger Engine (`Cross-Cutting A`)

Beginners never see debit/credit jargon unless they open the Advanced Ledger Inspector, yet **every balance-affecting operation** posts through `LedgerPostingService`.

### 3.1 Five Fundamental Ledger Account Classifications

| Classification | Normal Balance | Debit (`DR`) Effect | Credit (`CR`) Effect | Finora Domain Mapping |
| :--- | :--- | :--- | :--- | :--- |
| **`ASSET`** | Debit (`DR`) | Increases (`+`) | Decreases (`-`) | Cash, Bank, Savings, Current, FD, Digital Wallet, Investment Cash, Money Lent Receivable, Reimbursable Expense Receivable, Capitalized Physical/Financial Assets |
| **`LIABILITY`** | Credit (`CR`) | Decreases (`-`) | Increases (`+`) | Credit Cards, Personal Loans, Vehicle Leases, Gold Pawn Loans, Mortgages, Money Borrowed |
| **`EQUITY`** | Credit (`CR`) | Decreases (`-`) | Increases (`+`) | Opening Balance Equity, Historical Balance Reconciliation Equity, Unrealized Revaluation Reserve (tracked separately from realized cash flow) |
| **`INCOME`** | Credit (`CR`) | Decreases (`-`) | Increases (`+`) | Salary (Gross), Freelance, Gig Earnings, Business, Commission, Rental, Dividends/Interest, Realized Gains, Gifts |
| **`EXPENSE`** | Debit (`DR`) | Increases (`+`) | Decreases (`-`) | Personal/Household Spending, Tax/Payroll Deductions, Loan/Pawn Interest, Fees, Vehicle Operating Costs, Realized Losses |

### 3.2 Core Ledger Posting Invariants
1. **Zero-Sum Balance Law:** For every posted `journal_entry`, the sum of `debit_base_amount` across all `journal_lines` **must strictly equal** the sum of `credit_base_amount` (`SUM(DR_base) - SUM(CR_base) == 0.0000`), and minimum 2 lines must exist.
2. **Same-Currency Line Integrity:** If all lines in a `journal_entry` share the same `currency_code`, `SUM(DR_native) == SUM(CR_native)` must also hold. For cross-currency transfers (`USD` bank -> `LKR` bank), each leg records its exact native currency amount (`100.00 USD` vs `30,500.00 LKR`), and base-currency equivalence is balanced automatically (using an explicit `FX Realized Variance` line only if neither currency is the base currency and implied rates differ).
3. **Immutability & Reversals:** Posted `journal_entries` (`status = 'posted'`) have immutable monetary lines. Editing or voiding a posted transaction inside `DB::transaction()` either:
   - Marks the original `journal_entry` as `reversed` and posts an exact mirror reversal `journal_entry` (`reversal_of_entry_id`) plus the replacement `journal_entry`, preserving a 100% auditable trail (`Principle #2 & #5`).
4. **Canonical Posting Patterns across Finora Modules:**
   - **Opening Balance (Positive Bank Account):** `DR Asset:BankAccount` / `CR Equity:OpeningBalanceEquity`.
   - **Opening Balance (Existing Credit Card / Loan Debt):** `DR Equity:OpeningBalanceEquity` / `CR Liability:CreditCardOrLoan`.
   - **Standard Expense:** `DR Expense:Category` (or multiple lines for Split Transactions) / `CR Asset:BankAccount` (or `CR Liability:CreditCard`).
   - **Gross-to-Net Salary Receipt (`Gross = 1000`, `Tax = 150`, `Pension = 50`, `Net = 800`):**
     - `DR Asset:BankAccount 800`
     - `DR Expense:IncomeTaxDeduction 150`
     - `DR Expense:PensionDeduction (or DR Asset:RetirementAccount if tracked as user asset!) 50`
     - `CR Income:GrossSalary 1000`
     *(Guarantees bank balance increases by exact net `800` while Gross Income reports show `1000` and Deductions show `200`!)*
   - **Shared Expense (`Paid 120 total dinner; 40 is mine, 80 owed by friends`):**
     - `DR Expense:Dining 40`
     - `DR Asset:SharedExpenseReceivable 80`
     - `CR Asset:BankAccount 120`
     - *When friend reimburses `80`:* `DR Asset:BankAccount 80` / `CR Asset:SharedExpenseReceivable 80` *(Personal dining expense remains accurately `40`, never `120` and never fake income of `80`!)*
   - **Account-to-Account Transfer (`Bank A -> Bank B`, optional fee `F`):**
     - `DR Asset:BankB (amount)` + `DR Expense:BankTransferFee (F)` / `CR Asset:BankA (amount + F)`.
   - **Refund Received against Prior Expense:**
     - `DR Asset:BankAccount` (or `DR Liability:CreditCard`) / `CR Expense:OriginalCategory` (contra-expense reducing net category spend in period, linked via `parent_transaction_id`).
   - **Loan / Gold Pawn Disbursement (Cash Received):**
     - `DR Asset:BankOrCashAccount` / `CR Liability:LoanOrPawnAccount`.
   - **Loan / Gold Pawn Repayment (`Payment = Principal P + Interest I + Late Fee L`):**
     - `DR Liability:LoanOrPawnAccount (P)`
     - `DR Expense:LoanInterest (I)`
     - `DR Expense:LateFee (L)`
     - `CR Asset:BankOrCashAccount (P + I + L)`
   - **Asset Purchase (`Cash/Loan Funded`):**
     - `DR Asset:FixedOrInvestmentAsset` / `CR Asset:BankAccount` (and/or `CR Liability:VehicleLeaseOrMortgage`).
   - **Asset Disposal (`Sale Proceeds S`, `Carrying Cost C`):**
     - Derecognizes cost basis `C`, debits cash proceeds `S`, and posts `Realized Gain (CR Income)` or `Realized Loss (DR Expense)` for `S - C`.

---

## 4. Liability, Debt & Gold Pawn Interest Calculation Engine (`Module 08`)

Finora **never assumes a single universal loan formula**. Every `liability` binds to an explicit `InterestCalculationStrategy` contract configured via structured parameters:

### 4.1 Supported Interest Conventions
1. **`SIMPLE_INTEREST`:**
   $$I = P \times r \times t$$
   where $t$ follows the configured day-count convention (`ACT/365`, `ACT/360`, `30/360`, or whole months `m/12`).
2. **`REDUCING_BALANCE_AMORTIZED` (Standard Bank Loan / Mortgage / Lease):**
   Periodic rate $i = r_{\text{annual}} / k$ ($k = 12$ monthly, $52$ weekly, etc.), scheduled installment:
   $$M = P \times \frac{i(1 + i)^n}{(1 + i)^n - 1}$$
   Each period accrues interest on current unpaid principal $P_t \times i$; extra principal payments either **reduce term** (keeping installment $M$ constant) or **recast installment** according to lender rule.
3. **`COMPOUND_INTEREST` (Daily / Monthly / Annual Compounding):**
   Unpaid accrued interest capitalizes into principal at each compounding boundary (`daily`, `monthly`, `quarterly`, `annually`).
4. **`FLAT_RATE_LOAN` (Common in Microfinance & Consumer Vehicle/Appliance Finance):**
   Interest per period is computed against the **original principal** $P_0$:
   $$I_{\text{total}} = P_0 \times r_{\text{annual}} \times \text{years}, \quad M = \frac{P_0 + I_{\text{total}}}{n}$$
   Finora also computes and displays the **Effective Annual Rate (EAR / IRR)** so users understand the true cost of flat-rate debt!
5. **`FIXED_FEE_OR_ZERO_INTEREST`:**
   Informal family/friend borrowing (`0%` interest) or fixed-fee BNPL/islamic murabaha markup schedules.
6. **`CUSTOM_TIERED_PAWN_INTEREST` (Gold Pawn Conventions):**
   Supports minimum-period floor (e.g., minimum 15-day or 1-month interest charge even if redeemed on day 5), tiered interest rates by duration (e.g., months 1–3 at rate $r_1$, months 4–6 at penalty rate $r_2$, overdue post-maturity at $r_3$), and ticket/service/stamp fees.

### 4.2 Gold Pawn Domain Lifecycle (`pawn_pledges`)
A Gold Pawn Loan is modeled as a specialized Liability (`liabilities` row of type `gold_pawn`) paired with a `pawn_pledges` extension and optional link to an existing Gold/Jewellery Asset (`assets.id`):
- **Pledged Collateral Record:** Item descriptions, item count, gross weight (grams), stone/deduction weight, **net gold weight (grams)**, purity/karat (`18K`, `21K`, `22K`, `24K`), assessed value at pawn date, pawn shop/bank lender name, branch, and ticket number.
- **Pawn Renewal vs. Redemption:**
  - **Interest-Only Renewal:** Pays accrued interest + renewal fee, closes/archives old ticket cycle or logs `pawn_renewals`, resets accrual anchor date and extends `maturity_date` while principal remains unchanged (or partially reduced if user paid partial principal!).
  - **Redemption Calculation:** `Redemption Amount = Outstanding Principal + Accrued Unpaid Interest (to redemption date) + Applicable Lender Fees - Credits`.
  - **Asset Status Coupling:** When linked to a Gold Asset in Module 09, the asset is flagged `pledge_status = 'pledged'` (preventing accidental disposal while keeping full asset market value in Total Assets and subtracting the pawn principal + unpaid accrued interest in Total Liabilities, ensuring **Net Worth = Gold Market Value - Pawn Debt**, zero double counting!). Upon full redemption, `pledge_status` returns to `'free'`.

---

## 5. Asset Valuation & Anti-Double-Counting Net Worth Rules (`Module 09`)

### 5.1 Strict Anti-Double-Counting Invariant
A classic flaw in personal finance software is counting a `$10,000` Investment Account in Module 02 *and* `$10,000` of Stock Holdings inside that account in Module 09 (`$20,000` false net worth). Finora enforces an explicit **Source-of-Value Classification**:

1. **Liquid & Deposit Accounts (`financial_accounts`):** Cash, Savings, Current, Fixed Deposits, Digital Wallets. Their ledger balance contributes directly to **Liquid Assets**. They are **never** duplicated as rows in `assets`.
2. **Investment Accounts (`financial_accounts` of type `investment`):**
   - Hold uninvested **Cash Balance** (`financial_accounts` cash ledger balance).
   - Linked securities/crypto holdings (`assets` with `linked_financial_account_id`) contribute their **Market Valuation × Ownership %** separately from the account's uninvested cash sleeve—never counting both a portfolio lump-sum account balance and its constituent holdings!
3. **Standalone Physical & Direct Assets (`assets` with `linked_financial_account_id = NULL`):** Property, Vehicles, Gold & Jewellery (including pledged items), Equipment, Business Ownership, Collectibles.
4. **Partial Ownership Rule:** Every asset has `ownership_percentage` (`DECIMAL(6,3)`, default `100.000`). If a user owns `50%` of a family property valued at `20,000,000`, only `10,000,000` enters personal Net Worth!

### 5.2 Net Worth vs. Liquid Net Worth Formulas
All amounts converted to User Base Currency at the evaluation timestamp's FX rate:

$$\text{Total Assets} = \sum \text{Liquid Account Balances} + \sum \text{Receivables (Money Lent + Reimbursements)} + \sum \left(\text{Asset Current Valuation} \times \frac{\text{Ownership \%}}{100}\right)$$

$$\text{Total Liabilities} = \sum |\text{Credit Card Balances}| + \sum \text{Loan/Lease/Mortgage/Pawn Outstanding Principal} + \sum \text{Accrued Unpaid Liability Interest/Fees}$$

$$\text{Net Worth} = \text{Total Assets} - \text{Total Liabilities}$$

$$\text{Liquid Net Worth} = \left(\sum \text{Cash/Bank/Wallet Balances} + \sum \text{Marketable Liquid Securities} - \text{Early Withdrawal Penalties}\right) - \sum \text{Short-Term / Revolving Liabilities}$$

### 5.3 Non-Destructive Valuation History
- `assets.acquisition_cost` stores original historical purchase cost (never overwritten).
- `asset_valuations` stores dated market/depreciated valuations (`valuation_date`, `valued_amount`, `valuation_method`: `manual`, `straight_line_depreciation`, `declining_balance`, `market_price_quote`).
- Historical Net Worth statements at past date $D$ resolve account ledger balances as of $D$ plus the latest `asset_valuations` entry where `valuation_date <= D`.

---

## 6. Budgeting, Envelopes & Goal Earmarking Without Account Corruption (`Modules 07 & 11`)

- **Physical Truth vs. Virtual Allocation:** Allocating `$500` to a "Groceries Envelope" or `$1,000` to an "Emergency Fund Goal" **never alters** the actual balance of the user's Chase Checking or HNB Savings account (so bank statement reconciliation remains 100% accurate!).
- **Available Unallocated Cash Pool:**
  $$\text{Unallocated Funds} = \sum \text{Budgetable Liquid Account Balances} - \sum \text{Active Envelope Balances} - \sum \text{Earmarked Goal Balances in Those Accounts}$$
  This prevents the user from thinking the same `$1,000` in their savings account can simultaneously pay next week's rent budget, fund a vacation goal, and serve as their emergency fund!

---

## 7. Recurring Schedules, Cash-Flow Forecasting & Sandbox Scenarios (`Modules 10 & 12`)

1. **Recurring Schedule Versioning (`Principle #5`):**
   `recurring_schedules` generate dated `schedule_occurrences` (`pending`, `completed`, `skipped`, `overdue`). When a user changes rent from `45,000` to `50,000` effective `2027-01-01`, Finora splits/versions the schedule rule from `2027-01-01` forward; every occurrence prior to `2027-01-01` retains `45,000` permanently.
2. **Sandbox Scenario Isolation (`Principle #6`):**
   What-if simulations (`financial_scenarios` + `scenario_adjustments`, e.g., *"What if I buy a motorcycle for 850,000 on lease and fuel rises 15%?"*) execute exclusively in an in-memory projection graph over a read-only snapshot of current balances and schedules. Scenario tables have **zero write paths** to `journal_entries`, `transactions`, or `financial_accounts`.

---

## 8. Income Activities, Cost Centers & Vehicle Unit Economics (`Module 13`)

For gig workers, freelancers, and vehicle-dependent earners, gross payout is an illusion until operating costs and wear reserves are deducted:

- **Summary-First Logging:** Users can record a single daily, weekly, or monthly summary (`gross_earnings`, `platform_commission`, `tips`, `working_hours`, `trips_count`, `distance_km` or start/end `odometer_km`).
- **Vehicle Operating & Wear Accounting:**
  - Direct cash operating expenses: Fuel, routine oil/filter service, tyre/chain/sprocket/brake/bearing/cable replacements, insurance, licensing, accident repairs (linked to real Expense Transactions so cash isn't counted twice!).
  - Non-cash economic costs: Periodic vehicle depreciation and **Maintenance Reserve Accrual** (e.g., estimated wear cost per km based on component replacement intervals).
- **Key Unit Metrics:**
  $$\text{Operating Cost per km} = \frac{\text{Direct Vehicle Operating Expenses} + \text{Allocated Wear/Depreciation}}{\Delta \text{Odometer km}}$$
  $$\text{True Net Activity Profit} = \text{Net Platform Payouts} - \text{Direct Activity Expenses} - \text{Vehicle Operating Allocation}$$
  $$\text{Net Profit per Working Hour} = \frac{\text{True Net Activity Profit}}{\text{Total Working Hours}}$$
