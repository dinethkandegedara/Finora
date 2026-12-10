# FINORA — LIVING PROJECT CONTEXT

**Last Updated:** 2026-12-10  
**Status:** Active Governance Baseline (`FIN-P01-S01`)  
**Canonical Terminology:** All domain terms must match [`FINORA_PROJECT_GLOSSARY.md`](../FINORA_PROJECT_GLOSSARY.md) verbatim.

---

## 1. Product Identity & Vision

**Finora** is a commercial-grade Personal Financial Management (PFM) platform built around one vision:

> *"One place to understand, organize, manage, and plan your entire financial life."*

Finora answers **9 Core User Questions**: how much money users have, where it comes from, where it goes, what they own, what they owe, what commitments are approaching, what they can afford, how their position is changing, and how to improve their financial future.

- **Audience:** Students, employees, freelancers, self-employed individuals, gig workers, individuals with multiple income sources, assets, investments, and complex liabilities (including gold pawn loans). Individual accounts first; household collaboration is architecturally supported for future expansion.
- **UX Philosophy:** One cohesive web-first responsive application using **progressive disclosure** (`essential`, `balanced`, `advanced` experience modes) rather than separate beginner/advanced apps.
- **Scope Boundary:** Personal finances and income-generating personal activities (gig work, freelancing, rentals, vehicle cost centers) are in scope; full small-business ERP/accounting is out of scope. Manual entry always works; CSV/spreadsheet imports are supported; offline sync is a future expansion.

---

## 2. Locked Technology Stack

| Layer | Locked Technology | Governing ADR |
| :--- | :--- | :--- |
| **Architecture** | Modular Monolith (`backend/app/Domains/`, `backend/app/Shared/`), versioned REST API (`/api/v1`) | [`ADR-001`](DECISION_LOG.md#adr-001--modular-monolith-architecture-over-microservices) |
| **Backend** | Laravel 11+ (PHP 8.3+), Laravel Sanctum auth, database transactions for all monetary mutations | [`ADR-002`](DECISION_LOG.md#adr-002--laravel-11-php-83-mysql-80-and-redis-7-backend-stack) |
| **Database & Infra** | MySQL 8.0+ (InnoDB, `DECIMAL(19,4)` money, `DECIMAL(24,10)` FX/quantities, `DECIMAL(10,6)` rates), Redis 7+ (cache/queues), private file storage | [`ADR-002`](DECISION_LOG.md#adr-002--laravel-11-php-83-mysql-80-and-redis-7-backend-stack) |
| **Frontend** | Vue 3 + TypeScript (Composition API, `<script setup>`), Pinia, Vue Router 4, Tailwind CSS, Vite | [`ADR-003`](DECISION_LOG.md#adr-003--vue-3--typescript-frontend-stack-locked-over-react) |
| **UI Reference** | Dashtreme Admin HTML/CSS template adapted to pure Vue 3 (no legacy jQuery) + High-Contrast Light Financial Mode | [`ADR-004`](DECISION_LOG.md#adr-004--dashtreme-ui-reference-adaptation-without-legacy-jquery) |
| **Testing** | Pest/PHPUnit (backend & financial math), Vitest + Vue Test Utils (frontend), Playwright (critical E2E) | [`FINORA_TECHNICAL_REQUIREMENTS.md`](../FINORA_TECHNICAL_REQUIREMENTS.md) |

---

## 3. The 15 Product Principles

1. **Financial accuracy is more important than visual appearance.**
2. **Every financial movement must be traceable** (double-entry ledger + audit trail).
3. **Avoid duplicate financial records** (idempotency keys, CSV duplicate detection, transfer linking).
4. **Related financial modules must communicate correctly** (single authoritative posting engine).
5. **Historical financial records must be preserved** (immutable posted journals; reversals instead of silent overwrites).
6. **Current estimates must not overwrite historical facts** (frozen FX snapshots, separate valuation histories, isolated what-if scenarios).
7. **Users must control their financial data** (full export, portability, deletion controls).
8. **Support multiple currencies** architecturally from day one.
9. **Do not hardcode country-specific financial rules** (tax, interest, fiscal year, and regional conventions are configurable, never hardcoded).
10. **Financial calculations must be deterministic and testable** (backend decimal arithmetic only; never floating-point or AI-authoritative).
11. **Every important feature must have appropriate validation.**
12. **Never silently discard financial information.**
13. **Avoid unnecessary complexity for beginners** (progressive disclosure).
14. **Design the architecture for future expansion** (households, native mobile, offline sync).
15. **Prefer modularity without unnecessary microservices.**

---

## 4. Repository Layout & Private Exclusions

```text
Finora/
├── README.md                          # Project overview, setup, and commands
├── CHANGELOG.md                       # Chronological milestone log
├── FINORA_*.md                        # 7 immutable/baseline master planning documents
├── docs/                              # Living operational & technical context docs
│   ├── PROJECT_CONTEXT.md             # This file — fast orientation for fresh sessions
│   ├── DECISION_LOG.md                # Architecture Decision Records (ADRs)
│   └── IMPLEMENTATION_STATUS.md       # Live 25-phase / 259-step execution tracker
├── backend/                           # Laravel 11+ modular monolith (scaffolded in Phase 04)
├── frontend/                          # Vue 3 + TypeScript SPA (scaffolded in Phase 04)
├── INSTRUCTION_PROMPTS.md             # LOCAL-ONLY (gitignored) — NEVER commit or push
└── design-reference/                  # LOCAL-ONLY (gitignored) — Dashtreme UI reference; NEVER commit
```

**Mandatory Git & Security Policy ([`ADR-005`](DECISION_LOG.md#adr-005--manual-git-commit-governance-and-private-prompttemplate-exclusion)):**
- `INSTRUCTION_PROMPTS.md`, `/design-reference/`, `.env`, and `.env.*` are **local-only gitignored assets** and must never be tracked or pushed.
- Executing agents **never** run `git commit` or `git push` automatically; they present copy-ready commands and wait for human review and manual commit confirmation.
- Never place secrets, API keys, credentials, or personal tokens in any committed file.

---

## 5. Living Documentation Index

### Active Root & Governance Documents
| Document | Purpose |
| :--- | :--- |
| [`README.md`](../README.md) | Repository overview, stack, prerequisites, and local setup |
| [`FINORA_PRODUCT_VISION.md`](../FINORA_PRODUCT_VISION.md) | Vision, personas, progressive disclosure philosophy, and 15 principles |
| [`FINORA_MASTER_MODULES.md`](../FINORA_MASTER_MODULES.md) | Complete specification of all 16 product modules and 12 cross-cutting systems |
| [`FINORA_IMPLEMENTATION_ROADMAP.md`](../FINORA_IMPLEMENTATION_ROADMAP.md) | 25-phase master roadmap and phase completion gates |
| [`FINORA_DEPENDENCY_MAP.md`](../FINORA_DEPENDENCY_MAP.md) | Technical dependency DAG and critical path constraints |
| [`FINORA_TECHNICAL_REQUIREMENTS.md`](../FINORA_TECHNICAL_REQUIREMENTS.md) | Stack, non-functional requirements, security, and performance targets |
| [`FINORA_FINANCIAL_DOMAIN_MODEL.md`](../FINORA_FINANCIAL_DOMAIN_MODEL.md) | Conceptual double-entry ledger, entities, and cross-module invariants |
| [`FINORA_PROJECT_GLOSSARY.md`](../FINORA_PROJECT_GLOSSARY.md) | Canonical domain and technical glossary |
| [`docs/DECISION_LOG.md`](DECISION_LOG.md) | Approved ADRs (`ADR-001`+) and architectural conflict records |
| [`docs/PROGRESSIVE_DISCLOSURE_MATRIX.md`](PROGRESSIVE_DISCLOSURE_MATRIX.md) | 5 primary personas, user journeys, privacy-blur rules & 16-module disclosure matrix |
| [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) | Complete precision, FX, ledger, loan/pawn, net worth, cost-center & temporal immutability rules (Parts 1–5) |
| [`docs/LOCALIZATION_SPEC.md`](LOCALIZATION_SPEC.md) | ISO standards, configurable Financial Year, UTC vs DATE laws, i18n & RTL readiness |
| [`docs/TESTING_STRATEGY.md`](TESTING_STRATEGY.md) | 5-layer test pyramid, MySQL `finora_testing` policy, exact decimal assertions & IDOR checklist |
| [`docs/ARCHITECTURE.md`](ARCHITECTURE.md) | Modular monolith boundaries, 20 domains, backend/frontend architecture & security controls |
| [`docs/DATABASE_SCHEMA.md`](DATABASE_SCHEMA.md) | Normalized MySQL 8.0 InnoDB relational blueprint across all 16 modules (zero floats) |
| [`docs/API_SPECIFICATION.md`](API_SPECIFICATION.md) | Versioned `/api/v1` envelopes, decimal string transport, `Idempotency-Key`, error codes & route map |
| [`docs/DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md) | Dashtreme UI audit, `--fin-*` tokens, 15+1 themes, App Shell & progressive UX patterns |
| [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md) | Live progress tracker, blockers, test status, and next recommended prompt |
| [`CHANGELOG.md`](../CHANGELOG.md) | Unreleased and released change history |

### Planned Living Specifications
- All core Phase 01–03 living governance, financial, architecture, schema, API, and design system specs are now active above.

---

## 6. Mandatory Fresh-Session Reading Order

Every fresh execution session **must** check `git status`, inspect [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md), and read the documents mapped to its task type before editing any file:

| Task Type | Mandatory Reading Order (Read Top-to-Bottom) |
| :--- | :--- |
| **Governance / Requirements** | 1. [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) → 2. [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md) → 3. [`docs/DECISION_LOG.md`](DECISION_LOG.md) → 4. Relevant `FINORA_*.md` baseline doc |
| **Schema / Migrations** | 1. [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) → 2. [`docs/DECISION_LOG.md`](DECISION_LOG.md) → 3. [`docs/DATABASE_SCHEMA.md`](DATABASE_SCHEMA.md) → 4. [`FINORA_FINANCIAL_DOMAIN_MODEL.md`](../FINORA_FINANCIAL_DOMAIN_MODEL.md) → 5. [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) |
| **Backend Service / API** | 1. [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) → 2. [`docs/ARCHITECTURE.md`](ARCHITECTURE.md) → 3. [`docs/API_SPECIFICATION.md`](API_SPECIFICATION.md) → 4. [`docs/DATABASE_SCHEMA.md`](DATABASE_SCHEMA.md) → 5. [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) → 6. [`docs/TESTING_STRATEGY.md`](TESTING_STRATEGY.md) |
| **Financial Calculation** | 1. [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) → 2. [`docs/FINANCIAL_RULES.md`](FINANCIAL_RULES.md) → 3. [`FINORA_FINANCIAL_DOMAIN_MODEL.md`](../FINORA_FINANCIAL_DOMAIN_MODEL.md) → 4. [`FINORA_PROJECT_GLOSSARY.md`](../FINORA_PROJECT_GLOSSARY.md) → 5. [`docs/TESTING_STRATEGY.md`](TESTING_STRATEGY.md) |
| **Frontend UI / UX** | 1. [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) → 2. [`docs/DESIGN_SYSTEM.md`](DESIGN_SYSTEM.md) → 3. [`docs/PROGRESSIVE_DISCLOSURE_MATRIX.md`](PROGRESSIVE_DISCLOSURE_MATRIX.md) → 4. [`docs/API_SPECIFICATION.md`](API_SPECIFICATION.md) → 5. Local `design-reference/dashtreme-master/` (read-only visual reference) |
| **Security / Auth / Ops** | 1. [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) → 2. [`docs/DECISION_LOG.md`](DECISION_LOG.md) → 3. [`FINORA_TECHNICAL_REQUIREMENTS.md`](../FINORA_TECHNICAL_REQUIREMENTS.md) → 4. [`docs/ARCHITECTURE.md`](ARCHITECTURE.md) → 5. [`docs/TESTING_STRATEGY.md`](TESTING_STRATEGY.md) |

---

## 7. Conflict Escalation & Execution Rules

1. **Dependency Verification:** Confirm all declared prerequisite mini-steps are marked `Completed` in [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md) before starting work. If a prerequisite is incomplete, halt and report it.
2. **Conflict Escalation Protocol:** If a future step detects any contradiction between an accepted ADR in [`docs/DECISION_LOG.md`](DECISION_LOG.md), `docs/FINANCIAL_RULES.md`, `docs/DATABASE_SCHEMA.md`, or `docs/ARCHITECTURE.md` and its assigned prompt, **execution must halt immediately**. Do not silently mutate the architecture; append a `Proposed` conflict record to [`docs/DECISION_LOG.md`](DECISION_LOG.md) and escalate to the user for resolution.
3. **Scope Discipline:** Implement only the assigned mini-step scope; reuse existing services/components; update [`docs/IMPLEMENTATION_STATUS.md`](IMPLEMENTATION_STATUS.md) and [`CHANGELOG.md`](../CHANGELOG.md) upon completion.
