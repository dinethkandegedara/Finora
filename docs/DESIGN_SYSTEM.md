# FINORA — UX ARCHITECTURE & DASHTREME-FAITHFUL DESIGN SYSTEM

**Last Updated:** 2026-12-10  
**Current Coverage:** Part 1 (Dashtreme UI Reference Audit & Asset Migration Plan — `FIN-P03-S01`)  
**Governing Context:** [`docs/PROJECT_CONTEXT.md`](PROJECT_CONTEXT.md) | [`ADR-004`](DECISION_LOG.md#adr-004--dashtreme-ui-reference-adaptation-without-legacy-jquery) | [`ADR-016`](DECISION_LOG.md#adr-016--pure-vue-3-dashtreme-adaptation-without-jquery--strict-xsscsp-hygiene)

---

## PART 1 — DASHTREME UI REFERENCE AUDIT & ASSET MIGRATION PLAN (`FIN-P03-S01`)

All files audited from local gitignored `design-reference/dashtreme-master/` (MIT License, Copyright 2020 Codervent — **never committed to Git**; only audited, refactored assets and CSS tokens migrate to `frontend/src/assets/` in Phase 04 `FIN-P04-S07`).

### 1.1 Audited HTML Pages → Finora Vue 3 Archetype Mapping (9 Pages)
| Dashtreme Page | Primary Visual Patterns Extracted | Finora Vue 3 Target Archetype |
| :--- | :--- | :--- |
| `index.html` | 250px `#sidebar-wrapper`, 60px `.topbar-nav`, 260px `.right-sidebar` theme drawer, `.row-group` 4-column KPI strip, dual-chart glass card, recent transactions table | `AppShellLayout.vue` + Executive Dashboard (`DashboardView.vue`) |
| `login.html` | `.card-authentication1` (`24rem` centered glass card), icon-prefixed inputs, remember checkbox, social/secondary links | `AuthLayout.vue` + `LoginView.vue` |
| `register.html` | Centered `.card-authentication1` registration form with terms checkbox | `AuthLayout.vue` + `RegisterView.vue` |
| `reset-password.html` | Compact centered recovery card with primary submit CTA | `AuthLayout.vue` + `ForgotPasswordView.vue` / `ResetPasswordView.vue` |
| `forms.html` | Glassmorphic vertical & horizontal form cards, `.form-control-rounded`, `.icheck-material-white` checkboxes/radios | Financial Form Primitives (`FinInput`, `FinMoneyInput`, `FinSelect`, Transaction/Loan/Asset Drawers) |
| `tables.html` | `.table-responsive`, translucent bordered/striped/hover tables, inline status badges, action menus | `FinDataTable.vue` (Transactions, Accounts, Liabilities, Assets, Reports) |
| `calendar.html` | FullCalendar monthly/weekly/agenda inside glass `.card` container | `FinancialCalendarView.vue` (`@fullcalendar/vue3`) |
| `profile.html` | Two-column profile header + tabbed settings card (`Profile`, `Financial Settings`, `Sessions`, `Security`) | `ProfileSettingsView.vue` & Onboarding Wizard |
| `icons.html` | Reference catalog for `zmdi` (Material Design Iconic), `Simple Line Icons`, `FontAwesome`, `Flag Icons` | Category/Account Icon Picker (`icon_key` tokens) |

### 1.2 Extracted Core Layout Dimensions, Surfaces & Breakpoints (`app-style.css` & `sidebar-menu.css`)
- **Shell Geometry:** `#sidebar-wrapper` = `250px` fixed left; `.topbar-nav .navbar` = `60px` fixed top; `.right-sidebar` = `260px` right slide-out drawer; `.card-authentication1` = `24rem` (`384px`) centered auth card.
- **Glassmorphic Surface Tokens:** Card & sidebar translucent fill `rgba(0, 0, 0, .20)`, subtle border `rgba(255, 255, 255, .125)`, card elevation `0 2px 10px rgba(0, 0, 0, 0.1)`, floating drawer elevation `0 16px 38px -12px rgba(0, 0, 0, .56)`.
- **Responsive Breakpoints:** Desktop `>= 1200px` (`1199px` collapse threshold), Tablet drawer transition `<= 1024px`, Mobile stacked grids `<= 575px`, Compact phone topbar `<= 480px` (down to `360px` viewport).

### 1.3 Keep / Refactor to Vue 3 / Discard Inventory
| Template Directory / File | Disposition | Pure Vue 3 / TypeScript Replacement & Security Rationale |
| :--- | :---: | :--- |
| `License.txt` | **Keep (Attribution)** | Preserve MIT license notice for Codervent Dashtreme in `frontend/THIRD_PARTY_LICENSES.md` |
| `assets/images/bg-themes/1.png`–`6.png` | **Keep (Copy P04)** | Copy 6 Gaussian textures to `frontend/src/assets/bg-themes/` |
| `assets/fonts/` (`Material-Design-Iconic`, `Simple-Line-Icons`, `fontawesome`) | **Keep (Selective)** | Retain only `.woff2`/`.woff` icon subsets used by Finora (`zmdi`, `Simple-Line-Icons`, `FontAwesome`); drop legacy `.eot`/`.svg` bloat |
| `assets/flags/` | **Keep (Selective)** | Retain SVG flags for supported `BCP-47` locales in Phase 23 |
| `assets/css/app-style.css`, `sidebar-menu.css`, `icons.css` | **Refactor to Vue** | Extract clean `--fin-*` tokens, 15+1 theme classes, and Tailwind-compatible utility layers |
| `assets/js/app-script.js`, `sidebar-menu.js`, `index.js` | **Refactor to Vue** | Replace with `useUiStore`, `useScrollAwareTopbar`, `useTheme`, and Vue Router active-link reactivity |
| `assets/js/jquery.min.js`, `bootstrap*.js`, `popper.min.js`, `pace.min.js` | **Discard (CVE Risk)** | Eliminates unmaintained jQuery/Bootstrap 4 DOM-mutation & CVE surfaces |
| `assets/plugins/Chart.js` (v2), `fullcalendar` (jQuery), `simplebar`, `sparkline`, `easy-pie-chart` | **Discard (CVE Risk)** | Replace with `vue-chartjs` + Chart.js v4, `@fullcalendar/vue3`, and native CSS scrollbars |
| External placeholders (`via.placeholder.com`, Pexels `.bg-signin2`) | **Discard** | Replace with self-hosted Finora SVG initials avatars & CSS-generated gradients (zero broken external image calls) |

### 1.4 Dashtreme Class → Finora Vue 3 Component Mapping
| Dashtreme Class | Finora Vue 3 Equivalent |
| :--- | :--- |
| `bg-theme bg-theme1`..`bg-theme15` | `useUiStore().theme` bound to `<body>` (`theme1`–`theme15` + `theme-light`) |
| `.card` / `.card-header` / `.card-body` | `<FinCard :title :subtitle>` with `#actions`, default, and `#footer` slots |
| `.row-group` KPI strip | `<FinKpiStrip :items="kpis" />` with tabular-numeral `FinMoneyDisplay` |
| `.icheck-material-white` | `<FinCheckbox>` & `<FinRadio>` accessible custom controls |
| `.table-responsive` | `<FinDataTable :columns :rows :loading :empty-state />` |
| `.chart-container-1`..`14` | `<FinChartCard :height>` wrapping responsive `vue-chartjs` canvas |
