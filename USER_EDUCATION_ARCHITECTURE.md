# Finora — User Education, Onboarding & Help Center Architecture

> **Status:** Architecture Specification for Phase 27 (`P27-01` – `P27-12`)  
> **Objective:** Make Finora approachable for complete beginners while empowering intermediate and advanced users to understand every calculation and module without cluttering the interface.

---

## 1. Architectural Pillars

### 1.1 Contextual Help Primitive (`FinInfoTip.vue`)
- **Placement:** Small, unobtrusive info icon (`zmdi-info-outline`) placed beside form labels (`FinFormField` / `FinInput` / `FinSelect`), dashboard KPIs (`FinMetricStrip`), financial ratios, loan/pawn interest conventions, and settings controls.
- **Cross-Device Interaction:**
  - **Desktop:** Hover or keyboard focus opens an accessible popover (`role="tooltip"` / `aria-describedby`).
  - **Touch Devices (Mobile/Tablet):** Tap toggles the popover open; tapping outside or pressing `Escape` dismisses it cleanly.
  - **Deep Link:** Optional `"Learn more →"` link opens the corresponding article in the permanent Help Center (`/help/:slug`) or inline slide-over drawer.

### 1.2 Authoritative Financial Glossary (Single Source of Truth)
- Stored as structured, versioned TypeScript/JSON content modules in `frontend/src/content/help/` (never hardcoded into scattered Vue templates) and cross-checked against `docs/FINANCIAL_RULES.md` and `FINORA_PROJECT_GLOSSARY.md`.
- Covers at minimum: *Principal, Interest, Reducing Balance, Flat Interest, Compound Interest, Daily Accrual (Gold Pawn), Opening Balance, Closing Balance, Available Balance, Net Worth, Liquid Net Worth, Liabilities, Budget Rollover, Zero-Based Budgeting, Cash Flow, Account Reconciliation, Straight-Line Depreciation, Investment Cost Basis (FIFO/Average)*.
- Every definition explicitly reflects Finora's actual `BigDecimal` backend logic—never inventing rules.

### 1.3 Guided Onboarding v2 (Skippable, Resumable, Replayable)
- **Current State:** `OnboardingView.vue` currently covers only 4 setup steps (`welcome_profile`, `financial_year`, `appearance`, `ready`).
- **Enhanced Guided Experience:**
  - Keeps initial setup fast and non-blocking (users can skip any optional step and resume later from a compact dashboard checklist card or Settings).
  - Adds an optional post-setup **"First Steps Checklist"** (`user_education_states` table) guiding users through:
    1. Adding their first Financial Account & Opening Balance.
    2. Creating a primary Income Source.
    3. Recording their first Expense or Transfer.
    4. Setting up a Monthly Budget.
    5. Optionally adding a Liability / Loan or Savings Goal.
    6. Touring the Executive Dashboard.

### 1.4 Interactive Product Walkthroughs
- Lightweight, zero-bloat Vue 3 spotlight/popover tour engine (`FinWalkthroughTour.vue` + `useEducationStore`) targeting key workflows (Dashboard, Transactions, Budgets, Liabilities/Gold Pawn, Calendar, Reports).
- Supports **Start, Next, Back, Pause, Skip, Resume, and Replay** from Settings or the Help Center.
- Persists completion/dismissal state per user in MySQL (`user_education_states`), never nagging users repeatedly.

### 1.5 Permanent Searchable Help & Learning Center (`/help`)
- Accessible permanently from `AppSidebar.vue` and `AppTopbar.vue`.
- Structured into 15 clear categories: *Getting Started, Accounts, Transactions, Income, Expenses, Budgeting, Loans & Liabilities (including Gold Pawn), Assets & Net Worth, Savings Goals, Cash Flow & What-If, Financial Calendar, Reports & Analytics, Income Activities & Vehicles, Documents & Privacy, Settings & Portability*, plus **FAQ** and **Financial Glossary**.
- Client-side instant full-text search with category filtering, highlighted snippets, related-article links, and contextual entry points (`?article=...`) from every module header.

### 1.6 Safe Sample / Demo Data Isolation
- **Strict Financial Safety Rule:** Sample/demo transactions MUST NEVER be mixed into a user's real financial ledger!
- Implemented either as a dedicated, clearly badged **Read-Only Interactive Sandbox Preview** or an isolated **Demo Mode toggle** that operates on an explicitly tagged, purgeable sandbox account/state with a prominent banner (`"DEMO MODE — Sample Data Only"`) and zero writes to real user accounts.

---

## 2. Database & API Footprint (Phase 27)

- **Table:** `user_education_states` (`user_id` unique FK `CASCADE`, `onboarding_checklist_json`, `completed_tours_json`, `dismissed_tips_json`, `help_preferences_json`, `timestamps`).
- **Endpoints:**
  - `GET /api/v1/education/state`
  - `PATCH /api/v1/education/state` (mark checklist step, complete/dismiss tour, reset tutorials)
  - `POST /api/v1/education/reset` (replay onboarding & walkthroughs)
