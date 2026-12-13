# Finora — Personal Financial Management Platform

> **"One place to understand, organize, manage, and plan your entire financial life."**

Finora is a commercial-grade, web-first **Personal Financial Management (PFM)** platform built as a modular monolith with **Laravel (PHP)**, **MySQL**, **Redis**, and **Vue 3 (TypeScript)**. Unlike single-purpose expense trackers, Finora connects liquid accounts, double-entry ledger postings, multi-currency transactions, hierarchical categories, gross-to-net income, shared expenses, multi-methodology budgets, complex debts (including gold pawn loans and custom lender conventions), physical and investment assets, net worth, recurring financial calendars, savings goals, cash-flow simulations, gig/vehicle cost centers, private financial documents, rule-based automation, and explainable AI insights into one deterministic financial ecosystem.

---

## Table of Contents

1. [Product Overview](#1-product-overview)
2. [Core Product Principles](#2-core-product-principles)
3. [Technology Stack](#3-technology-stack)
4. [Repository & Directory Structure](#4-repository--directory-structure)
5. [Planning & Architecture Documentation](#5-planning--architecture-documentation)
6. [Prerequisites](#6-prerequisites)
7. [Development Setup & Commands (Phase 04+)](#7-development-setup--commands-phase-04)
8. [Testing Strategy](#8-testing-strategy)
9. [Git & Execution Governance](#9-git--execution-governance)
10. [Deployment Overview](#10-deployment-overview)

---

## 1. Product Overview

Finora empowers users—from students and salaried employees to freelancers, ride-hailing/delivery gig workers, and investors with complex asset/liability portfolios—to answer nine fundamental questions at any moment:

1. **How much money they have** (verified cash, bank, wallet, and deposit balances).
2. **Where their money comes from** (gross vs. deductions vs. net across multiple income streams).
3. **Where their money goes** (personal, household, subscription, shared, and activity operating expenses).
4. **What they own** (cash, property, vehicles, gold/jewellery, securities, crypto, business equity).
5. **What they owe** (loans, leases, mortgages, credit cards, informal borrowing, and gold pawn pledges).
6. **What financial commitments are approaching** (installments, bills, renewals, pawn maturities, tax dates).
7. **What they can afford** (cash-flow runway, safety margins, and non-destructive what-if simulations).
8. **How their financial position is changing** (historical net worth, savings rate, debt-to-asset trends).
9. **How to improve their financial future** (debt payoff strategies, maintenance reserves, goal projections, guardrailed AI insights).

### Progressive Disclosure UX
Finora serves beginners, intermediate planners, and advanced analysts within **one cohesive application**:
- **Essential View (Beginner):** Clean cash/account balances, effortless income/expense/transfer entry, simple category spending summary, and upcoming bill reminders—zero accounting jargon required.
- **Planner View (Intermediate):** Multi-methodology budgets (monthly, zero-based, envelope), savings goals, recurring calendar, and loan/credit tracking.
- **Analyst View (Advanced):** Gross-to-net payslip breakdowns, multi-convention loan & gold pawn interest schedules, asset valuation/depreciation timelines, gig/vehicle cost-per-km centers, ledger reconciliation, and sandbox cash-flow scenario comparisons.

---

## 2. Core Product Principles

1. **Financial accuracy over visual decoration:** Authoritative decimal math (`DECIMAL(19,4)` + `brick/money` / `bcmath`), never floating-point arithmetic, never authoritative frontend math.
2. **End-to-end traceability:** Every monetary movement posts balanced double-entry journal lines (`journal_entries` + `journal_lines`) inside an atomic MySQL transaction.
3. **Zero duplication & zero double counting:** Strict separation between account-backed cash/investments and standalone assets; idempotent posting and duplicate-import fingerprinting.
4. **Immutable historical facts:** Revaluations, FX rate updates, and recurring schedule edits apply prospectively and never overwrite historical facts.
5. **User data ownership & privacy:** Strict tenant isolation, private encrypted/signed document storage, full JSON/CSV/PDF portability, and explicit opt-in AI boundaries.
6. **International & multi-currency ready:** ISO-4217 precision-aware money handling, historical FX snapshots, externalized i18n strings, and configurable financial years without hardcoded country rules.

---

## 3. Technology Stack

| Layer | Approved Technology | Purpose |
| :--- | :--- | :--- |
| **Backend Framework** | **Laravel 11+ (PHP 8.3+)** | Modular monolith REST API (`/api/v1`), domain services, policies, queues, scheduled commands |
| **Database** | **MySQL 8.0+** (`InnoDB`, `utf8mb4`) | ACID relational storage, `DECIMAL(19,4)` monetary columns, `DECIMAL(24,10)` FX rates, row-level locking |
| **Cache & Queues** | **Redis 7+** | Queued imports, PDF/CSV exports, recurring schedule generation, notifications, rate limiting |
| **Frontend Framework** | **Vue 3 + TypeScript** (Vite) | Single-Page Application (Composition API, `<script setup>`, Vue Router 4, Pinia state management) |
| **UI & Styling** | **Dashtreme Design System + Tailwind CSS / Scoped Tokens** | Faithful Vue 3 component recreation of the supplied Dashtreme UI (`Roboto`, glassmorphic cards, 15 switchable themes + High-Contrast Light Mode, Chart.js, FullCalendar) |
| **Authentication** | **Laravel Sanctum** | SPA stateful cookie/CSRF authentication + scoped API token capability + optional TOTP 2FA |
| **Testing** | **Pest (PHPUnit) + Vitest + Playwright** | Financial math unit tests, Laravel feature/API tests, Vue component tests, and E2E journeys |
| **Static Analysis** | **Laravel Pint + Larastan (PHPStan) + ESLint + `vue-tsc`** | Automated code formatting and strict type checking across PHP and TypeScript |

*(See [FINORA_TECHNICAL_REQUIREMENTS.md](FINORA_TECHNICAL_REQUIREMENTS.md) for the complete architectural specification and Vue 3 vs. React evaluation record.)*

---

## 4. Repository & Directory Structure

```text
Finora/
├── .editorconfig                     # Cross-IDE UTF-8, LF, 4-space PHP / 2-space TS/Vue rules
├── backend/                          # Laravel 11+ Modular Monolith REST API (scaffolded in FIN-P04-S02)
├── frontend/                         # Vue 3 + TypeScript + Vite SPA (scaffolded in FIN-P04-S06)
├── scripts/                          # Local dev, verification & operational helper scripts
├── docs/                             # Living lifecycle & context governance documents
│   ├── PROJECT_CONTEXT.md            # Active product & architectural summary (Phase 01+)
│   ├── ARCHITECTURE.md               # Domain module boundaries & ADRs (Phase 02+)
│   ├── DATABASE_SCHEMA.md            # Authoritative MySQL table & index dictionary (Phase 02+)
│   ├── FINANCIAL_RULES.md            # Ledger invariants, rounding, FX & interest formulas (Phase 01+)
│   ├── API_SPECIFICATION.md          # Versioned /api/v1 contracts & error codes (Phase 02+)
│   ├── DESIGN_SYSTEM.md              # Dashtreme-to-Vue 3 tokens & component specs (Phase 03+)
│   ├── IMPLEMENTATION_STATUS.md      # Live phase/step completion tracker
│   ├── DECISION_LOG.md               # Chronological Architecture Decision Records
│   └── TESTING_STRATEGY.md           # Test pyramid, ledger invariants & coverage gates
├── design-reference/                 # Local-only HTML/CSS UI reference (gitignored — NEVER committed)
│   └── dashtreme-master/             # Supplied Dashtreme Admin HTML/CSS/JS reference template
├── FINORA_PRODUCT_VISION.md          # Master product vision, personas & UX philosophy
├── FINORA_MASTER_MODULES.md          # Complete 16-module + 12 cross-cutting system inventory
├── FINORA_IMPLEMENTATION_ROADMAP.md  # 25-phase master delivery roadmap & milestones
├── FINORA_DEPENDENCY_MAP.md          # Module, schema & phase dependency graph
├── FINORA_TECHNICAL_REQUIREMENTS.md  # Stack specifications, non-functional SLAs & security baseline
├── FINORA_FINANCIAL_DOMAIN_MODEL.md  # Canonical entities, double-entry ledger & calculation laws
├── FINORA_PROJECT_GLOSSARY.md        # Standardized financial & architectural terminology
├── INSTRUCTION_PROMPTS.md            # Private master execution prompt manual (gitignored — NEVER committed)
├── CHANGELOG.md                      # Chronological project release & milestone history
├── .gitignore                        # Excludes INSTRUCTION_PROMPTS.md, design-reference/, secrets & builds
└── README.md                         # Project overview & developer quickstart
```

---

## 5. Planning & Architecture Documentation

Start here to understand the Finora specification before executing any development step:

- **[FINORA_PRODUCT_VISION.md](FINORA_PRODUCT_VISION.md)** — Product identity, target personas, progressive disclosure model, and core principles.
- **[FINORA_MASTER_MODULES.md](FINORA_MASTER_MODULES.md)** — Exhaustive breakdown of all 16 product modules and 12 cross-cutting systems.
- **[FINORA_FINANCIAL_DOMAIN_MODEL.md](FINORA_FINANCIAL_DOMAIN_MODEL.md)** — Double-entry ledger mechanics, currency precision, loan/gold-pawn interest strategies, anti-double-counting net worth rules, and cost-center accounting.
- **[FINORA_TECHNICAL_REQUIREMENTS.md](FINORA_TECHNICAL_REQUIREMENTS.md)** — Laravel/MySQL/Redis/Vue 3 architecture, API standards, Dashtreme UI conversion strategy, security, and performance budgets.
- **[FINORA_IMPLEMENTATION_ROADMAP.md](FINORA_IMPLEMENTATION_ROADMAP.md)** — 25-phase sequential execution plan and phase exit gates.
- **[FINORA_DEPENDENCY_MAP.md](FINORA_DEPENDENCY_MAP.md)** — Inter-phase and inter-module technical dependency DAG.
- **[FINORA_PROJECT_GLOSSARY.md](FINORA_PROJECT_GLOSSARY.md)** — Canonical definitions for every financial and domain term used across code and APIs.
- **[docs/IMPLEMENTATION_STATUS.md](docs/IMPLEMENTATION_STATUS.md)** — Real-time progress tracker across all 25 phases.

---

## 6. Prerequisites

Before scaffolding and running the application (`FIN-P04-S02` onward), ensure your development workstation has:

- **PHP** `>= 8.3` (XAMPP `C:\xampp\php` added to `PATH`) with extensions enabled in `php.ini`: `bcmath`, `intl`, `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd` (and `redis` if using phpredis; `predis/predis` is also supported)
  - *Windows XAMPP note:* Uncomment `extension=intl` (and `extension=gd`, `extension=zip`) in `C:\xampp\php\php.ini` if not yet enabled.
- **Composer** `>= 2.7`
- **MySQL** `>= 8.0` (or XAMPP MariaDB `10.11+` with `InnoDB`, `utf8mb4`, and strict SQL mode)
- **Redis** `>= 7.0` (local service, WSL2, or Docker container for queues/cache)
- **Node.js** `>= 20.11 LTS` and **npm** `>= 10`
- **Git** `>= 2.40`

### Local Database Provisioning (`finora` & `finora_testing`)
Create both the primary development database and the dedicated test database (never use SQLite for Finora tests — see [`docs/TESTING_STRATEGY.md`](docs/TESTING_STRATEGY.md)):

```sql
CREATE DATABASE IF NOT EXISTS finora CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS finora_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

---

## 7. Development Setup & Commands (Verified — Phase 04 Complete)

> **Current Stage:** **Phases 01–04 are complete and signed off (`41 / 259` steps).** The Laravel 13 API (`backend/`), Vue 3 + TypeScript SPA (`frontend/`), Dashtreme design system, core `Fin*` UI primitives, `/api/v1/health` probe, and `/sanctum/csrf-cookie` dev proxy handshake are verified end-to-end. Next stage: **Phase 05 — Authentication, Security Controls & User Foundation (`FIN-P05-S01`)**.

### Local Startup (Two Terminals)

```powershell
# Terminal 1 — Backend (Laravel API on http://127.0.0.1:8000)
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000

# Terminal 2 — Frontend (Vue 3 + TypeScript SPA on http://localhost:5173)
cd frontend
npm.cmd install
Copy-Item .env.example .env.local
npm.cmd run dev      # Proxies /api & /sanctum -> http://127.0.0.1:8000
                     # Diagnostic route: http://localhost:5173/system-status
```

### Verified Quality & Test Commands

```powershell
# Backend quality gate (Pint + Larastan Level 6 + Pest on finora_testing)
cd backend
php artisan migrate:fresh --env=testing
composer quality

# Frontend quality gate (vue-tsc + ESLint + Vitest + Vite production build)
cd frontend
npm.cmd run quality
```

*(Note for Windows PowerShell 5.1 with `Restricted` script execution policy: invoke `npm.cmd` and `npx.cmd` instead of `npm` / `npx`.)*

---

## 8. Testing Strategy

Finora enforces strict automated verification across every implementation step:

- **Financial Math & Domain Unit Tests (`backend/tests/Unit`):** Deterministic decimal arithmetic, currency rounding, FX snapshots, ledger zero-sum invariants, loan amortization conventions, gold pawn redemption math, and net-worth anti-double-counting.
- **API & Integration Feature Tests (`backend/tests/Feature`):** Validation rules, Sanctum auth, tenant isolation (IDOR prevention), DB transaction rollback on partial failure, and idempotency keys.
- **Frontend Component & Store Tests (`frontend/tests`):** Vitest + Vue Test Utils verification of Pinia stores, progressive disclosure states, loading/empty/error states, and Dashtreme component parity.
- **End-to-End Journeys (Phase 24):** Playwright multi-step user journeys from onboarding to financial reporting.

---

## 9. Git & Execution Governance

- **Manual Commit & Push Control:** Every mini-step is executed sequentially (`FIN-P01-S01` onward). Automated agents **never** execute `git commit` or `git push`; the developer reviews test output and `git diff`, then commits and pushes manually.
- **Mandatory Exclusions:** `INSTRUCTION_PROMPTS.md` and `design-reference/` (containing `dashtreme-master`) are permanently excluded via `.gitignore` and must never be committed to Git.

---

## 10. Deployment Overview

In **Phase 25**, Finora targets a hardened Linux container/VM topology:
- **Nginx** serving the compiled Vue 3 static bundle and proxying `/api/v1` to **PHP-FPM 8.3**.
- **MySQL 8.0** primary database with automated daily + binlog point-in-time encrypted backups.
- **Redis 7** backing Laravel cache, session locks, and **Supervisor**-managed queue workers + Laravel Scheduler (`schedule:run`).
- **Private Object/Disk Storage** outside any public webroot for encrypted/signed user financial documents (`Module 15`).
