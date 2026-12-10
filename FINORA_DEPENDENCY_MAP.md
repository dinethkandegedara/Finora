# FINORA — DEPENDENCY MAP & COVERAGE MATRIX

**Document ID:** `FINORA-DOC-04`  
**Status:** Baseline Approved  
**Related Documents:** [FINORA_MASTER_MODULES.md](FINORA_MASTER_MODULES.md) | [FINORA_IMPLEMENTATION_ROADMAP.md](FINORA_IMPLEMENTATION_ROADMAP.md) | [FINORA_TECHNICAL_REQUIREMENTS.md](FINORA_TECHNICAL_REQUIREMENTS.md)

---

## 1. Master Phase Dependency Directed Acyclic Graph (DAG)

```mermaid
flowchart TD
    P01["P01: Requirements & Financial Rules"] --> P02["P02: Architecture, DB Blueprint & API Spec"]
    P01 --> P03["P03: UX & Dashtreme Design System"]
    P02 --> P04["P04: Monorepo Setup & Vue/Laravel Infra"]
    P03 --> P04
    P04 --> P05["P05: Auth, Profiles & Onboarding (Mod 01)"]
    P05 --> P06["P06: Accounting Ledger & FX Engine (Sys A)"]
    P06 --> P07["P07: Financial Accounts & Reconciliation (Mod 02)"]
    P06 --> P08["P08: Categories, Tags & Rules Base (Mod 04)"]
    P07 --> P09["P09: Transaction Management & CSV Import (Mod 03)"]
    P08 --> P09
    P09 --> P10["P10: Income Management & Forecasting (Mod 05)"]
    P09 --> P11["P11: Expense Management & Shared Splits (Mod 06)"]
    P10 --> P12["P12: Budgeting & Money Allocation (Mod 07)"]
    P11 --> P12
    P09 --> P13["P13: Liabilities, Loans & Gold Pawn (Mod 08)"]
    P13 --> P14["P14: Assets, Investments & Net Worth (Mod 09)"]
    P10 --> P15["P15: Recurring Schedules & Calendar (Mod 10)"]
    P11 --> P15
    P13 --> P15
    P12 --> P16["P16: Savings & Financial Goals (Mod 11)"]
    P13 --> P16
    P12 --> P17["P17: Cash Flow, Debt Payoff & What-If (Mod 12)"]
    P14 --> P17
    P15 --> P17
    P16 --> P17
    P10 --> P18["P18: Income Activities & Vehicle Cost Centers (Mod 13)"]
    P11 --> P18
    P14 --> P18
    P09 --> P19["P19: Private Documents & Records Vault (Mod 15)"]
    P13 --> P19
    P14 --> P19
    P18 --> P19
    P17 --> P20["P20: Reports, Statements & Analytics (Mod 14)"]
    P18 --> P20
    P15 --> P21["P21: Notifications, Reminders & Rules (Mod 16.1)"]
    P19 --> P21
    P20 --> P21
    P20 --> P22["P22: Guardrailed AI Financial Intelligence (Mod 16.2)"]
    P21 --> P22
    P19 --> P23["P23: Universal Portability & Localization (Sys B, C)"]
    P20 --> P23
    P22 --> P24["P24: Security, WCAG, 100k Perf & E2E QA (Sys D,I,J,L)"]
    P23 --> P24
    P24 --> P25["P25: Admin Ops, Backup/DR & Prod Deployment (Sys F,G,H,K)"]
```

---

## 2. Explicit Phase-to-Phase Technical Prerequisites

| Phase | Hard Prerequisite Phases | Exact Technical Reason for Dependency |
| :---: | :--- | :--- |
| **P01** | None | Establishes product requirements, financial laws (`FINANCIAL_RULES.md`), and testing baselines. |
| **P02** | P01 | Database types, domain boundaries, and API contracts derive directly from Phase 01 financial rules. |
| **P03** | P01, P02 | UX progressive disclosure tiers and UI form inputs reflect domain rules and `/api/v1` payloads. |
| **P04** | P02, P03 | Scaffolds Laravel, MySQL, Redis, Vue 3, and Dashtreme UI primitives according to locked ADRs and tokens. |
| **P05** | P04 | Requires Laravel Sanctum, base Vue shell, currencies seed, and API envelope middleware. |
| **P06** | P05 | Ledger postings require `users`, `financial_profiles` (`base_currency_code`), `currencies`, and `audit_logs`. |
| **P07** | P06 | **Critical:** Financial accounts post opening balances, transfers, and reconciliation entries into Phase 06 `journal_entries`. |
| **P08** | P06 | Categories map to `INCOME`/`EXPENSE`/`ASSET`/`LIABILITY` ledger accounts provisioned in Phase 06. |
| **P09** | P07, P08 | Transactions debit/credit Phase 07 `financial_accounts` and classify splits via Phase 08 `categories` & `tags`. |
| **P10** | P09 | Gross-to-net income records create and enrich Phase 09 `transactions` and Phase 06 `journal_lines`. |
| **P11** | P09 | Subscriptions, shared-expense receivable splits, and reimbursements extend Phase 09 expense transactions. |
| **P12** | P07, P08, P10, P11 | Budgets allocate expected/actual income (P10) across expense categories (P08/P11) and verify unallocated account liquidity (P07). |
| **P13** | P06, P07, P09 | Loan/gold-pawn disbursements and repayments split principal vs. interest/fees across ledger journals and payment transactions. |
| **P14** | P07, P09, P13 | Net worth deduplicates P07 liquid accounts, links mortgages/leases/gold-pawn pledges from P13 to assets, and posts purchase/disposal transactions via P09. |
| **P15** | P09, P10, P11, P13, P14 | Financial calendar unifies recurring income (P10), bills/subscriptions (P11), loan/pawn maturities (P13), and FD/asset renewals (P07/P14). |
| **P16** | P07, P12, P13 | Goals earmark P07 savings balances without conflicting with P12 budget envelopes and track P13 debt-free payoff targets. |
| **P17** | P10, P12, P13, P14, P15, P16 | Cash-flow forecasting, purchase affordability, debt snowball/avalanche, and sandbox scenarios synthesize all upstream obligations and balances. |
| **P18** | P09, P10, P11, P14 | Gig/activity cost centers attribute P09/P10/P11 revenues & expenses and link vehicle maintenance/depreciation to P14 vehicle assets. |
| **P19** | P07, P09, P13, P14, P18 | Polymorphically attaches receipts, statements, loan contracts, gold pawn tickets, warranties, and vehicle service invoices across all domain entities. |
| **P20** | P06–P19 | Financial statements, executive dashboard KPIs, MoM/YoY comparisons, and financial ratios query all completed domain modules. |
| **P21** | P08, P12, P13, P15, P19, P20 | Dispatches reminders for P15 due dates, P13 pawn maturities, P19 document expirations, P12 budget warnings, and runs scheduled P20 digests. |
| **P22** | P17, P20, P21 | Guardrailed AI consumes verified P20 reports, P17 scenario comparisons, and P21 deterministic insights—never computing raw math itself. |
| **P23** | P05–P20 | Full account portability archive and multi-entity importers serialize/deserialize all domain schemas; `vue-i18n` localizes all UI modules. |
| **P24** | P05–P23 | Hardens 2FA, runs full-surface IDOR tests, benchmarks 100k-transaction queries, audits ledger invariants, verifies WCAG & OpenAPI, and runs E2E suites. |
| **P25** | P24 | Packages hardened, verified platform with health probes, encrypted backup/DR drills, CI/CD, and production server configuration. |

---

## 3. Inter-Module Communication & Anti-Corruption Contracts

1. **Accounts (`Mod 02`) <-> Ledger (`Sys A`):** `financial_accounts.current_balance` is a materialized read cache strictly synchronized inside `LedgerPostingService` transactions and verifiable at any time against `SUM(journal_lines)` via `finora:audit-ledger`.
2. **Transactions (`Mod 03`) <-> Budgets (`Mod 07`):** Standard expenses increase category budget actuals; refunds posted against an expense category *decrease* category actuals; third-party portions of Shared Expenses (`Mod 06`) hit `SharedExpenseReceivable` and *do not* inflate personal budget actuals.
3. **Liabilities / Gold Pawn (`Mod 08`) <-> Assets / Net Worth (`Mod 09`):** Pledging a Gold Asset to a Gold Pawn Loan sets `assets.pledge_status = 'pledged'` and links `pawn_pledges.linked_asset_id`. Total Assets continues to hold the gold's market value (× ownership %), while Total Liabilities holds the unpaid pawn principal + accrued unpaid interest—preventing both double counting and collateral disappearance.
4. **Envelopes (`Mod 07`) & Goals (`Mod 11`) <-> Liquid Accounts (`Mod 02`):** Both pull from the shared `Budgetable Liquid Pool` so a user cannot simultaneously earmark the same physical bank rupee/dollar to an active spending envelope and a locked savings goal without seeing negative `Unallocated Funds`.
5. **Vehicle Operations (`Mod 13`) <-> Vehicles (`Mod 09`) & Expenses (`Mod 03/06`):** Logging a paid vehicle tyre replacement or fuel purchase creates (or links to) one real `Expense` transaction while attaching structured `vehicle_service_records` / `fuel_logs` metadata—never creating duplicate cash outflows.
6. **What-If Scenarios (`Mod 12`) & AI Assistant (`Mod 16`) -> Core Ledger (`Sys A`):** Strictly **one-way read-only** dependencies. Neither module possesses write credentials or service methods capable of mutating `journal_entries` or `transactions`.

---

## 4. Complete Module & Cross-Cutting Coverage Matrix

**Legend:** `P` = Primary Design/Implementation Phase | `I` = Integrated / Extended / Audited Phase

| Module / System | 01 | 02 | 03 | 04 | 05 | 06 | 07 | 08 | 09 | 10 | 11 | 12 | 13 | 14 | 15 | 16 | 17 | 18 | 19 | 20 | 21 | 22 | 23 | 24 | 25 |
| :--- | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| **Mod 01: Platform Foundation** | I | I | I | I | **P** | | | | | | | | | | | | | | | | | | I | I | I |
| **Mod 02: Financial Accounts** | I | I | I | | | I | **P** | | I | | | I | I | I | I | I | I | | I | I | I | | I | I | |
| **Mod 03: Transaction Mgmt** | I | I | I | | | I | | I | **P** | I | I | I | I | I | I | I | | I | I | I | I | | I | I | |
| **Mod 04: Categories & Org** | I | I | I | | | | | **P** | I | I | I | I | | | | | | I | | I | I | | I | I | |
| **Mod 05: Income Mgmt** | I | I | I | | | | | | I | **P** | | I | | | I | | I | I | | I | | I | I | I | |
| **Mod 06: Expense Mgmt** | I | I | I | | | | | | I | | **P** | I | | | I | | I | I | | I | I | I | I | I | |
| **Mod 07: Budgeting & Alloc** | I | I | I | | | | | | | | | **P** | | | | I | I | | | I | I | I | I | I | |
| **Mod 08: Liability & Pawn** | I | I | I | | | | | | I | | | | **P** | I | I | I | I | | I | I | I | I | I | I | |
| **Mod 09: Assets & Net Worth** | I | I | I | | | | | | I | | | | I | **P** | I | | I | I | I | I | | I | I | I | |
| **Mod 10: Recurring & Calendar**| I | I | I | | | | | | | | I | | I | | **P** | | I | | I | I | I | | I | I | |
| **Mod 11: Savings & Goals** | I | I | I | | | | | | | | | I | I | | | **P** | I | | | I | I | I | I | I | |
| **Mod 12: Cash Flow & Plan** | I | I | I | | | | | | | | | | I | I | I | I | **P** | | | I | | I | | I | |
| **Mod 13: Activities & Vehicles**| I | I | I | | | | | | I | I | I | | | I | | | | **P** | I | I | I | I | I | I | |
| **Mod 14: Reports & Analytics** | I | I | I | | | | | | | | | | | | | | | | | **P** | I | I | I | I | |
| **Mod 15: Documents & Records** | I | I | I | I | | | | | | | | | I | I | | | | I | **P** | | I | | I | I | I |
| **Mod 16: Intelligence & AI** | I | I | I | | | | | I | | | | | | | | | | | | | **P** | **P** | | I | |
| **Sys A: Accounting Ledger** | **P** | **P** | | | | **P** | I | I | I | I | I | | I | I | | | | I | | I | | | | **P** | |
| **Sys B: Import/Export/Migrate**| I | I | | | | | | | **P** | | | | | | | | | | | **P** | | | **P** | I | |
| **Sys C: Localization & FX** | **P** | I | I | | **P** | **P** | I | | | | | | | | | | | | | | | | **P** | I | |
| **Sys D: Security & Privacy** | I | **P** | | I | **P** | I | I | I | I | I | I | I | I | I | I | I | I | I | **P** | I | I | **P** | I | **P** | I |
| **Sys E: Notifications** | I | I | I | | | | | | | | | I | I | | I | I | | I | I | | **P** | | | I | |
| **Sys F: Admin & Operations** | | I | | **P** | | | | | | | | | | | | | | | | | | | | | **P** |
| **Sys G: Error & Monitoring** | | **P** | I | **P** | | | | | | | | | | | | | | | | | | | | I | **P** |
| **Sys H: Backup & Recovery** | | I | | | | | | | | | | | | | | | | | I | | | | I | | **P** |
| **Sys I: Accessibility (WCAG)**| | | **P** | **P** | I | | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | **P** | |
| **Sys J: Performance & Scale** | | **P** | | | | **P** | I | | I | | | | | I | | | | | | **P** | | | | **P** | I |
| **Sys K: API Documentation** | | **P** | | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | **P** | **P** |
| **Sys L: Automated Testing** | **P** | | | **P** | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | I | **P** | I |
