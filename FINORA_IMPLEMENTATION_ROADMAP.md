# FINORA — 25-PHASE MASTER IMPLEMENTATION ROADMAP

**Document ID:** `FINORA-DOC-03`  
**Status:** Baseline Approved  
**Total Major Phases:** 25 (`PHASE 01` – `PHASE 25`)  
**Total Executable Mini-Steps:** 259 (`FIN-P01-S01` – `FIN-P25-S10`)  
**Related Documents:** [FINORA_PRODUCT_VISION.md](FINORA_PRODUCT_VISION.md) | [FINORA_MASTER_MODULES.md](FINORA_MASTER_MODULES.md) | [FINORA_DEPENDENCY_MAP.md](FINORA_DEPENDENCY_MAP.md)

---

## 1. Strategic Phase Ordering Rationale

Compared to a naive UI-first ordering, Finora's 25 phases are sequenced to respect **hard financial and software engineering dependencies**:

1. **Architecture, Financial Rules & Design System Before Code (`Phases 01–03`):** Prevents ad-hoc schema drift and establishes the Dashtreme-to-Vue 3 design system before scaffolding.
2. **Accounting Ledger Engine (`Phase 06`) BEFORE Financial Accounts (`Phase 07`) & Transactions (`Phase 09`):** Opening balances, transfers, and reconciliations in Module 02 cannot post accurately without the double-entry journal, `MoneyService`, and historical FX snapshot engine in place first.
3. **Categories & Organization (`Phase 08`) BEFORE Transaction Management (`Phase 09`):** Transactions, split lines, templates, and CSV imports immediately bind to real hierarchical categories and polymorphic tags without nullable tech-debt retrofits.
4. **Documents Vault (`Phase 19`) BEFORE Notifications & Final Reporting (`Phases 20–21`):** Allows receipt/agreement/pawn-ticket attachments across all prior modules and feeds document expiration dates directly into the Phase 21 Reminder Engine.
5. **Deterministic Automation (`Phase 21`) BEFORE AI Intelligence (`Phase 22`):** Ensures rule-based categorization, anomaly math, and verified financial context snapshots exist before layering LLM narrative explanations on top.

---

## 2. Master Phase Summary Table

| Phase | Phase Title | Steps | ID Range | Primary Modules & Systems Covered |
| :---: | :--- | :---: | :--- | :--- |
| **01** | Product Requirements, Domain Scope & Context Governance | 10 | `FIN-P01-S01` – `S10` | All Modules Scope, Context Docs, Principles, Financial Rules Baseline |
| **02** | System Architecture, Database Blueprint & Technical Decisions | 10 | `FIN-P02-S01` – `S10` | Modular Monolith ADRs, MySQL Schema Blueprint, API v1 Spec, Systems A, D, G, J, K |
| **03** | UX Architecture & Dashtreme-Faithful Design System | 10 | `FIN-P03-S01` – `S10` | Dashtreme Audit, Design Tokens, Progressive Disclosure UX, System I (Accessibility) |
| **04** | Project Setup, Monorepo Scaffolding & Dev Infrastructure | 11 | `FIN-P04-S01` – `S11` | Laravel + MySQL + Redis + Vue 3/TS Setup, Dashtreme Vue Primitives, Systems F, G, L |
| **05** | Authentication, Security Controls & User Foundation | 11 | `FIN-P05-S01` – `S11` | **Module 01**, Sanctum Auth, Financial Profile, Onboarding, Audit Log, Systems C, D |
| **06** | Accounting Ledger, Multi-Currency & Financial Engine | 10 | `FIN-P06-S01` – `S10` | **System A (Ledger Engine)**, Decimal Money Math, FX Snapshots, Reversals, System C |
| **07** | Financial Accounts & Reconciliation | 10 | `FIN-P07-S01` – `S10` | **Module 02** (All 9 Account Types, Opening Balances, Transfers, Reconciliation) |
| **08** | Categories, Tags & Financial Organization | 10 | `FIN-P08-S01` – `S10` | **Module 04** (4 Category Trees, Subcategories, Tags, Labels, Rule Matcher Base) |
| **09** | Core Transaction Management & CSV Ingestion | 12 | `FIN-P09-S01` – `S12` | **Module 03** (All Tx Types, Splits, Templates, Bulk Ops, CSV Import, Dedup), System B |
| **10** | Income Management & Forecasting | 10 | `FIN-P10-S01` – `S10` | **Module 05** (Income Sources, Gross/Deductions/Net, Expected vs Received, Forecast) |
| **11** | Expense Management, Shared Expenses & Spending Controls | 10 | `FIN-P11-S01` – `S10` | **Module 06** (Subscriptions, Shared Expenses, Reimbursements, Limits, Analysis) |
| **12** | Budgeting & Money Allocation Engine | 10 | `FIN-P12-S01` – `S10` | **Module 07** (Monthly/Weekly, ZBB, Envelopes, % Rules, Rollover, Unallocated Funds) |
| **13** | Liability, Debt & Gold Pawn Management | 12 | `FIN-P13-S01` – `S12` | **Module 08** (Loans, Leases, Credit, Money Lent, Multi-Interest Engine, Gold Pawn) |
| **14** | Asset Management, Investments & Net Worth Engine | 11 | `FIN-P14-S01` – `S11` | **Module 09** (Physical/Financial Assets, Valuations, Depreciation, Net Worth, No-Dup) |
| **15** | Recurring Payments, Schedules & Financial Calendar | 10 | `FIN-P15-S01` – `S10` | **Module 10** (Versioned Recurrence, Immutable History, Due/Overdue, FullCalendar) |
| **16** | Savings & Financial Goals | 10 | `FIN-P16-S01` – `S10` | **Module 11** (Emergency/Purchase/Debt-Free Goals, Multi-Account Earmarking, Pace) |
| **17** | Cash Flow Forecasting, Affordability & What-If Planning | 10 | `FIN-P17-S01` – `S10` | **Module 12** (Daily/Weekly/Monthly Runway, Safety Margin, Debt Payoff, Sandbox) |
| **18** | Income Activities, Cost Centers & Vehicle Operations | 11 | `FIN-P18-S01` – `S11` | **Module 13** (Gig/Freelance Summary Entry, Vehicle Fuel/Parts/Service, Cost/km & hr) |
| **19** | Documents, Receipts & Financial Records Vault | 10 | `FIN-P19-S01` – `S10` | **Module 15** (Private Storage, Polymorphic Attachments, Pawn/Loan Docs, Expirations) |
| **20** | Reports, Financial Statements & Analytics Suite | 11 | `FIN-P20-S01` – `S11` | **Module 14** (Statements, MoM/YoY, Ratios, Executive Dashboard, CSV/PDF Exports) |
| **21** | Notifications, Reminders & Rule-Based Automation | 10 | `FIN-P21-S01` – `S10` | **Module 16 (Part 1)** & **System E** (In-App/Email Reminders, Rules Engine, Anomaly) |
| **22** | AI Financial Assistant & Explainable Intelligence | 10 | `FIN-P22-S01` – `S10` | **Module 16 (Part 2)** (Guardrailed AI Gateway, Explanations, Insights, Chat Assistant) |
| **23** | Universal Data Import, Export, Portability & Localization | 10 | `FIN-P23-S01` – `S10` | **Systems B & C** (Full Account Archive Export, Multi-Entity Migration, `vue-i18n`/RTL) |
| **24** | Security Hardening, Accessibility, Performance & QA | 10 | `FIN-P24-S01` – `S10` | **Systems D, I, J, K, L** (TOTP 2FA, IDOR Audit, 100k Perf Tuning, WCAG, Playwright) |
| **25** | Administration, Observability, Backup/DR & Deployment | 10 | `FIN-P25-S01` – `S10` | **Systems F, G, H, K** (Ops CLI, Telemetry, Encrypted Backups/DR, Docker/CI-CD, v1.0) |

---

## 3. Complete 259-Step Roadmap Index

### PHASE 01 — Product Requirements, Domain Scope & Context Governance
- `FIN-P01-S01` — Initialize Living Context Governance (`docs/PROJECT_CONTEXT.md`, `DECISION_LOG.md`, `IMPLEMENTATION_STATUS.md`)
- `FIN-P01-S02` — Author Personas, User Journeys & Progressive Disclosure Capability Matrix
- `FIN-P01-S03` — Define Authoritative Monetary Precision, Multi-Currency & Rounding Specification (`docs/FINANCIAL_RULES.md` Part 1)
- `FIN-P01-S04` — Define Double-Entry Ledger Posting Rules across All Financial Event Types (`docs/FINANCIAL_RULES.md` Part 2)
- `FIN-P01-S05` — Define Loan, Lease & Gold Pawn Interest Calculation Specifications (`docs/FINANCIAL_RULES.md` Part 3)
- `FIN-P01-S06` — Define Asset Valuation, Anti-Double-Counting Net Worth & Cost-Center Formulas (`docs/FINANCIAL_RULES.md` Part 4)
- `FIN-P01-S07` — Define Historical Immutability, Schedule Versioning & Scenario Isolation Rules
- `FIN-P01-S08` — Define Internationalization, Regional Financial Year & Non-Hardcoding Rules
- `FIN-P01-S09` — Establish Master Quality Assurance & Financial Verification Strategy (`docs/TESTING_STRATEGY.md`)
- `FIN-P01-S10` — Phase 01 Cross-Document Consistency Audit & Requirements Sign-Off

### PHASE 02 — System Architecture, Database Blueprint & Technical Decisions
- `FIN-P02-S01` — Define Modular Monolith Domain Boundaries & Directory Architecture (`docs/ARCHITECTURE.md` Part 1)
- `FIN-P02-S02` — Lock Backend Stack, Decimal Math Strategy, Queue Topology & Caching ADRs (`DECISION_LOG.md`)
- `FIN-P02-S03` — Lock Vue 3 + TypeScript SPA Architecture, Pinia Store Topology & Router Guard ADRs
- `FIN-P02-S04` — Design Core Identity, Currency, Ledger & Account MySQL Schema Blueprint (`docs/DATABASE_SCHEMA.md` Part 1)
- `FIN-P02-S05` — Design Categories, Transactions, Income, Expenses & Budgets Schema Blueprint (`docs/DATABASE_SCHEMA.md` Part 2)
- `FIN-P02-S06` — Design Liabilities, Gold Pawn, Assets, Calendar & Goals Schema Blueprint (`docs/DATABASE_SCHEMA.md` Part 3)
- `FIN-P02-S07` — Design Planning, Cost Centers/Vehicles, Documents, Automation & AI Schema Blueprint (`docs/DATABASE_SCHEMA.md` Part 4)
- `FIN-P02-S08` — Define Versioned REST API `/api/v1` Conventions, Envelopes, Pagination & Idempotency (`docs/API_SPECIFICATION.md`)
- `FIN-P02-S09` — Define Security, Tenant Isolation, Concurrency Locking & Audit Architecture
- `FIN-P02-S10` — Phase 02 Schema Normalization, Foreign-Key Integrity & Index Coverage Review

### PHASE 03 — UX Architecture & Dashtreme-Faithful Design System
- `FIN-P03-S01` — Audit `design-reference/dashtreme-master/` Layouts, Stylesheets, Scripts & Licensed Assets
- `FIN-P03-S02` — Define Color, Surface, Typography (`Roboto` + Tabular Numerals) & 15+1 Theme Tokens (`docs/DESIGN_SYSTEM.md` Part 1)
- `FIN-P03-S03` — Design Responsive App Shell, Collapsible Sidebar, Scroll-Aware Topbar & Navigation Hierarchy
- `FIN-P03-S04` — Design Progressive Disclosure UX Patterns (`Essential`, `Balanced`, `Advanced` Drawers & Modes)
- `FIN-P03-S05` — Specify Reusable Financial Form Controls (`FinMoneyInput`, Currency Selector, Split Balancer, Date/Recurrence Pickers)
- `FIN-P03-S06` — Specify Data Display Primitives (`FinCard`, `.row-group` Metric Strip, Ledger DataTable, Badges, Progress Bars)
- `FIN-P03-S07` — Specify Charting (`Chart.js`) & Financial Calendar (`FullCalendar`) Visual Guidelines
- `FIN-P03-S08` — Specify Loading Skeletons, Empty States, Validation Errors, Toast Feedback & Destructive Confirmations
- `FIN-P03-S09` — Define `WCAG 2.1 AA` Accessibility, Keyboard Navigation & Screen-Reader Specifications
- `FIN-P03-S10` — Map All 16 Modules to Route Map, Screen Wireframe Specs & Component Inventory

### PHASE 04 — Project Setup, Monorepo Scaffolding & Development Infrastructure
- `FIN-P04-S01` — Initialize Monorepo Workspace Layout, Root Scripts, Env Templates & Updated `README.md`
- `FIN-P04-S02` — Scaffold Laravel 11+ Backend (`backend/`), Strict MySQL/Redis Config & Domain Autoloading
- `FIN-P04-S03` — Configure Backend Code Quality Suite (Laravel Pint, Larastan/PHPStan, Strict Types) & Pest Harness
- `FIN-P04-S04` — Implement Base API v1 Envelope Responders, Correlation `RequestId` Middleware & Exception Handler
- `FIN-P04-S05` — Configure Private Storage Disk, Queue Workers, Redis Locks & `/api/v1/health` Endpoint
- `FIN-P04-S06` — Scaffold Vue 3 + TypeScript + Vite SPA (`frontend/`), Pinia, Vue Router 4, ESLint & Vitest
- `FIN-P04-S07` — Port Dashtreme CSS Tokens, Fonts, Icon Sets (`zmdi`, `Simple Line`, `FontAwesome`, `Flags`) & 15+1 Theme Engine into Vue 3
- `FIN-P04-S08` — Build Core Vue 3 Dashtreme App Shell (`AppShell`, `AppSidebar`, `AppTopbar`, `ThemeSwitcherDrawer`, `AuthLayout`)
- `FIN-P04-S09` — Build Core Vue 3 Reusable UI Primitives (`FinCard`, `FinMetricStrip`, `FinButton`, `FinInput`, `FinSelect`, `FinCheckbox`, `FinModal`, `FinDrawer`, `FinConfirmDialog`)
- `FIN-P04-S10` — Build `FinDataTable`, `FinEmptyState`, `FinSkeleton`, Toast Notification System & Typed Axios `/api/v1` Client
- `FIN-P04-S11` — Verify End-to-End Frontend-to-Backend Dev Proxy, CORS/Sanctum Handshake & Unified Test Runner

### PHASE 05 — Authentication, Security Controls & User Foundation (Module 01)
- `FIN-P05-S01` — Create & Seed ISO-4217 `currencies`, ISO-3166 `countries` & Timezone Reference Endpoints
- `FIN-P05-S02` — Implement `users`, `user_profiles` & `financial_profiles` Migrations, Models & Tenant Scope Trait
- `FIN-P05-S03` — Implement Sanctum Registration, Login, Logout & Rate-Limited Authentication Endpoints
- `FIN-P05-S04` — Implement Password Recovery, Password Change & Email Verification Workflows
- `FIN-P05-S05` — Implement Active Session / Device Tracking & Remote Session Revocation API
- `FIN-P05-S06` — Implement Immutable `audit_logs` Service for Security & Financial Mutation Events
- `FIN-P05-S07` — Implement User Settings & Financial Profile API (Base Currency, FY Start, Locale, Theme, Experience Tier)
- `FIN-P05-S08` — Implement Guided Onboarding State Machine & Completion API
- `FIN-P05-S09` — Build Vue 3 Dashtreme Auth Screens (`LoginView`, `RegisterView`, `ForgotPasswordView`, `ResetPasswordView`) & Auth Store
- `FIN-P05-S10` — Build Vue 3 Progressive Onboarding Wizard & Experience Tier Selector
- `FIN-P05-S11` — Build Vue 3 User Profile, Financial Settings, Active Sessions & Account Data Management Views (Dashtreme `profile.html` Parity)

### PHASE 06 — Accounting Ledger, Multi-Currency & Financial Calculation Engine (System A)
- `FIN-P06-S01` — Implement Immutable `Money` Value Object & `MoneyMathService` (`bcmath` / `brick/money` + Largest-Remainder Splitter)
- `FIN-P06-S02` — Implement `exchange_rates` Schema, Historical FX Snapshot Resolver & Manual User Rate Override Service
- `FIN-P06-S03` — Implement Internal `ledger_accounts` Chart Schema & System Equity/Clearing Account Provisioner per User
- `FIN-P06-S04` — Implement `journal_entries` & `journal_lines` Migrations, Models & Database-Level Integrity Constraints
- `FIN-P06-S05` — Implement Atomic `LedgerPostingService` with Row Locking, Zero-Sum Validation & Cross-Currency Balancing
- `FIN-P06-S06` — Implement `IdempotencyService` & HTTP `Idempotency-Key` Middleware for Financial Write Endpoints
- `FIN-P06-S07` — Implement Immutable Journal Reversal, Replacement Adjustment & Audit Linkage Engine
- `FIN-P06-S08` — Implement Ledger Balance Query Service & Periodic `ledger_balance_snapshots` Rollup Engine
- `FIN-P06-S09` — Build Vue 3 `FinMoneyDisplay`, `FinMoneyInput`, Currency Formatter Composable & Advanced Ledger Entry Inspector Drawer
- `FIN-P06-S10` — Execute Comprehensive Financial Engine & Multi-Currency Property/Invariant Test Suite

### PHASE 07 — Financial Accounts & Reconciliation (Module 02)
- `FIN-P07-S01` — Implement `financial_accounts` Schema Supporting All 9 Account Types & Linked `ledger_accounts`
- `FIN-P07-S02` — Implement Account Creation Service with Atomic Opening Balance Equity Posting
- `FIN-P07-S03` — Implement Specialized Fixed Deposit, Credit Card (Limit/Cycle/Available Credit) & Foreign Currency Metadata Rules
- `FIN-P07-S04` — Implement Account Balance Aggregation API (Current, Cleared, Uncleared, Available & Base-Currency Equivalent)
- `FIN-P07-S05` — Implement Same-Currency & Cross-Currency Account Transfer Service (with Optional Transfer Fee & FX Snapshot)
- `FIN-P07-S06` — Implement Statement Reconciliation Engine (`account_reconciliations`, Cleared Marking & Reconciliation Adjustment Postings)
- `FIN-P07-S07` — Implement Account Balance History Time-Series API & Safe Account Archival/Reactivation Rules
- `FIN-P07-S08` — Build Vue 3 Financial Accounts Overview, Type-Grouped Cards & Create/Edit Account Modal
- `FIN-P07-S09` — Build Vue 3 Inter-Account Transfer Modal (with Live Multi-Currency FX Rate / Fee Preview)
- `FIN-P07-S10` — Build Vue 3 Account Detail Register, Balance Trend Chart & Statement Reconciliation Workbench

### PHASE 08 — Categories, Tags & Financial Organization (Module 04)
- `FIN-P08-S01` — Implement Hierarchical `categories` Schema (`income`, `expense`, `asset`, `liability`) & Linked Ledger Accounts
- `FIN-P08-S02` — Build Default Starter Category Catalog Seeder (Non-Country-Locked) Provisioned on User Registration
- `FIN-P08-S03` — Implement Category CRUD, Tree Validation (Depth/Cycle Guard), Reordering & Safe Merge/Archival Service
- `FIN-P08-S04` — Implement Polymorphic `tags` & `labels` Schema, Color/Icon Metadata & Tagging Service
- `FIN-P08-S05` — Implement Deterministic `categorization_rules` Schema, Priority Ordering & Condition Matcher Engine
- `FIN-P08-S06` — Implement Hierarchical Category Roll-Up Summary & Period Comparison Query Service
- `FIN-P08-S07` — Build Vue 3 Category Tree Manager (4 Domain Tabs, Nested Subcategories, Merge/Archive Dialogs)
- `FIN-P08-S08` — Build Vue 3 Dashtreme Icon & Color Token Picker + Tag/Label Management UI
- `FIN-P08-S09` — Build Vue 3 Categorization Rule Builder & Dry-Run Rule Tester Modal
- `FIN-P08-S10` — Build Reusable `FinCategorySelect` (Hierarchical Searchable Tree) & `FinTagInput` Components

### PHASE 09 — Core Transaction Management & CSV Ingestion (Module 03)
- `FIN-P09-S01` — Implement `transactions`, `transaction_splits` & `transaction_revisions` Migrations and Models
- `FIN-P09-S02` — Implement `TransactionPostingService` for Standard Income, Expense, Transfer, Refund & Balance Adjustment Types
- `FIN-P09-S03` — Implement Multi-Line Split Transaction Engine with Minor-Unit Sum Enforcement & Per-Split Tags/Cost-Center Hooks
- `FIN-P09-S04` — Implement Domain Extension Hooks for Debt Receipt/Repayment, Asset Purchase/Disposal & Investment Transactions
- `FIN-P09-S05` — Implement Transaction Edit, Void/Reversal & Immutable Revision Audit Trail API
- `FIN-P09-S06` — Implement `transaction_templates` CRUD & One-Click Template Instantiation API
- `FIN-P09-S07` — Implement Deterministic Duplicate Detection Fingerprinting & Bulk Operations Service (Recategorize, Tag, Void, Export)
- `FIN-P09-S08` — Implement High-Performance Filtered Transaction Search, Cursor/Page Pagination & Summary Totals API
- `FIN-P09-S09` — Implement Streaming CSV/Spreadsheet Import Pipeline (`import_batches`, Column Mapping, Dry-Run Preview, Idempotent Commit & Batch Rollback)
- `FIN-P09-S10` — Build Vue 3 Transaction Register Table, Multi-Filter Bar, Bulk Action Toolbar & Revision History Drawer
- `FIN-P09-S11` — Build Vue 3 Progressive Transaction Entry Drawer (Essential 4-Field Mode + Advanced Split/FX/Template Mode)
- `FIN-P09-S12` — Build Vue 3 Guided Multi-Step CSV Import Wizard & Duplicate Resolution Review UI

### PHASE 10 — Income Management & Forecasting (Module 05)
- `FIN-P10-S01` — Implement `income_sources` Schema (All 9 Income Types, Fixed vs Variable, Pay Cadence, Payer Metadata)
- `FIN-P10-S02` — Implement `income_records` & Itemized `income_deductions` Schema Linked to Transactions & Ledger
- `FIN-P10-S03` — Implement Gross-to-Net Income Posting Service (Balanced Gross Income, Withholding Deductions & Net Deposit)
- `FIN-P10-S04` — Implement `expected_incomes` Pipeline (Expected Invoices/Paychecks, Partial Receipts & Deposit Matching)
- `FIN-P10-S05` — Implement Income Stability Analyzer (Fixed vs Variable Ratio, Coefficient of Variation) & Deterministic Income Forecaster
- `FIN-P10-S06` — Implement Income Analytics Endpoints (Gross vs Net Breakdown, Deduction Summary, Source Concentration)
- `FIN-P10-S07` — Build Vue 3 Income Hub & Income Sources Directory UI
- `FIN-P10-S08` — Build Vue 3 Progressive Income / Payslip Entry Form (Simple Net Entry vs Gross-to-Net Deduction Breakdown)
- `FIN-P10-S09` — Build Vue 3 Expected vs Received Income Pipeline & Match-to-Deposit Modal
- `FIN-P10-S10` — Build Vue 3 Income Trends, Gross-to-Net Waterfall & Income Forecast Views

### PHASE 11 — Expense Management, Shared Expenses & Spending Controls (Module 06)
- `FIN-P11-S01` — Implement `expense_details` (Fixed/Variable/Discretionary, Merchant Normalization, Tax-Deductible Flag) & `spending_limits` Schema
- `FIN-P11-S02` — Implement Dedicated `subscriptions` Registry, Billing Cycle Normalizer (Monthly/Annual Run-Rate) & Price-Change Detector
- `FIN-P11-S03` — Implement Shared Expenses & `shared_expense_splits` Service Posting Personal Expense vs `SharedExpenseReceivable`
- `FIN-P11-S04` — Implement `expense_reimbursements` Settlement & Partial-Reimbursement Matching Service
- `FIN-P11-S05` — Implement Category/Merchant Spending Limits Evaluator & Spending Velocity / Burn-Rate Analytics API
- `FIN-P11-S06` — Implement Merchant Payee Directory, Merge/Cleanup & Top-Merchants Breakdown API
- `FIN-P11-S07` — Build Vue 3 Expense Management Workspace & Fixed-vs-Variable Spending Breakdown UI
- `FIN-P11-S08` — Build Vue 3 Subscription Manager, Renewal Calendar Strip & Annual Run-Rate Calculator UI
- `FIN-P11-S09` — Build Vue 3 Shared Expense Splitter & Contact Reimbursement Tracker UI
- `FIN-P11-S10` — Build Vue 3 Spending Limits Configuration & Merchant/Category Burn-Rate Analysis Views

### PHASE 12 — Budgeting & Money Allocation Engine (Module 07)
- `FIN-P12-S01` — Implement `budgets`, `budget_periods`, `budget_allocations`, `budget_envelopes` & `envelope_movements` Schema
- `FIN-P12-S02` — Implement Monthly, Weekly & Custom Financial-Month Budget Period Lifecycle Generator
- `FIN-P12-S03` — Implement Category Budget & Flexible Bucket Planned-vs-Actual Variance Calculator (Handling Refunds & Shared Expenses Correctly)
- `FIN-P12-S04` — Implement Zero-Based Budgeting (ZBB) & Percentage Allocation (`50/30/20` / Custom Split) Assignment Engine
- `FIN-P12-S05` — Implement Virtual Envelope Budgeting Engine & Inter-Envelope Reallocation Service (Decoupled from Bank Ledger)
- `FIN-P12-S06` — Implement Period-End Budget Rollover Engine (`reset`, `carry_positive`, `carry_both`, `sweep_to_savings`) & Unallocated Funds Service
- `FIN-P12-S07` — Implement Budget Threshold Alert Evaluator (`80%`, `100%`, Projected Overspend) & Savings/Emergency Allocation Hooks
- `FIN-P12-S08` — Build Vue 3 Budget Overview, Methodology Selector & Planned-vs-Actual Progress Cards
- `FIN-P12-S09` — Build Vue 3 Zero-Based / Percentage Allocation Interactive Worksheet & Unallocated Funds Banner
- `FIN-P12-S10` — Build Vue 3 Virtual Envelope Board, Reallocate-Funds Modal & Period-End Rollover Wizard

### PHASE 13 — Liability, Debt & Gold Pawn Management (Module 08)
- `FIN-P13-S01` — Implement `liabilities`, `liability_schedules`, `liability_payments` & `debt_receivables` (Money Lent) Schema
- `FIN-P13-S02` — Implement Pluggable `InterestCalculationStrategy` Engine (Simple, Compound, Fixed, Reducing Balance, Flat-Rate + Effective APR, Daily/Monthly/Annual, Custom Rules)
- `FIN-P13-S03` — Implement Schedule & Amortization Generator with Exact Final-Installment Rounding Reconciliation
- `FIN-P13-S04` — Implement Loan Disbursement, Principal/Interest/Late-Fee Repayment Posting & Advance Prepayment Recalculation Service
- `FIN-P13-S05` — Implement Missed Payment, Penalty Accrual & Early Settlement / Payoff Quote Calculator Service
- `FIN-P13-S06` — Implement `pawn_pledges`, `pawn_items` & `pawn_renewals` Schema for Gold Pawn Loans
- `FIN-P13-S07` — Implement Gold Pawn Valuation, Tiered/Minimum-Tenure Interest Accrual, Renewal, Partial Principal Reduction & Redemption Engine
- `FIN-P13-S08` — Implement Money Lent to Others (`debt_receivables`) Disbursement, Repayment & Write-Off Service
- `FIN-P13-S09` — Build Vue 3 Debt & Liability Portfolio Dashboard, Create-Loan Wizard & Interest Convention Configurator
- `FIN-P13-S10` — Build Vue 3 Loan Detail View, Interactive Amortization Schedule, Repayment Drawer & Early Settlement Calculator
- `FIN-P13-S11` — Build Vue 3 Dedicated Gold Pawn Vault (Pledged Gold Items, Weight/Karat, Maturity Countdown, Renewal & Redemption Calculator)
- `FIN-P13-S12` — Build Vue 3 Borrowed vs Money-Lent Tracker & Comprehensive Debt Math Verification Suite

### PHASE 14 — Asset Management, Investments & Net Worth Engine (Module 09)
- `FIN-P14-S01` — Implement `assets`, `asset_valuations`, `investment_holdings`, `investment_lots` & `net_worth_snapshots` Schema
- `FIN-P14-S02` — Implement Asset Acquisition, Capitalization & Anti-Double-Counting Validation Rules (Account-Backed vs Standalone Assets)
- `FIN-P14-S03` — Implement Non-Destructive Valuation History & Depreciation Engine (Straight-Line, Declining Balance, Manual Market Appraisal)
- `FIN-P14-S04` — Implement Securities & Crypto `investment_holdings` / `investment_lots` (Buy, Sell, FIFO/Avg-Cost Basis, Dividend/Coupon Income Linkage)
- `FIN-P14-S05` — Implement Asset-to-Liability Coupling (Mortgage Equity/LTV, Vehicle Lease Equity, Gold Asset <-> Gold Pawn Pledge Status Sync)
- `FIN-P14-S06` — Implement Asset Maintenance/Insurance Cost Attribution & Asset Disposal (Realized Gain/Loss Ledger Posting)
- `FIN-P14-S07` — Implement Deduplicated Net Worth & Liquid Net Worth Engine (with Ownership % & Historical Point-in-Time Reconstruction)
- `FIN-P14-S08` — Build Vue 3 Asset Portfolio Directory, Create/Acquire Asset Wizard & Ownership/Liability Linker
- `FIN-P14-S09` — Build Vue 3 Asset Detail, Valuation/Depreciation Timeline & Disposal Modal
- `FIN-P14-S10` — Build Vue 3 Investment Holdings & Lot Performance View (Stocks, Bonds, Mutual Funds, Crypto)
- `FIN-P14-S11` — Build Vue 3 Executive Net Worth & Liquid Net Worth Statement View with Historical Trend Chart

### PHASE 15 — Recurring Payments, Schedules & Financial Calendar (Module 10)
- `FIN-P15-S01` — Implement `recurring_schedules`, `recurring_schedule_versions` & `schedule_occurrences` Schema
- `FIN-P15-S02` — Implement Custom Recurrence Rule Engine (Daily, Weekly, Biweekly, Monthly, Quarterly, Annual, Custom Intervals & One-Time Events)
- `FIN-P15-S03` — Implement Prospective Schedule Versioning Service (Guaranteeing Zero Mutation of Historical Occurrences on Future Edits)
- `FIN-P15-S04` — Implement Domain Synchronization Connectors (Subscriptions, Loan Installments, Pawn/FD Maturities, Insurance/Tax/License Renewals)
- `FIN-P15-S05` — Implement Occurrence Lifecycle Service (Mark Paid -> Post Transaction, Match Existing Transaction, Skip, Snooze, Overdue Transition)
- `FIN-P15-S06` — Implement Calendar Date-Range Occurrence Projection & Short-Term Projected Daily Balance Overlay API
- `FIN-P15-S07` — Build Vue 3 FullCalendar Financial Calendar View (Dashtreme `calendar.html` Parity: Month, Week, List/Agenda Modes)
- `FIN-P15-S08` — Build Vue 3 Create/Edit Recurring Schedule Modal (with "Apply to This Occurrence vs Future Occurrences" Guard)
- `FIN-P15-S09` — Build Vue 3 Upcoming Bills & Overdue Obligations Action Queue (One-Click Pay / Match / Skip)
- `FIN-P15-S10` — Build Vue 3 Expected-vs-Actual Obligation Variance & Calendar Balance Strip Component

### PHASE 16 — Savings & Financial Goals (Module 11)
- `FIN-P16-S01` — Implement `financial_goals`, `goal_funding_accounts`, `goal_contributions` & `goal_milestones` Schema
- `FIN-P16-S02` — Implement Multi-Account Goal Earmarking & Over-Allocation Prevention Service (Coordinated with Module 07 Unallocated Funds)
- `FIN-P16-S03` — Implement Goal Contribution, Release/Withdrawal & Automatic Savings-Transfer Linkage Service
- `FIN-P16-S04` — Implement Emergency Fund Calculator (Months of Essential Expenses Target) & Debt-Free Goal Connector (Module 08 Liabilities)
- `FIN-P16-S05` — Implement Deterministic Goal Pace, Required Periodic Contribution & Projected Completion Date Engine
- `FIN-P16-S06` — Implement Goal Milestone Evaluator (`25%`, `50%`, `75%`, `100%` + Custom Milestones) & Goal Target Adjustment History
- `FIN-P16-S07` — Build Vue 3 Financial Goals Gallery, Priority Ordering & Create/Edit Goal Wizard (All 9 Goal Archetypes)
- `FIN-P16-S08` — Build Vue 3 Goal Detail View, Funding-Account Breakdown, Contribution Modal & Milestone Timeline
- `FIN-P16-S09` — Build Vue 3 Dedicated Emergency Fund Readiness & Runway Widget
- `FIN-P16-S10` — Build Vue 3 Goal Projection Simulator (Adjust Monthly Savings vs Target Date Interactive Slider)

### PHASE 17 — Cash Flow Forecasting, Affordability & What-If Planning (Module 12)
- `FIN-P17-S01` — Implement Deterministic Daily, Weekly & Monthly Cash-Flow Projection Engine (Fusing Accounts, Income, Budgets, Calendar, Debts & Goals)
- `FIN-P17-S02` — Implement `financial_safety_rules` Schema, Minimum Liquidity Margin Evaluator & Cash-Crunch Date Detector
- `FIN-P17-S03` — Implement Multi-Loan Debt Payoff Planner Engine (Avalanche, Snowball, Custom Extra-Payment Simulator & Interest-Saved Math)
- `FIN-P17-S04` — Implement Purchase Affordability Analyzer (Cash Outlay vs Financed Installment Impact on Runway & Safety Margin)
- `FIN-P17-S05` — Implement `financial_scenarios` & `scenario_adjustments` Schema with Strict Read-Only Ledger Isolation Guarantees
- `FIN-P17-S06` — Implement Side-by-Side Scenario Comparison Engine (Baseline vs Scenario A vs Scenario B Net Cash & Net Worth Delta)
- `FIN-P17-S07` — Build Vue 3 Cash Flow Runway Dashboard (Daily/Weekly/Monthly Balance Curve & Safety Margin Threshold Line)
- `FIN-P17-S08` — Build Vue 3 Interactive Debt Payoff Strategy Planner (Snowball vs Avalanche Comparison Table & Timeline)
- `FIN-P17-S09` — Build Vue 3 "Can I Afford This?" Purchase Affordability Evaluator UI
- `FIN-P17-S10` — Build Vue 3 What-If Scenario Studio & Multi-Scenario Comparison Matrix UI

### PHASE 18 — Income Activities, Cost Centers & Vehicle Operations (Module 13)
- `FIN-P18-S01` — Implement `income_activities` (Cost Centers) & `activity_summaries` Schema (Supporting Summary-Based Shift/Weekly/Monthly Entry)
- `FIN-P18-S02` — Implement Activity Summary Posting & Direct Transaction Cost-Center Attribution Service
- `FIN-P18-S03` — Implement `vehicles` (Linked to Module 09 Assets), `odometer_logs` & `fuel_logs` Schema and Validation Rules
- `FIN-P18-S04` — Implement `vehicle_service_records` & `vehicle_component_rules` Schema (Oil, Filters, Chain/Sprockets, Tyres, Brake Pads, Bearings, Cables, Servicing, Major Repairs, Insurance, Licensing, Accidents)
- `FIN-P18-S05` — Implement Vehicle Service Posting Service (Coupling Maintenance Expense Transactions with Odometer & Next-Due Estimators)
- `FIN-P18-S06` — Implement Vehicle Depreciation Allocation & Per-Kilometre Maintenance Reserve Calculator
- `FIN-P18-S07` — Implement Activity Unit-Economics Engine (Gross Revenue, Operating Costs, Cost/km, Cost/Working Hour, True Net Profit)
- `FIN-P18-S08` — Build Vue 3 Income Activities & Cost-Center Hub + Quick Period/Shift Summary Logger (Zero Forced Per-Ride Entry)
- `FIN-P18-S09` — Build Vue 3 Vehicle Garage, Periodic Odometer & Fuel Efficiency Logger UI
- `FIN-P18-S10` — Build Vue 3 Vehicle Maintenance Ledger, Component Wear Health Bars (Tyres/Chain/Brakes/Oil) & Service Due Alerts UI
- `FIN-P18-S11` — Build Vue 3 Activity Profitability, Cost-per-Kilometre & Maintenance Reserve Analytics View

### PHASE 19 — Documents, Receipts & Financial Records Vault (Module 15)
- `FIN-P19-S01` — Implement `financial_documents`, Polymorphic `document_attachments` & `document_access_logs` Schema
- `FIN-P19-S02` — Implement Secure Private Document Upload Service (Magic-Byte MIME Check, Size Quotas, SHA-256 Checksum, Malware Scan Hook)
- `FIN-P19-S03` — Implement Policy-Authorized Signed/Streamed Document Download & Thumbnail/Preview Responder (Zero Public Storage Exposure)
- `FIN-P19-S04` — Implement Polymorphic Attachment Service Across Transactions, Reconciliations, Loans, Pawn Pledges, Assets & Vehicle Services
- `FIN-P19-S05` — Implement Document Categorization, Metadata Search & Expiration/Renewal Reminder Query Service
- `FIN-P19-S06` — Build Vue 3 Central Financial Document Vault, Category Filters, Expiration Badges & Search UI
- `FIN-P19-S07` — Build Reusable Vue 3 Drag-and-Drop `FinDocumentUploader` & `FinAttachmentList` Widget
- `FIN-P19-S08` — Embed Document Attachments into Transaction Drawer, Account Reconciliation, Loan/Gold Pawn Views & Vehicle Service Forms
- `FIN-P19-S09` — Build Vue 3 Secure In-App PDF & Receipt Image Lightbox Previewer
- `FIN-P19-S10` — Execute Document Security, Cross-Tenant Access Denial & Storage Quota Test Suite

### PHASE 20 — Reports, Financial Statements & Analytics Suite (Module 14)
- `FIN-P20-S01` — Implement Unified Multi-Dimensional Report Filter DTO & Date-Range / Financial-Year Resolver
- `FIN-P20-S02` — Implement Personal Income Statement & Expense Breakdown Report Query Services
- `FIN-P20-S03` — Implement Direct Cash-Flow Statement & Net Worth Statement Report Query Services
- `FIN-P20-S04` — Implement Debt/Pawn Exposure Report, Asset Valuation Report, Budget Performance & Goal Progress Report Services
- `FIN-P20-S05` — Implement Recurring Obligations Report, Income-Source/Activity Profitability & MoM/YoY Comparative Trend Engine
- `FIN-P20-S06` — Implement Authoritative Financial Health Ratios Engine (Savings Rate, Debt-to-Asset, Debt-to-Income, Liquid Runway)
- `FIN-P20-S07` — Implement Synchronous & Queued CSV + Formatted PDF Statement Export Engine (`saved_report_configs`, `report_export_jobs`)
- `FIN-P20-S08` — Build Vue 3 Executive Finora Dashboard Home (`DashboardView` — Full Dashtreme `index.html` Fidelity Powered by Live Financial KPIs)
- `FIN-P20-S09` — Build Vue 3 Reports Center, Universal Filter Bar & Statement Viewers (Income, Expense, Cash Flow, Net Worth)
- `FIN-P20-S10` — Build Vue 3 Comparative Analytics (MoM/YoY Charts), Financial Ratios Scorecard & Activity Profitability Reports
- `FIN-P20-S11` — Build Vue 3 Saved Report Presets & CSV/PDF Export Progress/Download Manager

### PHASE 21 — Notifications, Reminders & Rule-Based Automation (Module 16 Part 1 & System E)
- `FIN-P21-S01` — Implement `notification_preferences`, `financial_alerts`, `automation_rules`, `automation_execution_logs` & `scheduled_report_subscriptions` Schema
- `FIN-P21-S02` — Implement Deduplicated Reminder Dispatcher Job (Upcoming/Overdue Bills, Loan Installments, Gold Pawn Maturities, FD Maturities, Document Expirations)
- `FIN-P21-S03` — Implement Real-Time Threshold Alert Evaluators (Low Account Balance, Credit Limit Utilization, Budget 80%/100% Warnings)
- `FIN-P21-S04` — Implement Multi-Condition Deterministic `AutomationRuleEngine` (Auto-Categorize, Auto-Tag, Cost-Center Link, Flag for Review)
- `FIN-P21-S05` — Implement Recurring Schedule Auto-Posting vs Review-Queue Processor Command (`finora:process-recurring`)
- `FIN-P21-S06` — Implement Deterministic Unusual-Transaction Outlier Detector (IQR / Historical Z-Score) & Scheduled Digest Report Mailer
- `FIN-P21-S07` — Build Vue 3 Dashtreme Topbar Notification Bell Dropdown (Live Unread Counter, Categorized Alerts, Mark-Read)
- `FIN-P21-S08` — Build Vue 3 Notification Center, Alert History & Granular Channel/Quiet-Hours Preferences UI
- `FIN-P21-S09` — Build Vue 3 Automation Rules Studio (IF/THEN Condition Builder, Execution Logs, Retroactive Batch Apply)
- `FIN-P21-S10` — Build Vue 3 Scheduled Financial Summary Subscriptions & Anomaly Review Queue UI

### PHASE 22 — AI Financial Assistant & Explainable Intelligence (Module 16 Part 2)
- `FIN-P22-S01` — Implement Provider-Agnostic `AiGatewayContract`, Configuration, Rate/Token Quotas & Graceful Offline/Disabled Fallback
- `FIN-P22-S02` — Implement User AI Privacy Opt-In Controls & Deterministic PII Redaction/Sanitization Pipeline
- `FIN-P22-S03` — Implement Authoritative PHP `FinancialContextSnapshotBuilder` (Guaranteeing Zero LLM Arithmetic Authority)
- `FIN-P22-S04` — Implement Deterministic `financial_insights` Generator + Optional AI Narrative Enricher with Exact Source Citations
- `FIN-P22-S05` — Implement Spending Variance Explainer, Debt/Gold-Pawn Strategy Explainer & What-If Scenario Narrative Service
- `FIN-P22-S06` — Implement `ai_conversations` & `ai_messages` Conversational Assistant Backend with Read-Only Grounded Domain Tools & Prompt-Injection Guards
- `FIN-P22-S07` — Build Vue 3 Personalized Financial Insights Feed & Citation Drill-Down Cards
- `FIN-P22-S08` — Build Vue 3 Contextual "Explain This" Drawers on Spending Reports, Debt Planner & What-If Scenarios
- `FIN-P22-S09` — Build Vue 3 Conversational AI Financial Assistant Drawer, Suggested Prompts & Privacy Consent Banner
- `FIN-P22-S10` — Execute AI Guardrail Verification Suite (Hallucination/Math-Override Prevention, PII Stripping, Disabled-AI Graceful UX)

### PHASE 23 — Universal Data Import, Export, Portability & Localization (Systems B & C)
- `FIN-P23-S01` — Implement Multi-Entity CSV/Spreadsheet Import Adapters (Accounts, Categories, Historical Transactions, Liabilities, Assets)
- `FIN-P23-S02` — Implement Dry-Run Multi-Entity Import Validator, Cross-Reference Resolver & Atomic Batch Rollback Service
- `FIN-P23-S03` — Implement Full User Data Portability Export Archive (`JSON` + `CSV` + Private Documents `ZIP` Manifest)
- `FIN-P23-S04` — Implement Controlled User Data Reset & Account Purge Workflow with Confirmation Checksums
- `FIN-P23-S05` — Externalize Backend Validation/Notification Strings & Configure Regional Locale/Financial-Year Presets (Zero Country Hardcoding)
- `FIN-P23-S06` — Integrate `vue-i18n` Message Catalogs, Locale-Aware Number/Date/Currency Formatting & RTL-Safe Layout Tokens
- `FIN-P23-S07` — Wire Dashtreme Topbar Language/Region Switcher & Persist User Locale Preferences End-to-End
- `FIN-P23-S08` — Build Vue 3 Universal Data Import & Migration Hub + Import Batch History / One-Click Rollback UI
- `FIN-P23-S09` — Build Vue 3 Data Portability & Full Archive Export Download Center
- `FIN-P23-S10` — Execute Multi-Currency Precision (`0`, `2`, `3`, `4` Decimals), Timezone Boundary & Localization Test Suite

### PHASE 24 — Security Hardening, Accessibility, Performance & Quality Assurance (Systems D, I, J, K, L)
- `FIN-P24-S01` — Implement Optional TOTP Two-Factor Authentication (Enrollment QR, Challenge Login, Encrypted Recovery Codes)
- `FIN-P24-S02` — Build Vue 3 Two-Factor Setup, Recovery Code Vault & Login 2FA Challenge Screen
- `FIN-P24-S03` — Execute Exhaustive Cross-Tenant IDOR & Authorization Policy Audit Test Suite Across All `/api/v1` Endpoints
- `FIN-P24-S04` — Harden HTTP Security Headers (CSP, HSTS, Frame/MIME Guards), Rate Limiters & Sensitive Field Encryption
- `FIN-P24-S05` — Implement `finora:audit-ledger` Integrity Verification Command (Zero-Sum, Balance Snapshot, Asset/Debt/Goal Reconciliation Audit)
- `FIN-P24-S06` — Benchmark & Optimize MySQL Queries/Composite Indexes for 100,000+ Transactions per User (`EXPLAIN` Verification)
- `FIN-P24-S07` — Tune Redis Cache Tag Invalidation, Queue Retry/Dead-Letter Policies & Memory-Safe Streaming Exports
- `FIN-P24-S08` — Conduct `WCAG 2.1 AA` Accessibility Remediation (Keyboard Focus Traps, ARIA Live Regions, Dark Glass & Light Mode Contrast)
- `FIN-P24-S09` — Validate & Freeze OpenAPI `3.1` Specification Parity Against All Implemented Laravel Routes & FormRequests
- `FIN-P24-S10` — Build & Execute End-to-End Playwright Critical Financial Lifecycle Test Suite

### PHASE 25 — Administration, Observability, Backup/DR & Production Deployment (Systems F, G, H, K)
- `FIN-P25-S01` — Implement Deep Health, Readiness & Queue/Storage Diagnostic Probes (`/api/v1/health`, `finora:system-status`)
- `FIN-P25-S02` — Implement Structured JSON Logging, Sensitive-Data Log Scrubber & Error Monitoring Telemetry Adapter
- `FIN-P25-S03` — Implement Privacy-Preserving Operational Admin CLI & System Maintenance Tools (Currencies/FX Health, Failed Jobs, Quotas)
- `FIN-P25-S04` — Implement Automated Encrypted MySQL + Private Storage Backup Scripts &Checksum Verification Command
- `FIN-P25-S05` — Author & Verify Point-in-Time Disaster Recovery Restore Drill & Rollback Runbook
- `FIN-P25-S06` — Author Production Container & Server Configuration (Nginx, PHP-FPM 8.3, MySQL 8, Redis 7, Supervisor, Scheduler)
- `FIN-P25-S07` — Build Automated CI/CD Quality Gate & Build Pipeline Configuration (GitHub Actions: Pint, Larastan, Pest, `vue-tsc`, Vitest, Build)
- `FIN-P25-S08` — Publish Interactive API Documentation Portal & External Integration Token Governance Guide
- `FIN-P25-S09` — Finalize Root `README.md`, Operator Runbooks, Security Disclosure Policy & `CHANGELOG.md` for `v1.0.0`
- `FIN-P25-S10` — Execute Final Production Readiness Verification Audit & Release Sign-Off
