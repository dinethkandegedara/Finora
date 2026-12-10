# FINORA — PRODUCT VISION & UX PHILOSOPHY

**Document ID:** `FINORA-DOC-01`  
**Status:** Baseline Approved  
**Related Documents:** [README.md](README.md) | [FINORA_MASTER_MODULES.md](FINORA_MASTER_MODULES.md) | [FINORA_FINANCIAL_DOMAIN_MODEL.md](FINORA_FINANCIAL_DOMAIN_MODEL.md) | [FINORA_IMPLEMENTATION_ROADMAP.md](FINORA_IMPLEMENTATION_ROADMAP.md)

---

## 1. Product Identity

- **Product Name:** Finora
- **Product Category:** Personal Financial Management (PFM) System
- **Platform:** Web-first responsive application (Desktop, Tablet, Mobile browsers), architected with versioned REST APIs to support future native mobile apps and offline synchronization.
- **Vision Statement:**
  > *"One place to understand, organize, manage, and plan your entire financial life."*

### The Nine Core User Questions
Every screen, calculation service, and workflow in Finora exists to answer one or more of nine core financial questions with mathematical precision:

| # | Core User Question | Primary Finora Modules Answering It |
| :- | :--- | :--- |
| **1** | **How much money do I have?** | Module 02 (Financial Accounts), Cross-Cutting A (Ledger Engine) |
| **2** | **Where does my money come from?** | Module 05 (Income Management), Module 13 (Income Activities & Cost Centers) |
| **3** | **Where does my money go?** | Module 03 (Transactions), Module 04 (Categories), Module 06 (Expense Management) |
| **4** | **What do I own?** | Module 02 (Liquid Accounts), Module 09 (Assets & Investments) |
| **5** | **What do I owe?** | Module 08 (Liability, Debt & Gold Pawn Management) |
| **6** | **What commitments are approaching?** | Module 10 (Recurring Payments & Financial Calendar), Module 15 (Document Expirations) |
| **7** | **What can I afford?** | Module 07 (Budgeting), Module 12 (Cash Flow, Safety Margins & What-If Scenarios) |
| **8** | **How is my financial position changing?** | Module 09 (Net Worth History), Module 14 (Reports, Trends & Financial Ratios) |
| **9** | **How can I improve my financial future?** | Module 11 (Savings & Goals), Module 12 (Debt Payoff & Simulations), Module 16 (Intelligence & AI) |

---

## 2. Target Audience & Persona Archetypes

Finora is built for real-world personal financial diversity—not an idealized single-paycheck household:

1. **The Student / Early-Career Starter**
   - *Needs:* Simple cash and digital wallet tracking, allowance/part-time income tracking, basic monthly spending limits, textbook/tuition savings goals, zero accounting terminology.
2. **The Salaried Employee**
   - *Needs:* Gross salary vs. tax/retirement/insurance deduction visibility, recurring rent/utilities/subscriptions calendar, monthly category or 50/30/20 budgeting, credit card statement reconciliation, vehicle lease or personal loan tracking, emergency fund planning.
3. **The Ride-Hailing / Delivery Gig Worker**
   - *Needs:* Multi-platform shift/weekly earnings summaries without tedious per-trip entry, motorcycle/car operating expense tracking (fuel, oil, chain/sprockets, tyres, brake pads, servicing, licensing, depreciation), periodic odometer readings, true net profit after maintenance reserves (`cost per km` and `cost per hour`).
4. **The Freelancer / Self-Employed Professional**
   - *Needs:* Irregular/variable client income tracking, expected vs. received invoice cash flow, multi-currency foreign client accounts, project/activity cost centers, tax set-aside allocations, cash-flow runway forecasting during lean months.
5. **The Multi-Asset & Debt Navigator**
   - *Needs:* Gold pawn loan management (pledged items, gold weight/purity, renewal interest vs. partial principal reduction, maturity redemption math), mortgages, informal money borrowed/lent, property/gold/stock/crypto valuations, ownership percentages, and true net worth vs. liquid net worth without double counting.
6. **Future Household Collaborators (Architectural Readiness)**
   - *Initial Scope:* Individual user accounts (`users` owning personal financial profiles/workspaces).
   - *Future Expansion:* Workspace/ledger ownership is abstracted via `user_id` + extensible workspace ownership boundaries so shared household workspaces can be introduced cleanly without rewriting ledger tables.

### Explicit Scope Boundaries
- **In Scope:** Personal finances, multi-source personal income, side-hustles, freelancing, rental properties, vehicle/gig cost centers, personal investments, gold pawn pledges, personal loans, documents, budgets, forecasting, and AI explanations.
- **Out of Scope:** Double-entry corporate statutory tax filings, multi-employee payroll processing, inventory warehouse ERP, double-sided corporate invoicing/accounts-payable subledgers, and direct bank screen-scraping in v1.0 (manual entry + rich CSV/spreadsheet import always work reliably).

---

## 3. Product Philosophy: Connected Ecosystem

Most personal finance tools fail because their features live in disconnected silos:
- Entering a loan repayment in an expense tracker treats the entire payment as "spent," failing to reduce loan principal or separate interest expense.
- Recording a bank transfer in a naive app inflates both monthly income and monthly expenses.
- Adding a savings account balance *and* adding "Cash Savings" in a net-worth tracker double-counts the same money.
- Editing a recurring rent amount from next month forward accidentally mutates last year's rent history.
- Reimbursable shared dinner expenses artificially inflate personal dining spend.

**Finora solves all of these structurally:**
1. Every module communicates through a **central Accounting Ledger & Domain Event Service**.
2. Loan repayments automatically split **principal reduction** (Liability decrease) from **interest & fee expense** (Expense increase).
3. Transfers move value between Asset/Liability accounts with **zero fake income/expense distortion**.
4. Reimbursable shared expenses isolate the **receivable portion** from personal net spending.
5. Net worth aggregates account-backed balances and standalone assets using explicit **anti-double-counting linkage rules** and ownership percentages.

---

## 4. User Experience Philosophy & Progressive Disclosure

### One Cohesive Application, Three Progressive Depth Layers
Finora **never** forks into "Finora Lite" and "Finora Pro." Instead, every screen follows **Progressive Disclosure**:

1. **Layer 1 — Essential Surface (Default for Beginners)**
   - Plain human language ("Money In", "Money Out", "Transfer", "What You Have", "What You Owe").
   - Fast 4-field quick transaction entry (Amount, Account, Category, Date + optional Note).
   - Simple visual indicators for account balances, upcoming bills, and monthly spending progress.
   - Underlying double-entry journal postings happen transparently behind the scenes.
2. **Layer 2 — Structured Planning (Discoverable Expanders & Dedicated Tabs)**
   - Split transactions, tags, receipt attachments, reimbursable expense splits, monthly/envelope budgets, savings goals, and standard loan trackers.
3. **Layer 3 — Precision Financial Engineering (Opt-In Advanced Panels)**
   - Gross-to-net payslip deduction breakdowns, custom loan & gold pawn interest conventions, statement reconciliation workbenches, historical FX overrides, asset depreciation schedules, vehicle component wear & cost-per-km analytics, and multi-scenario cash-flow simulations.

Users can toggle their default comfort level during onboarding (`experience_mode`: `essential`, `balanced`, `advanced`) and can expand advanced drawers on any individual form at any time without losing or hiding data.

### Visual Design Direction (Dashtreme UI Reference Fidelity)
- **Visual Baseline:** Faithful Vue 3 component adaptation of the supplied **Dashtreme Admin** HTML/CSS design reference (`design-reference/dashtreme-master/`).
- **Typography & Hierarchy:** `Roboto` (`400`, `500`, `700`), crisp numeric alignment (`font-variant-numeric: tabular-nums` on all monetary figures so columns align cleanly), high-contrast primary balances, and restrained chart usage (charts serve decisions; tables and KPI strips prioritize scannability).
- **Themes:** Preserves Dashtreme's signature 15 switchable glassmorphic background themes (`bg-theme1`–`bg-theme6` Gaussian textures, `bg-theme7`–`bg-theme15` gradients) persisted per user profile, **plus** a dedicated **Clean Light Financial Mode (`bg-theme-light`)** to satisfy daytime readability, print clarity, and WCAG 2.1 AA contrast preferences.
- **Interaction Completeness:** Every view implements deterministic **Loading Skeletons**, helpful **Empty States** with clear primary calls-to-action, actionable **Validation & Error States**, non-intrusive **Success Feedback**, **Destructive Action Confirmations** explaining downstream financial effects, and **Full Desktop/Tablet/Mobile Responsiveness**.

---

## 5. The Fifteen Immutable Product Principles

All architectural, database, backend, and frontend decisions across all 25 phases are governed by these 15 non-negotiable laws:

1. **Financial accuracy is more important than visual appearance.**
2. **Every financial movement must be traceable** back to an immutable or audit-trailed source event and balanced ledger entry.
3. **Avoid duplicate financial records** via idempotency keys, import row hashes, and linked-entity constraints.
4. **Related financial modules must communicate correctly** (Accounts <-> Ledger <-> Transactions <-> Budgets <-> Debts <-> Assets <-> Goals <-> Cost Centers).
5. **Historical financial records must be preserved** through append-only revisions, void/reversal journals, and non-destructive schedule versioning.
6. **Current estimates must not overwrite historical facts** (live FX rates, updated market valuations, and what-if scenarios never rewrite past recorded transactions).
7. **Users must control their financial data** (full export, selective deletion/archival with integrity checks, private document ownership).
8. **Support multiple currencies** natively at the account, transaction, asset, liability, and base-currency reporting levels.
9. **Do not hardcode country-specific financial rules** (financial year start, tax deductions, pawn rules, and date/number formats are user- or rule-configurable).
10. **Financial calculations must be deterministic and testable** (pure domain services with 100% reproducible unit tests; AI never computes authoritative totals).
11. **Every important feature must have appropriate validation** on both client UX and authoritative Laravel FormRequest + Domain Service layers.
12. **Never silently discard financial information** (rounding remainders in splits/installments are explicitly allocated to the final penny/minor unit; import rejections are reported line-by-line).
13. **Avoid unnecessary complexity for beginners** through progressive disclosure and smart defaults.
14. **Design the architecture for future expansion** (household workspaces, mobile apps, bank feed connectors, offline sync).
15. **Prefer modularity without unnecessary microservices** (clean domain-bounded Laravel modular monolith).
