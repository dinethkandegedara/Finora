# FINORA — PERSONAS, USER JOURNEYS & PROGRESSIVE DISCLOSURE CAPABILITY MATRIX

**Last Updated:** 2026-12-10  
**Step ID:** `FIN-P01-S02`  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`FINORA_PRODUCT_VISION.md`](../FINORA_PRODUCT_VISION.md) | [`FINORA_MASTER_MODULES.md`](../FINORA_MASTER_MODULES.md)  
**Canonical Schema Enum (for Phase 02):** `experience_mode IN ('essential', 'balanced', 'advanced')`

---

## 1. Progressive Disclosure Philosophy & Non-Destructive Invariants

Finora is **one cohesive web-first application**—never separate "Lite" and "Pro" products. Complexity is revealed progressively through three experience tiers stored on `financial_profiles.experience_mode`:

| Tier | Enum Value | Target Comfort Level | Default UX Behavior |
| :--- | :--- | :--- | :--- |
| **Layer 1** | `essential` | Beginners & rapid daily tracking | Plain human labels ("Money In", "Money Out", "Transfer"), 4-field quick entry, simplified sidebar, collapsed advanced sections |
| **Layer 2** | `balanced` | Structured planners & households-in-the-making | Full budgeting, goals, recurring calendar, standard loans, split transactions, subscriptions, shared expenses, and standard reports |
| **Layer 3** | `advanced` | Multi-currency, multi-asset, gig/vehicle & debt engineers | Gross-to-net payslips, custom/gold pawn interest engines, FX overrides, statement reconciliation, asset depreciation, vehicle component wear & cost-per-km, what-if scenario sandboxes, ledger audit inspector |

### Binding Non-Destructive Rules
1. **Zero Data Loss on Tier Switching:** Changing `experience_mode` (e.g., `advanced` -> `essential`) **never deletes, hides, or archives existing user data** and **never disables underlying double-entry ledger accuracy**. It only adjusts default sidebar grouping and whether advanced form drawers start collapsed.
2. **Data-Presence Visibility Rule:** If a user has any active or historical records in an `advanced` or `balanced` module (for example, an active Gold Pawn loan, Vehicle Cost Center, or Investment Holding), that module **must always remain directly accessible in the sidebar** even if the user switches back to `essential` mode.
3. **Per-Form Non-Destructive Expansion:** Every form in `essential` or `balanced` mode provides a one-click **"Show Advanced Fields"** (or **"More Options"**) collapsible toggle allowing instant access to higher-tier controls (e.g., split lines, FX rate override, tags, cost center, receipt upload, tax/deduction breakdown) without changing the user's global `experience_mode`.
4. **Zero Mandatory Accounting Jargon in `essential` Mode:** Beginners in `essential` mode must **never** be required to select debit/credit ledger accounts manually or supply exchange rates when transacting in their base currency. Double-entry journal postings execute automatically behind the scenes.
5. **Summary-First Gig Worker Entry (`Module 13`):** Users operating gig, ride-hailing, or delivery cost centers must **never** be forced to log every individual ride, delivery, or kilometre. Finora must always support shift, daily, weekly, or monthly summary entries alongside optional per-transaction attribution.

---

## 2. Privacy-Blur Toggle ("Hide Monetary Balances" Mode)

Because Finora is used on laptops, tablets, and mobile browsers in public spaces, `Module 01` and the topbar shell must provide a first-class **Privacy-Blur Toggle** (`user_settings.privacy_blur_enabled`):
- **Trigger:** Persistent eye/shield icon in the topbar + keyboard shortcut (`Alt+Shift+H`), persisted per user profile across sessions and tabs.
- **Visual Masking Scope:** Applies deterministic visual obfuscation (e.g., CSS blur or `••••••` mask) to all monetary balances, transaction amounts, KPI totals, net worth figures, debt payoffs, chart axis/tooltip currency values, and document monetary previews—without causing layout shift (`tabular-nums` placeholder width preserved).
- **Non-Authoritative Presentation Only:** Privacy blur is strictly a frontend presentation layer; it never alters API payloads, exported reports (which require explicit user export confirmation), or backend calculations.
- **Quick Peek:** Hover/focus peek is disabled by default on touch/public screens unless explicitly opted in, preventing accidental shoulder-surfing exposure.

---

## 3. Primary User Personas & Financial Journeys

### Persona 1 — The Student / Early-Career Starter ("Nimal")
- **Default Tier:** `essential` (graduating to `balanced` as income stabilizes)
- **Financial Profile:** Cash wallet, 1 bank savings account, 1 digital wallet; allowance + part-time tutoring income; food, transport, mobile data, and tuition/laptop savings goal.
- **Core Questions Answered:** Q1 (How much do I have?), Q3 (Where does my money go?), Q7 (What can I afford?), Q9 (How do I reach my goal?).
- **Key Journeys:**
  - *Onboarding:* Select base currency -> add Cash + Bank Account opening balances -> set 1 monthly spending limit -> pick `essential` mode.
  - *Daily Entry:* 4-field quick expense ("Money Out": Amount, Account, Category, Date) with optional note; quick transfer from Bank to Cash.
  - *Monthly Review:* Check Dashboard KPI strip ("What You Have", "Spent This Month", "Remaining Budget") and top 5 expense categories.
  - *Annual Planning:* Track progress toward Laptop/Tuition savings goal and review simple year-end spending summary.

### Persona 2 — The Salaried Employee ("Priya")
- **Default Tier:** `balanced`
- **Financial Profile:** Monthly gross salary with statutory tax/pension/health deductions; 2 bank accounts, 1 fixed deposit, 1 credit card; recurring rent, utilities, subscriptions, shared group dining, vehicle lease, and emergency fund goal.
- **Core Questions Answered:** Q1, Q2, Q3, Q5, Q6, Q7, Q8, Q9.
- **Key Journeys:**
  - *Onboarding:* Configure base currency, financial year, and payday cycle (e.g., 25th-to-24th) -> add Bank, Credit Card, and FD accounts -> enter recurring rent/utilities/subscriptions -> pick `balanced` mode.
  - *Daily Entry:* Log expenses (with occasional shared-expense split for reimbursable team lunches), attach receipts, and reconcile credit card CSV statements monthly.
  - *Monthly Review:* Record monthly payslip (expanding gross-to-net deductions via "Show Advanced Fields" when needed), review Planned vs. Actual category/50-30-20 budget, check Financial Calendar for upcoming bills and lease installments.
  - *Annual Planning:* Review Net Worth trend, Savings Rate, Emergency Fund months-of-runway, FD maturities, and annual insurance/tax renewals.

### Persona 3 — The Ride-Hailing / Delivery Gig Worker ("Kasun")
- **Default Tier:** `balanced` (with `Module 13` Cost Centers & Vehicle Operations auto-pinned by Data-Presence rule)
- **Financial Profile:** Motorcycle/car used for ride-hailing & food delivery across 2 platforms; cash + digital wallet + bank account; daily/weekly platform payouts; fuel, engine oil, filters, tyres, brake pads, chain/sprockets, servicing, insurance, licensing, and a vehicle lease.
- **Core Questions Answered:** Q2 (True net earnings after costs?), Q3, Q5, Q6, Q7, Q8.
- **Key Journeys:**
  - *Onboarding:* Add Cash/Wallet/Bank accounts -> register Vehicle Asset linked to a Ride-Hailing Cost Center -> set initial odometer reading & vehicle lease.
  - *Daily / Weekly Entry:* Enter a **summary-based shift or weekly log** (gross earnings, platform fees, tips, hours worked, distance/odometer delta)—never forced to log individual rides—plus quick fuel fills and service/parts receipts.
  - *Monthly Review:* Inspect Cost Center Profitability report: gross revenue vs. operating costs, **cost per km**, **cost per working hour**, **net earnings per hour**, upcoming oil/brake/tyre wear alerts, and recommended maintenance reserve allocation.
  - *Annual Planning:* Track vehicle depreciation, annual licensing/insurance expirations in Documents Vault, and compare profitability across gig platforms.

### Persona 4 — The Multi-Currency Freelancer / Self-Employed Professional ("Amaya")
- **Default Tier:** `advanced`
- **Financial Profile:** Local base-currency bank accounts + foreign currency (`USD`/`EUR`) client accounts; irregular project milestones; expected vs. received client invoices; home-office/software cost centers; tax reserve envelopes; cash-flow runway planning for lean months.
- **Core Questions Answered:** Q1, Q2, Q3, Q6, Q7, Q8, Q9.
- **Key Journeys:**
  - *Onboarding:* Set base currency + add local and foreign currency accounts -> create Freelance Income Sources & Project Cost Centers -> configure tax-reserve envelope budget -> pick `advanced` mode.
  - *Daily Entry:* Record expected client invoices; match incoming foreign-currency wire transfers with frozen historical FX rate snapshots (and optional manual bank FX override + wire fee); tag deductible activity expenses with attached PDFs.
  - *Monthly Review:* Reconcile bank statements, review Expected vs. Received income variance, inspect 90-day Cash Flow Runway & Safety Margin floor, and sweep tax percentage into dedicated reserve envelope.
  - *Annual Planning:* Run Year-over-Year Income Statement & Cash-Flow Statement, export CSV/PDF tax-prep packet, and simulate rate increases or 2-month sabbatical in What-If Scenario Sandbox.

### Persona 5 — The Multi-Asset & Gold-Pawn Navigator ("Rohan")
- **Default Tier:** `advanced`
- **Financial Profile:** Multiple bank/FD accounts, real property (with mortgage & partial ownership percentage), gold jewellery (some pledged under gold pawn loans), equities/mutual funds/crypto, informal money borrowed & lent to family, and active debt payoff goals.
- **Core Questions Answered:** Q1, Q4 (What do I own?), Q5 (What do I owe?), Q6 (Pawn renewals/maturities?), Q7, Q8 (Net Worth vs. Liquid Net Worth), Q9.
- **Key Journeys:**
  - *Onboarding:* Add liquid accounts -> register Assets (property, gold items with gram weights & karat purity, investments) -> link Mortgages and Gold Pawn Pledges (ticket numbers, pawn dates, lender interest rules, maturity dates) -> pick `advanced` mode.
  - *Daily / Event Entry:* Post interest-only gold pawn renewals, partial principal reductions, asset valuation updates (non-destructive history), dividend receipts, and informal debt repayments; attach pawn tickets and deeds in Documents Vault.
  - *Monthly Review:* Monitor Pawn Maturity & Renewal Calendar alerts, inspect exact Redemption Payoff calculators, review Net Worth vs. Liquid Net Worth (verified zero double-counting), and Debt-to-Asset ratio.
  - *Annual Planning:* Run Avalanche vs. Snowball Debt Payoff optimizer, simulate early pawn/mortgage settlement in What-If Sandbox, and audit historical Net Worth progression.

### Future Persona (Architectural Readiness) — Household Collaborator
- **Scope Status:** Out of v1.0 UI scope; **architecturally preserved** from Phase 02 onward.
- **Design Guarantee:** Every financial record is scoped by `user_id` with clean ownership boundaries (`financial_profiles` / future `workspace_id` abstraction) so shared household accounts, role-based visibility, and joint budgets can be layered in later without rewriting ledger tables or journal invariants.

---

## 4. Persona-to-Core-Questions Mapping

| Core User Question | Student (`essential`) | Salaried (`balanced`) | Gig Worker (`balanced+`) | Freelancer (`advanced`) | Multi-Asset & Pawn (`advanced`) |
| :--- | :---: | :---: | :---: | :---: | :---: |
| **Q1. How much money do I have?** | Primary | Primary | Primary | Primary (Multi-FX) | Primary (Liquid vs Total) |
| **Q2. Where does my money come from?** | Secondary | Primary (Gross/Net) | Primary (Net Activity) | Primary (Expected/Actual) | Secondary (Asset Income) |
| **Q3. Where does my money go?** | Primary | Primary | Primary (Ops vs Personal) | Primary | Secondary |
| **Q4. What do I own?** | — | Secondary (FD/Car) | Secondary (Vehicle) | Secondary | Primary (Full Portfolio) |
| **Q5. What do I owe?** | — | Primary (CC/Lease) | Primary (Lease) | Secondary | Primary (Loans & Pawns) |
| **Q6. What commitments are approaching?** | Secondary | Primary | Primary (Service/Lease) | Primary (Tax/Bills) | Primary (Pawn Maturities) |
| **Q7. What can I afford?** | Primary | Primary (Budgets) | Primary (Reserve-adj.) | Primary (Runway) | Primary (Scenarios) |
| **Q8. How is my position changing?** | Secondary | Primary | Primary (Unit Econ) | Primary (YoY) | Primary (Net Worth) |
| **Q9. How can I improve my future?** | Primary (Goals) | Primary (Emergency) | Primary (Cost/km) | Primary (What-If) | Primary (Debt Payoff) |

---

## 5. Complete 16-Module Progressive Disclosure Capability Matrix

Every feature in [`FINORA_MASTER_MODULES.md`](../FINORA_MASTER_MODULES.md) is assigned below. In all modules, clicking **"Show Advanced Fields"** on a form reveals higher-tier fields inline without changing the user's global `experience_mode`.

| Module | Default Nav Visibility | `essential` (Layer 1 — Primary Entry & Surface) | `balanced` (Layer 2 — Structured Planning) | `advanced` (Layer 3 — Precision & Accounting) | Non-Destructive Expansion Mechanism |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **01. Platform Foundation** | Always visible (`Settings` / `Profile`) | Registration, login, password recovery, base currency, country, timezone, theme (`theme1`–`15` + `theme-light`), privacy-blur toggle, guided onboarding | Language/locale preferences, financial year start month/day, active session listing & device revocation | Experience mode fine-tuning, full data archive export trigger, TOTP 2FA setup, audit log viewer, account deactivation/deletion safeguards | Settings tabs (`General`, `Preferences`, `Security & Data`) |
| **02. Financial Accounts** | Always visible (`Accounts`) | Physical cash, bank/savings/current accounts, digital wallets; opening balance, current balance, simple transfer, account history | Credit cards (limit, statement & due dates), fixed deposits (tenure, rate, maturity), account archival/reactivation | Investment cash/brokerage accounts, foreign currency accounts, statement reconciliation workbench (cleared/discrepancy/adjustments), daily/monthly balance snapshots | "Account Details & Limits" expander; "Reconcile" action button |
| **03. Transaction Management** | Always visible (`Transactions`) | Quick 4-field entry (`income`, `expense`, `transfer`), basic search & filter by date/account/category, edit/void with confirmation | `refund`, split transactions across categories, transaction templates, CSV import wizard (column map, dry-run, duplicate detection), bulk recategorize/tag | `adjustment`, `debt_receipt`, `debt_repayment`, `asset_purchase`, `asset_disposal`, `investment_buy/sell/income`, multi-FX rate override, immutable revision & journal reversal audit trail | **"Show Advanced Fields"** toggle on transaction drawer + Type selector |
| **04. Categories & Organization** | Always visible (`Categories` under Organize) | Curated starter income/expense categories, simple custom category add, icons & color tokens | Parent/subcategory hierarchies, tags & labels, safe category merge/archival, category budget linkage | Asset & liability category trees, deterministic categorization rules (IF/THEN payee/amount matchers), hierarchical rollup analytics | "Subcategories & Rules" tab inside Categories view |
| **05. Income Management** | `balanced`+ (in `essential`: merged into "Money In" view) | Record salary, gifts, part-time/other income via simple Money In entry; view monthly income total | Income source registry (salary, freelance, business, gig, commission, rental, investment), fixed vs. variable classification, pay frequency, expected vs. received tracking | Gross-to-net payslip decomposition (`gross` minus itemized tax/pension/insurance/platform `deductions` = `net`), partial invoice receipts, stability scoring, conservative/baseline/optimistic forecasting | **"Add Gross & Deductions"** toggle on Income form |
| **06. Expense Management** | `balanced`+ (in `essential`: merged into "Money Out" view) | Personal, household, transport, education, healthcare, entertainment expenses; simple monthly category spending limits | Fixed vs. variable vs. discretionary tags, Subscription Registry (cycle, renewal, annual cost, price-hike alerts), shared expenses & reimbursement splits | Business-related personal activity expenses, maintenance/insurance/tax classification, receivable isolation (`SharedExpenseReceivable`), spending velocity & burn-rate analytics | **"Split / Reimbursable / Subscription"** expander on Expense form |
| **07. Budgeting & Money Allocation** | `essential`+ (`Budgets` visible in all tiers; simplified in `essential`) | Simple monthly category spending limits with visual progress bars and 80%/100% alerts | Weekly/monthly/payday-aligned cycles, Percentage Allocation (e.g., 50/30/20), Flexible Bucket budgets, Savings & Emergency Fund allocations, Unallocated Funds meter | Zero-Based Budgeting (ZBB), virtual Envelope Budgeting with envelope-to-envelope movements, configurable period-end rollover modes (`reset`, `carry_surplus`, `carry_deficit_and_surplus`, `sweep_surplus_to_goal`) | Budget methodology switcher & "Rollover Rules" drawer |
| **08. Liability & Debt Management** | `balanced`+ (auto-pinned in `essential` if any liability exists) | Simple "Money Borrowed" and "Money Lent to Others" trackers with remaining balance and quick repayment | Personal loans, credit card debt, vehicle leases, mortgages, principal vs. interest split, standard payment schedules, missed payment/late fees | **Gold Pawn Subsystem** (pledged items, gross/net grams, karat purity, ticket #, renewals, partial principal, redemption calculator), pluggable interest strategies (simple, compound, fixed, reducing balance, flat-rate, daily/monthly/annual, custom lender rules), advance prepayments, early settlement | **"Custom Interest & Schedule"** expander; dedicated "Gold Pawn" tab |
| **09. Asset & Net Worth Management** | `balanced`+ (auto-pinned in `essential` if any asset exists) | Simple "What You Own" summary (cash & bank accounts derived live from Module 02 with zero double counting) | Vehicles, property, gold/jewellery, equipment, other valuables; acquisition cost + current manual valuation; Net Worth vs. Liquid Net Worth headline | Stocks, bonds, mutual funds, crypto, business ownership; dated valuation history; straight-line/declining-balance depreciation; fractional ownership %; asset-linked income/maintenance/insurance/liabilities (LTV); realized vs. unrealized disposal gain/loss | **"Valuation History, Depreciation & Ownership %"** drawer |
| **10. Recurring Payments & Financial Calendar** | `essential`+ (`Calendar / Bills` visible in all tiers) | Upcoming bills & recurring income list, due-date reminders, overdue indicators, one-click "Mark Paid" | Full monthly/weekly/agenda Financial Calendar, subscriptions/rent/utilities/loan installments/insurance/taxes, expected vs. actual variance | Custom N-interval recurrence & weekend/holiday shift rules, prospective schedule versioning (immutable historical occurrences), FD/pawn renewals & maturity dates, daily calendar balance projection overlay | **"Recurrence Rules & Version Effective Date"** expander |
| **11. Savings & Financial Goals** | `essential`+ (`Goals` visible in all tiers) | Simple savings target (target amount, target date, progress bar, manual contribution) | Emergency fund (linked to essential expenses), short/long-term/purchase/education/vehicle/property/retirement/debt-free goals, milestones, required monthly pace | Multi-account earmarked funding with over-allocation prevention, rule-based auto-contributions, projected completion date forecasting, dynamic target adjustments | **"Funding Accounts & Milestones"** expander on Goal card |
| **12. Cash Flow & Financial Planning** | `balanced`+ (hidden in `essential` nav unless pinned) | Simple 30-day "Safe to Spend" balance preview on Dashboard | Weekly/monthly cash-flow projection (income + recurring bills + debt payments), configurable safety margin floor & emergency runway months, basic purchase affordability check | Daily cash-flow runway engine, Avalanche vs. Snowball vs. Custom Debt Payoff Optimizer, isolated **What-If Scenario Sandbox** & side-by-side scenario comparison (never mutating live records) | "Launch What-If Sandbox" & "Debt Payoff Simulator" actions |
| **13. Income Activities & Cost Centers** | `advanced` (auto-pinned in `essential`/`balanced` if any activity or vehicle exists) | Summary-only shift/weekly gig or side-hustle entry (gross earnings + total expenses = net profit) — **never forces per-ride logging** | Activity cost centers (gig work, ride-hailing, food delivery, freelancing, rentals, projects), operating cost breakdown, net profitability, periodic odometer & fuel logs | Full **Vehicle Subsystem** (engine oil, filters, chain/sprockets, tyres, brake pads, bearings, cables, routine servicing, major repairs, insurance, licensing, accidents, depreciation), **cost per km**, **cost per working hour**, component wear alerts, maintenance reserve per km | **"Log Summary"** default tab vs. **"Detailed Vehicle & Parts"** tab |
| **14. Reports & Analytics** | `essential`+ (`Reports` visible in all tiers; curated in `essential`) | Monthly Money In vs. Money Out summary and top spending categories | Income Statement, Expense Report, Cash-Flow Statement, Net Worth Statement, Budget Variance, Goal Progress, Debt Summary, MoM comparisons, CSV export | YoY & multi-year historical trends, Debt & Pawn Exposure Report, Cost-Center Profitability, Asset & Valuation Report, Recurring Commitments, financial ratios (Savings Rate, Debt-to-Asset, DTI, Liquid Runway), custom multi-dimensional filters, formatted PDF exports | Report Gallery tabs (`Essential`, `Statements`, `Deep Analytics`) |
| **15. Documents & Financial Records** | `balanced`+ (receipt upload available inline on `essential` transactions via expander) | Attach a receipt photo/PDF directly to a transaction and view/download securely | Document Vault categorized by receipts, statements, warranties, insurance; search by title/notes; polymorphic attachment to accounts, loans, assets | Loan/lease agreements, gold pawn tickets & renewal receipts, tax docs, vehicle service invoices, expiration/renewal reminders linked to Calendar, SHA-256 dedup, storage quota & access audit logs | **"Attach Document"** dropzone on any entity form |
| **16. Intelligence & Automation** | `balanced`+ (basic alerts active in `essential`) | Low-balance alerts, budget 80%/100% warnings, duplicate entry warnings, simple monthly financial summary | Automatic categorization suggestions, recurring transaction review/auto-post queue, scheduled weekly/monthly digest reports, plain-language AI spending explanations | Custom multi-condition IF/THEN automation rules, unusual-transaction outlier detection, AI Financial Assistant (debt/pawn payoff narratives, what-if scenario explanations, personalized insights—strictly non-authoritative over PHP decimal math) | "Automation Rules" builder & opt-in "Ask Finora AI" drawer |

---

## 6. Verification Cross-Check Against `FINORA_MASTER_MODULES.md`

- **All 16 Modules Mapped:** Modules `01` through `16` are explicitly represented in Section 5.
- **High-Complexity Features Verified Present:**
  - Gold Pawn Subsystem (`Module 08` -> `advanced`, auto-pinned on data presence).
  - Split Transactions & CSV Import (`Module 03` -> `balanced`).
  - Gross-to-Net Payslip Deductions (`Module 05` -> `advanced`, accessible via inline form toggle).
  - Shared Expenses & Reimbursements (`Module 06` -> `balanced`/`advanced`).
  - Zero-Based & Envelope Budgeting + Rollover Modes (`Module 07` -> `advanced`).
  - Anti-Double-Counting Net Worth & Fractional Ownership (`Module 09` -> `essential`–`advanced`).
  - Immutable Historical Recurring Occurrences (`Module 10` -> `advanced` versioning, enforced across all tiers).
  - Isolated What-If Scenario Sandbox (`Module 12` -> `advanced`).
  - Summary-First Gig Work & Vehicle Parts/Cost-per-Km (`Module 13` -> `essential` summary entry up to `advanced` component wear).
  - Privacy-Blur Toggle (`Module 01` -> Section 2, available in all tiers).
  - Non-Authoritative Guardrailed AI (`Module 16` -> `balanced`/`advanced`).
