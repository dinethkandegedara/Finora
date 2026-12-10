# FINORA — MASTER MODULE & CROSS-CUTTING SYSTEM INVENTORY

**Document ID:** `FINORA-DOC-02`  
**Status:** Baseline Approved  
**Related Documents:** [FINORA_PRODUCT_VISION.md](FINORA_PRODUCT_VISION.md) | [FINORA_FINANCIAL_DOMAIN_MODEL.md](FINORA_FINANCIAL_DOMAIN_MODEL.md) | [FINORA_IMPLEMENTATION_ROADMAP.md](FINORA_IMPLEMENTATION_ROADMAP.md) | [FINORA_DEPENDENCY_MAP.md](FINORA_DEPENDENCY_MAP.md)

---

## Overview

Finora comprises **16 Major Product Modules (`MODULE 01` – `MODULE 16`)** and **12 Cross-Cutting Systems (`SYSTEM A` – `SYSTEM L`)**. Every feature listed below is mandatory within the total product scope and mapped deterministically into the 25-phase implementation roadmap.

---

## PART I — THE 16 PRODUCT MODULES

### MODULE 01 — PLATFORM FOUNDATION
- **Primary Implementation Phases:** Phase 05 (core), extended in Phases 23 & 24.
- **Canonical Tables:** `users`, `user_profiles`, `financial_profiles`, `currencies`, `countries`, `user_sessions`, `user_settings`, `onboarding_progress`, `audit_logs`.
- **Complete Feature Inventory:**
  - User registration, email verification, login, logout, and secure password recovery.
  - Sanctum SPA authentication, token/session management, active device listing & remote revocation, optional TOTP 2FA (Phase 24).
  - Personal profile & financial profile configuration: country selection, base currency (`ISO-4217`), preferred language/locale, timezone, financial year start month/day, progressive-disclosure experience tier (`essential`, `balanced`, `advanced`), and theme selection (Dashtreme `theme1`–`theme15` + `theme-light`).
  - Guided progressive onboarding wizard (base currency -> primary cash/bank accounts -> key recurring bills/income -> experience tier).
  - User data management (privacy blur preferences, full archive export trigger, account deactivation/deletion safeguards).

### MODULE 02 — FINANCIAL ACCOUNTS
- **Primary Implementation Phases:** Phase 07 (built atop Phase 06 Ledger Engine).
- **Canonical Tables:** `financial_accounts`, `account_reconciliations`, `account_reconciliation_items`, `account_balance_snapshots`.
- **Complete Feature Inventory:**
  - All 9 account classifications: physical cash, bank accounts, savings accounts, current/checking accounts, fixed deposits (tenure, interest rate, maturity date), digital wallets, credit cards (credit limit, statement cycle day, payment due day), investment cash/brokerage accounts, and foreign currency accounts.
  - Opening balance initialization posted atomically against `Opening Balance Equity`.
  - Real-time ledger-derived current balance and available balance calculation.
  - Same-currency and cross-currency account-to-account transfers (with optional transfer fee and frozen FX rate snapshot).
  - Statement-based account reconciliation workflow (cleared/uncleared marking, discrepancy calculation, explicit reconciliation adjustment entries).
  - Chronological account balance history, daily/monthly snapshots, and safe account archival/reactivation (blocking deletion when historical postings exist).

### MODULE 03 — TRANSACTION MANAGEMENT
- **Primary Implementation Phases:** Phase 09 (core & CSV import), integrated across Phases 10, 11, 13, 14, 18.
- **Canonical Tables:** `transactions`, `transaction_splits`, `transaction_templates`, `transaction_revisions`, `import_batches`, `import_rows`.
- **Complete Feature Inventory:**
  - Complete transaction type matrix: `income`, `expense`, `transfer`, `refund`, `adjustment`, `debt_receipt`, `debt_repayment`, `asset_purchase`, `asset_disposal`, `investment_buy`, `investment_sell`, `investment_income`.
  - Multi-line split transactions across categories, tags, and cost centers with exact minor-unit sum enforcement.
  - Reusable transaction templates for frequent manual entries.
  - Safe bulk operations (bulk recategorization, bulk tag assignment/removal, bulk cost-center linking, bulk CSV export, guarded bulk void).
  - Guided CSV/spreadsheet import pipeline (column mapper, date/number parser, dry-run validation preview, row-level duplicate detection, batch rollback support).
  - Deterministic duplicate detection fingerprinting on both manual entry and file import.
  - High-speed multi-filter search (date range, account, category tree, tag, type, amount range, merchant/payee, reconciliation status, full-text notes).
  - Immutable revision & void/reversal audit history showing before/after deltas and linked journal reversals.

### MODULE 04 — CATEGORIES AND ORGANIZATION
- **Primary Implementation Phases:** Phase 08 (core), extended in Phases 12 & 21.
- **Canonical Tables:** `categories`, `tags`, `taggables`, `categorization_rules`.
- **Complete Feature Inventory:**
  - Four domain category trees: `income`, `expense`, `asset`, `liability`.
  - Hierarchical parent categories and nested subcategories with circular-reference prevention.
  - Curated starter category catalog seeded per user profile + full custom category CRUD + safe category merge/archival.
  - Polymorphic `tags` and visual `labels`, custom icon keys (mapped to Dashtreme `zmdi`, `Simple Line Icons`, and `FontAwesome` glyphs), and color tokens.
  - Deterministic categorization rules (match payee/description/amount/account -> assign category, tags, cost center).
  - Category budget linkage hooks (Module 07) and roll-up category reporting aggregations (parent totals inclusive of subcategories).

### MODULE 05 — INCOME MANAGEMENT
- **Primary Implementation Phases:** Phase 10.
- **Canonical Tables:** `income_sources`, `income_records`, `income_deductions`, `expected_incomes`.
- **Complete Feature Inventory:**
  - All income archetypes: salary, freelance income, business/side-business income, gig-work income, commission, rental income, investment income (dividends/interest/coupons), gifts, and other income.
  - Fixed vs. variable income source classification and pay-frequency modeling.
  - Gross-to-net income decomposition (`gross_amount` minus itemized `income_deductions` such as income tax withheld, EPF/pension, health insurance, union/platform deductions = `net_deposited_amount`), posting balanced gross income + deduction lines to the ledger.
  - Expected vs. received income pipeline (track upcoming invoices/paychecks, partial receipts, overdue receivables, and match actual bank deposits).
  - Deterministic income stability scoring and conservative/baseline/optimistic income forecasting.

### MODULE 06 — EXPENSE MANAGEMENT
- **Primary Implementation Phases:** Phase 11.
- **Canonical Tables:** `expense_details`, `subscriptions`, `shared_expense_splits`, `expense_reimbursements`, `spending_limits`.
- **Complete Feature Inventory:**
  - Full personal & activity expense coverage: personal, household, transportation, education, healthcare, entertainment, business-related personal activity expenses, maintenance, insurance, taxes, and subscriptions.
  - Fixed vs. variable vs. discretionary classification and recurring expense linkage.
  - Dedicated Subscription Registry (billing cycle, next renewal date, annual cost equivalent, cancellation reminder, price-hike detection).
  - Shared expenses & reimbursement lifecycle (split expense between self and named contacts; isolate third-party share in `SharedExpenseReceivable`; match incoming reimbursements without polluting personal income or overstating personal expenses).
  - Soft and alert-driven category/merchant spending limits and spending velocity/burn-rate analysis.

### MODULE 07 — BUDGETING AND MONEY ALLOCATION
- **Primary Implementation Phases:** Phase 12.
- **Canonical Tables:** `budgets`, `budget_periods`, `budget_allocations`, `budget_envelopes`, `envelope_movements`.
- **Complete Feature Inventory:**
  - Period cadences: monthly budgets, weekly budgets, and custom financial-month cycles (e.g., payday-aligned 25th-to-24th).
  - Supported methodologies within one unified engine: traditional category budgets, Zero-Based Budgeting (ZBB), virtual Envelope Budgeting, Percentage Allocation (e.g., 50/30/20 Needs/Wants/Savings or custom ratios), and Flexible Bucket Budgets.
  - Configurable period-end rollover modes (`reset`, `carry_surplus`, `carry_deficit_and_surplus`, `sweep_surplus_to_goal`).
  - Explicit savings & emergency-fund budget allocations and real-time **Unallocated Funds** calculation.
  - Planned vs. actual variance tracking, daily safe-to-spend pacing, spending limits, and configurable 80%/100%/over-budget alert triggers.

### MODULE 08 — LIABILITY AND DEBT MANAGEMENT
- **Primary Implementation Phases:** Phase 13.
- **Canonical Tables:** `liabilities`, `liability_schedules`, `liability_payments`, `pawn_pledges`, `pawn_items`, `pawn_renewals`, `debt_receivables`.
- **Complete Feature Inventory:**
  - All debt & lending instruments: personal loans, vehicle leases, gold pawn loans, credit card debt, informal borrowed money, money lent to others (receivable tracking), mortgages, business-related personal liabilities, and custom liabilities.
  - Pluggable Interest Strategy Engine supporting: simple interest, compound interest, fixed interest/fee, reducing balance amortized, flat-rate loans (with effective APR disclosure), daily interest, monthly interest, annual interest, and custom tiered lender rules.
  - Dynamic payment schedule generation, principal vs. interest vs. fee decomposition, partial repayments, advance principal prepayments (term reduction vs. installment recast), missed payment & late-fee posting, early settlement rebate/penalty calculators, maturity tracking, and full liability history.
  - **First-Class Gold Pawn Subsystem:** Pledged jewellery item inventory, gross & net gold weight (grams), karat purity, pawn lender/branch, ticket number, pawn date, principal, tiered/minimum-period interest accrual, interest-only renewals, partial principal payments, renewal & maturity countdowns, exact redemption payoff calculator, receipt links, and redemption status coupled to Module 09 Gold Assets.

### MODULE 09 — ASSET AND NET WORTH MANAGEMENT
- **Primary Implementation Phases:** Phase 14.
- **Canonical Tables:** `assets`, `asset_valuations`, `investment_holdings`, `investment_lots`, `net_worth_snapshots`.
- **Complete Feature Inventory:**
  - Complete asset classes: cash & deposits (derived live from Module 02 without duplication), vehicles, real property, gold & jewellery, stocks, bonds, mutual funds, cryptocurrency, business ownership, equipment, and other valuables.
  - Historical acquisition date/cost preservation alongside non-destructive dated `asset_valuations` (manual market appraisal, unit-price × quantity, straight-line depreciation, declining-balance depreciation).
  - Appreciation/depreciation unrealized gain tracking vs. realized gain/loss on asset disposal.
  - Fractional `ownership_percentage` (`0.001%`–`100.000%`), asset-linked income (rent/dividends), asset-linked maintenance & insurance costs, and asset-linked liabilities (mortgage-to-property, lease-to-vehicle, pawn-to-gold equity/LTV view).
  - Strict anti-double-counting Net Worth and Liquid Net Worth calculation and historical time-series snapshots.

### MODULE 10 — RECURRING PAYMENTS AND FINANCIAL CALENDAR
- **Primary Implementation Phases:** Phase 15.
- **Canonical Tables:** `recurring_schedules`, `recurring_schedule_versions`, `schedule_occurrences`.
- **Complete Feature Inventory:**
  - Unified obligation & event types: recurring income, recurring expenses, loan installments, interest payments, rent, utility bills, subscriptions, insurance premiums, taxes, vehicle/business licensing, FD/pawn renewals, maturity dates, and one-time future financial events.
  - Flexible recurrence patterns (daily, weekly, biweekly, monthly by day/weekday/last-day, quarterly, semi-annual, annual, custom N-interval) with weekend/holiday shift rules.
  - **Immutable Historical Occurrences:** Schedule edits create prospective `recurring_schedule_versions` from an effective date forward so past completed/skipped occurrences never mutate.
  - Due-date reminders, overdue status transitions, expected vs. actual variance tracking, interactive monthly/weekly/agenda calendar views (FullCalendar Vue 3 in Dashtreme aesthetic), and daily calendar balance overlays.

### MODULE 11 — SAVINGS AND FINANCIAL GOALS
- **Primary Implementation Phases:** Phase 16.
- **Canonical Tables:** `financial_goals`, `goal_funding_accounts`, `goal_contributions`, `goal_milestones`.
- **Complete Feature Inventory:**
  - All goal archetypes: emergency fund (linked to average monthly essential expenses), short-term savings, long-term savings, major purchase goals, education goals, vehicle goals, property down-payment goals, retirement goals, and debt-free goals (linked to Module 08 liabilities).
  - Target amounts, target dates, priority ranking, multi-account earmarked funding (preventing over-allocation of a single savings account across multiple goals), manual & rule-based contributions/withdrawals.
  - Milestone celebrations/checkpoints, required monthly/weekly savings pace calculator, projected completion date forecasting, and dynamic target adjustments.

### MODULE 12 — CASH FLOW AND FINANCIAL PLANNING
- **Primary Implementation Phases:** Phase 17.
- **Canonical Tables:** `cash_flow_forecasts`, `financial_safety_rules`, `financial_scenarios`, `scenario_adjustments`.
- **Complete Feature Inventory:**
  - Deterministic daily, weekly, and monthly cash-flow runway engine fusing current liquid balances, expected income, budgets, recurring obligations, loan/pawn maturities, and goal contributions.
  - Configurable financial safety margins (minimum cash floor & months-of-essential-burn emergency runway) with shortfall date pinpointing.
  - Debt payoff strategy optimizer (Avalanche highest-interest-first vs. Snowball smallest-balance-first vs. Custom priority, comparing total interest saved and debt-free dates).
  - Purchase affordability evaluator (cash vs. installment impact on 12-month liquidity and safety buffers).
  - Isolated **What-If Scenario Sandbox** & side-by-side scenario comparator guaranteed never to alter live ledger or transaction data.

### MODULE 13 — INCOME ACTIVITIES AND COST CENTERS
- **Primary Implementation Phases:** Phase 18.
- **Canonical Tables:** `income_activities`, `activity_summaries`, `vehicles`, `odometer_logs`, `fuel_logs`, `vehicle_service_records`, `vehicle_component_rules`.
- **Complete Feature Inventory:**
  - Cost centers for gig work, ride-hailing, food delivery, freelancing, rental properties/equipment, personal projects, and custom side-activities.
  - **Summary-first UX:** Record shift, daily, weekly, or monthly summaries (gross revenue, platform fees, tips, hours worked, trips/jobs, distance) without forcing per-trip entry, while supporting detailed per-transaction attribution.
  - **Comprehensive Vehicle Subsystem:** Linked to Module 09 Vehicle Assets; tracks fuel fills/efficiency, engine oil, oil/air/fuel filters, chain & sprockets, tyres, brake pads, bearings, cables, routine servicing, major repairs, insurance, annual licensing/emission tests, accident repairs, depreciation, periodic odometer readings, and full service history.
  - Automated unit economics: operating cost summary, true net profitability, **cost per kilometre**, **cost per working hour**, **net earnings per hour**, component wear & next-service alerts, and recommended **maintenance reserve** per km driven.

### MODULE 14 — REPORTS AND ANALYTICS
- **Primary Implementation Phases:** Phase 20.
- **Canonical Tables:** `saved_report_configs`, `report_export_jobs` (querying read-optimized domain & ledger rollups).
- **Complete Feature Inventory:**
  - Authoritative statements & reports: Income Statement, Expense Report, Cash-Flow Statement, Net Worth Statement, Debt & Pawn Exposure Report, Budget Variance Report, Income Source Analysis, Asset & Valuation Report, Goal Progress Report, Recurring Obligations Commitment Schedule, and Cost-Center Profitability Report.
  - Comparative & ratio analytics: Month-over-Month (MoM), Year-over-Year (YoY), multi-year historical trends, **Savings Rate**, **Debt-to-Asset Ratio**, **Debt-to-Income Ratio**, and **Liquid Runway Ratio**.
  - Universal custom date ranges, financial-year presets, multi-dimensional filters (accounts, categories, tags, cost centers, currencies), and formatted CSV + PDF exports.

### MODULE 15 — DOCUMENTS AND FINANCIAL RECORDS
- **Primary Implementation Phases:** Phase 19.
- **Canonical Tables:** `financial_documents`, `document_attachments`, `document_access_logs`.
- **Complete Feature Inventory:**
  - Document types: transaction receipts, bank/card statements, loan agreements, vehicle lease agreements, gold pawn tickets & renewal receipts, insurance policies, tax documents, vehicle service invoices, product warranties, and general financial records.
  - File formats: PDF and standard images (`JPEG`, `PNG`, `WebP`) with magic-byte MIME verification, SHA-256 checksum deduplication, and per-user quota tracking.
  - Polymorphic attachment (`document_attachments`) to Transactions, Reconciliations, Liabilities, Pawn Pledges, Assets, Vehicles, Service Records, and Income Records.
  - Document categorization, tags, full-text title/reference/notes search, expiration/renewal reminder dates (feeding Module 10/16/Cross-Cutting E), private non-public storage disk, and policy-authorized signed streaming downloads.

### MODULE 16 — INTELLIGENCE AND AUTOMATION
- **Primary Implementation Phases:** Phase 21 (Deterministic Automation & Alerts) and Phase 22 (AI Financial Intelligence).
- **Canonical Tables:** `automation_rules`, `automation_execution_logs`, `financial_alerts`, `scheduled_report_subscriptions`, `financial_insights`, `ai_conversations`, `ai_messages`.
- **Complete Feature Inventory:**
  - Deterministic automation: automatic categorization, recurring transaction auto-posting (or one-click review queue), custom multi-condition IF/THEN rules, duplicate & unusual-transaction outlier detection, low-balance alerts, budget threshold warnings, and scheduled weekly/monthly digest reports.
  - Guardrailed AI intelligence: AI financial assistant, plain-language spending explanations, debt & pawn payoff analysis narratives, what-if scenario explanations, and personalized actionable insights—**strictly consuming verified backend PHP decimal calculations and never acting as an authoritative calculator**.

---

## PART II — THE 12 CROSS-CUTTING SYSTEMS

| Code | Cross-Cutting System | Primary Phases | Continuous Enforcement Across Phases |
| :---: | :--- | :--- | :--- |
| **A** | **Financial Accounting & Ledger Engine** | Phase 02, Phase 06 | Phases 07, 09–14, 18, 20, 24 (`finora:audit-ledger`) |
| **B** | **Data Import, Export & Migration** | Phase 09, Phase 20, Phase 23 | CSV import (P09), PDF/CSV reports (P20), full JSON/ZIP portability & multi-entity migration (P23) |
| **C** | **Localization & Regional Support** | Phase 05, Phase 06, Phase 23 | ISO currencies/FX (P05–P06), configurable FY/timezone, `vue-i18n` & Laravel lang catalogs (P23) |
| **D** | **Privacy, Security & Data Integrity** | Phase 02, Phase 05, Phase 19, Phase 24 | Policies/tenant scopes on every endpoint (P05–P23), private vault (P19), 2FA & OWASP audit (P24) |
| **E** | **Notifications & Reminders** | Phase 15, Phase 19, Phase 21 | Due dates (P15), document expirations (P19), unified in-app + queued email notification engine (P21) |
| **F** | **Administrative & Operational Environment** | Phase 04, Phase 25 | Artisan operational CLI, health probes, FX/queue monitors, privacy-preserving ops console (P25) |
| **G** | **Error Handling & Monitoring** | Phase 02, Phase 04, Phase 25 | Standardized error envelopes, correlation `request_id`, structured JSON logs & telemetry hooks |
| **H** | **Backup & Disaster Recovery** | Phase 25 | Encrypted automated MySQL + private storage backups, checksum verification & restore runbooks |
| **I** | **Accessibility (`WCAG 2.1 AA`)** | Phase 03, Phase 04, Phase 24 | Semantic Vue UI primitives, keyboard navigation, ARIA announcements, dark/light contrast verification |
| **J** | **Performance & Scalability** | Phase 02, Phase 06, Phase 20, Phase 24 | Composite `user_id` indexes, balance snapshots, Redis queues/caching, 100k-row `EXPLAIN` benchmarks |
| **K** | **API Documentation & Integration Infra** | Phase 02, Phase 04, Phase 24, Phase 25 | Living `docs/API_SPECIFICATION.md` updated every phase + OpenAPI 3.1 schema validation |
| **L** | **Automated Testing & Quality Assurance** | Phase 01, Phase 04, Phase 24 | Mandatory Pest unit/feature + financial math + Vitest component tests in every single mini-step + E2E |
