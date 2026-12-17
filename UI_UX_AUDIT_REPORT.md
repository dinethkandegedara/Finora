# Finora — Baseline UI/UX Audit Report (Pre-Phase 26)

> **Status:** Pre-Phase 26 Baseline Inspection  
> **Scope:** All 20 Frontend Modules (`frontend/src/modules/`), 31 Shared `Fin*` UI Primitives (`frontend/src/components/ui/`), Layouts (`AppShell`, `AppSidebar`, `AppTopbar`), and Design System Tokens (`docs/DESIGN_SYSTEM.md`).  
> **Execution Plan:** Addressed sequentially by Phase 26 prompts `P26-01` through `P26-13` in `POST_DEVELOPMENT_IMPROVEMENTS.md`.

---

## 1. Executive Summary

Finora has completed Phases 01–25 using **Vue 3.5 + TypeScript 5.8 + Tailwind CSS 3.4 + Pinia 3 + Dashtreme glassmorphic styling**. Core financial workflows are functional, backed by 64 Vitest unit specs and 122 Laravel Pest suites. However, rapid delivery across 20 modules introduced visual drift, form alignment issues, bloated filter bars, viewport-overflowing calendar layouts, and inconsistent adoption of `Fin*` primitives in newer Phase 19–22 screens.

**Financial Integrity Guarantee:** Every Phase 26 remediation is strictly presentational/ergonomic. Zero authoritative financial calculations, double-entry ledger rules, or API contracts may be altered.

---

## 2. Discovered UI/UX Findings Inventory

| ID | Severity | Area | Finding (Observed in Codebase) | Target Prompt |
| :--- | :--- | :--- | :--- | :--- |
| **UI-01** | High | Form Layouts | `FinInput.vue`, `FinSelect.vue`, and `FinMoneyInput.vue` stack uppercase labels vertically without a shared `FinFormGrid` / `FinFormField` alignment contract. Multi-word labels in 3–4 column grids wrap onto 2–3 lines, pushing adjacent inputs out of horizontal alignment. | `P26-02`, `P26-03` |
| **UI-02** | High | Selection Controls | `DocumentsVaultView.vue` uses raw `<input type="checkbox" class="fin-checkbox">` instead of `FinCheckbox.vue`. No shared `FinRadioGroup.vue` or `FinToggle.vue` exists, causing inconsistent selection patterns across settings, budgets, and automation rules. | `P26-04` |
| **UI-03** | High | Filter Toolbars | `TransactionsView.vue`, `DocumentsVaultView.vue`, `ExpensesView.vue`, and `IncomeHubView.vue` render always-expanded multi-row filter cards consuming 25–35% of viewport height above the fold, with no active-filter chips or unified "Clear All" action. | `P26-05` |
| **UI-04** | High | Calendar Sizing | `FinFinancialCalendar.vue` sets `height: 'auto'` with no `dayMaxEvents` cap or responsive height container, causing dense months to stretch past multiple viewports and requiring excessive scrolling. Additionally, `frontend/package.json` still lists unused `@fullcalendar/*` v6 packages alongside `@fullcalendar/vue3` v7.1.5. | `P26-06` |
| **UI-05** | Medium | Tables & Data Views | Newer views (`DocumentsVaultView.vue`, `ReportsCenterView.vue`, `NotificationsCenterView.vue`, `AutomationStudioView.vue`) use ad-hoc `<table>`/`<ul>` markup instead of `FinDataTable.vue`, lacking consistent sorting, pagination, mobile card collapse, and `tabular-nums` alignment. | `P26-07` |
| **UI-06** | Medium | Dashboard Hierarchy | `DashboardView.vue` lacks visual chart parity with the Dashtreme reference (12-month cash-flow bar/line chart, expense doughnut breakdown, upcoming bills widget, and compact mobile KPI stacking). | `P26-08` |
| **UI-07** | Medium | Design Token Drift | Newer Phase 19–23 views mix raw Tailwind opacity classes (`bg-white/5`, `text-white/60`, `border-white/10`) with CSS tokens (`--fin-bg-surface`, `--fin-text-primary`), which degrades readability in High-Contrast Light Mode. | `P26-09` |
| **UI-08** | Medium | Modals & Drawers | Action footers, spacing, and close-button focus rings vary slightly across `FinModal`, `FinDrawer`, and inline forms (`AutomationStudioView`, `DocumentsVaultView`). | `P26-09`, `P26-11` |
| **UI-09** | High | Accessibility (WCAG AA) | Modal/drawer focus trapping, `aria-live` announcements for async filter updates, keyboard navigation in icon/color pickers, and color-contrast ratios in Light Mode + translucent glass themes need systematic auditing. | `P26-10` |
| **UI-10** | Medium | Responsive Breakpoints | On 360px–768px viewports, multi-column header action strips, wide tables, and filter grids can wrap awkwardly or trigger horizontal overflow. | `P26-10` |
| **UI-11** | Low | Interaction States | Loading skeletons, empty states, disabled button states, and destructive confirmation copy vary in density and tone across modules. | `P26-11` |
| **UI-12** | Low | ESLint Warnings | `BudgetsView.vue` and `BudgetAllocationWorksheetTab.vue` currently carry 23 `vue/max-attributes-per-line` ESLint warnings that should be cleaned to zero warnings. | `P26-12` |

---

## 3. Audit Methodology for `P26-01`

When executing `P26-01`, the engineer must expand this baseline report by inspecting all 20 frontend modules at **Desktop (1440×900)**, **Laptop (1366×768)**, **Tablet (768×1024)**, and **Mobile (390×844)** in both **Dark Glass** and **High-Contrast Light** themes, recording any additional screen-specific defects before code remediation begins in `P26-02`.
