# FINORA — UX ARCHITECTURE & DASHTREME-FAITHFUL DESIGN SYSTEM

**Last Updated:** 2026-12-10  
**Current Coverage:** Part 1 (`FIN-P03-S01`) – Part 9 (`WCAG 2.1 AA` Accessibility — `FIN-P03-S09`)  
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

---

## PART 2 — DESIGN TOKENS, TYPOGRAPHY & 15+1 THEME SYSTEM (`FIN-P03-S02`)

### 2.1 Semantic `--fin-*` CSS Custom Properties (`WCAG 2.1 AA >= 4.5:1`)
Every financial status pairs color with an explicit sign (`+`/`-`), icon, or text badge—never color-only signaling:

| Token | Dashtreme Dark Glass (`theme1`–`theme15`) | High-Contrast Light Mode (`theme-light`) | Usage |
| :--- | :--- | :--- | :--- |
| `--fin-bg-surface` | Theme texture / gradient on `<body>` | `#f4f6f9` | Application root canvas |
| `--fin-bg-card` | `rgba(0, 0, 0, 0.24)` | `#ffffff` | Primary cards, sidebar, drawers |
| `--fin-bg-card-hover` | `rgba(255, 255, 255, 0.08)` | `#f8fafc` | Table row & interactive card hover |
| `--fin-border-subtle` | `rgba(255, 255, 255, 0.14)` | `#e2e8f0` | Card dividers, table hairlines, inputs |
| `--fin-text-primary` | `#ffffff` (contrast `> 10:1` over dark glass) | `#0f172a` (`15.4:1` on `#ffffff`) | Primary headings, balances, KPI totals |
| `--fin-text-secondary` | `rgba(255, 255, 255, 0.85)` (`>= 7:1`) | `#334155` (`9.9:1` on `#ffffff`) | Body copy, labels, table cells |
| `--fin-text-muted` | `rgba(255, 255, 255, 0.68)` (`>= 4.6:1`) | `#64748b` (`4.7:1` on `#ffffff`) | Timestamps, secondary metadata |
| `--fin-income` | `#4ade80` (paired with `+` / up arrow) | `#15803d` (`5.1:1`) | Positive inflows, gains, savings progress |
| `--fin-expense` | `#fda4af` (paired with `-` / down arrow) | `#be123c` (`6.1:1`) | Outflows, realized losses |
| `--fin-transfer` | `#7dd3fc` (paired with `↔` icon) | `#0369a1` (`5.9:1`) | Account-to-account transfers (neutral) |
| `--fin-warning` | `#fde047` (paired with `⚠` icon) | `#b45309` (`5.0:1`) | 80% budget alert, stale FX, sandbox banner |
| `--fin-danger` | `#fca5a5` (paired with `!` badge) | `#b91c1c` (`6.4:1`) | Overdue bills, pawn maturity critical, validation errors |
| `--fin-gold-accent` | `#fcd34d` (paired with gold/pawn badge) | `#a16207` (`4.9:1`) | Gold assets & Gold Pawn pledges |
| `--fin-focus-ring` | `0 0 0 3px rgba(125, 211, 252, 0.65)` | `0 0 0 3px rgba(37, 99, 235, 0.45)` | Visible WCAG keyboard focus indicator |

### 2.2 Canonical 15+1 Theme Catalog (`user_settings.theme`)
- **Gaussian Texture Themes (6):** `bg-theme1` (`1.png`), `bg-theme2` (`2.png`), `bg-theme3` (`3.png`), `bg-theme4` (`4.png`), `bg-theme5` (`5.png`), `bg-theme6` (`6.png`) — self-hosted under `frontend/src/assets/bg-themes/`.
- **Gradient Themes (9, verbatim from `app-style.css`):**
  - `bg-theme7`: `linear-gradient(45deg, #0c675e, #069e90)`
  - `bg-theme8`: `linear-gradient(567deg, rgba(165,42,4,.89), rgba(113,102,8,.89), rgba(13,95,16,.93), rgba(4,79,88,.94), rgba(19,56,86,.9), rgba(24,32,78,.94), rgba(100,8,115,.95))`
  - `bg-theme9`: `linear-gradient(45deg, #29323c, #485563)`
  - `bg-theme10`: `linear-gradient(45deg, #795548, #945c48)`
  - `bg-theme11`: `linear-gradient(45deg, #1565C0, #1E88E5)`
  - `bg-theme12`: `linear-gradient(45deg, #65379b, #886aea)`
  - `bg-theme13`: `linear-gradient(180deg, #ff5447, #f1076f)`
  - `bg-theme14`: `linear-gradient(180deg, #08a50e, #69bb03)`
  - `bg-theme15`: `linear-gradient(45deg, #6a11cb, #2575fc)`
- **High-Contrast Light Financial Mode (1):** `bg-theme-light` (`#f4f6f9` canvas, `#ffffff` cards, `#0f172a` ink) for daytime readability and print clarity.

### 2.3 Typography, Tabular Numerals & Privacy-Friendly Font Hosting
- **Font Family:** Self-hosted `@fontsource/roboto` (`400`, `500`, `700`) bundled via Vite so Finora operates completely offline/intranet without leaking user visits to third-party font CDNs.
- **Scale:** Base body `15px` (`0.9375rem`), `letter-spacing: 0.5px`, `line-height: 1.5`; headings `h1` (`28px/700`), `h2` (`22px/700`), `h3` (`18px/500`), `h4` (`16px/500`), `h5` (`14px/500`), `h6` (`12px/700 uppercase`).
- **Mandatory Tabular Numerals:** Every currency value, KPI counter, table balance, and rate applies `font-variant-numeric: tabular-nums; font-feature-settings: "tnum" 1;` with `text-end` alignment so decimals align vertically.

### 2.4 Spacing, Radii, Elevation, Z-Index & Tailwind Coexistence
- **Spacing Scale:** `4px` base unit (`4`, `8`, `12`, `16`, `20`, `24`, `32`, `48px`); standard card padding `20px` (`1.25rem`).
- **Border Radii:** Cards `0.25rem` (`4px`), inputs/buttons `0.375rem` (`6px`), badges/pills `9999px`.
- **Z-Index Layers:** Base `0`, Sticky Header/Topbar `100`, Sidebar `200`, Mobile Overlay Backdrop `300`, Slide-Over Drawer (`ThemeSwitcher` / `TransactionDrawer`) `400`, Modal/Confirm Dialog `500`, Toast Notifications `600`, Popover/Tooltip `700`.
- **Tailwind CSS Coexistence:** Define `--fin-*` tokens and theme classes inside `@layer base` and glass card primitives inside `@layer components` so Tailwind utilities compose cleanly without stripping Dashtreme glass surfaces or icon font glyphs.

---

## PART 3 — RESPONSIVE APP SHELL, NAVIGATION & COMPONENT CONTRACTS (`FIN-P03-S03`)

### 3.1 Grouped Sidebar Information Architecture (All 16 Modules in ≤ 2 Clicks)
Fixed `250px` left `#sidebar-wrapper` on desktop (`> 1024px`, collapsible via topbar toggle), transitioning to a slide-over drawer with `.overlay` backdrop on `<= 1024px` using native CSS thin scrollbars (zero jQuery SimpleBar):

| Group | Navigation Items | Modules Covered | `essential` Mode Behavior |
| :--- | :--- | :--- | :--- |
| **Core** | Dashboard, Accounts, Transactions, Calendar | `M02`, `M03`, `M10` | Always expanded |
| **Cash Flow & Control** | Income, Expenses & Subscriptions, Budgets, Goals | `M05`, `M06`, `M07`, `M11` | Budgets & Goals visible; Income/Expenses under "More Tools" unless data exists |
| **Wealth & Debt** | Liabilities & Gold Pawn, Assets & Net Worth, Cash-Flow & What-If Planner | `M08`, `M09`, `M12` | Collapsed under "More Tools" (auto-pinned if active debt/asset exists) |
| **Work & Records** | Income Activities & Vehicles, Reports & Analytics, Document Vault | `M13`, `M14`, `M15` | Reports visible; Activities/Vault auto-pinned if active data exists |
| **Intelligence & System** | Automation & Rules, AI Assistant, Categories & Tags, Import/Export & Settings | `M01`, `M04`, `M16`, `Sys B/C` | Categories & Settings always visible; Automation/AI under "More Tools" |

### 3.2 Scroll-Aware Topbar (`.topbar-nav`), Theme Switcher & Logout Security
- **Fixed `60px` Topbar:** Transparent glass at top of page, transitioning smoothly to solid dark glass (`rgba(0,0,0,0.82)` or `#ffffff` with shadow in `bg-theme-light`) when `window.scrollY > 60`.
- **Topbar Controls (Left → Right):**
  1. Sidebar Toggle button (`aria-expanded`, `aria-controls="sidebar-wrapper"`).
  2. Global Command Search (`Ctrl+K` / `⌘K` searching transactions, accounts, documents, and modules).
  3. Primary Quick-Add **`+ Transaction`** CTA button (opens `TransactionDrawer`).
  4. **Privacy Balance Blur** toggle (`Alt+Shift+H` eye icon) — immediately masks all `FinMoneyDisplay` values across the app (`••••••`) via `useUiStore().togglePrivacyBlur()` without mutating backend data.
  5. Notification Bell dropdown with live unread count badge.
  6. Language Flag selector (`BCP-47` switcher).
  7. User Avatar dropdown (`Profile`, `Financial Settings`, `Sessions`, **`Logout`**).
- **Secure Logout Flow:** Clicking **Logout** invokes `POST /api/v1/auth/logout`, resets **all** Pinia stores (`$reset()`) so sensitive financial figures are purged from client memory, and redirects to `/login`.
- **Right Theme Switcher Drawer (`.right-sidebar`, `260px`):** Displays 6 Gaussian Textures (`bg-theme1`–`6`), 9 Gradients (`bg-theme7`–`15`), and High-Contrast Light Mode (`bg-theme-light`), persisted immediately to `localStorage` and synced to `/api/v1/settings`.
- **`BackToTopButton`:** Floating corner button fading in when `window.scrollY > 300`, performing smooth scroll to top.

### 3.3 Responsive Breakpoint Matrix (Zero Overflow Down to `360px`)
| Viewport | Sidebar | Topbar Layout | Main Content Grid |
| :--- | :--- | :--- | :--- |
| **Desktop (`>= 1200px`)** | Fixed `250px` left (`collapsible`) | Full search input, `+ Transaction` label + icon, all utility icons | 4-col `.row-group` KPI strip, 12-col grid |
| **Tablet (`<= 1024px`)** | Hidden off-canvas; slide-over drawer + `.overlay` | Compact search input, `+ Add` button, utility icons | 2-col KPI strip, 2-col forms |
| **Mobile (`<= 575px`)** | Full-height slide-over drawer (`260px`) | Search icon button (opens modal), `+` icon CTA, Blur + Bell + Avatar | 1-col stacked KPI cards, horizontal scroll tables |
| **Compact Phone (`<= 480px` / `360px`)** | Full-height slide-over drawer | Language flag moves into Avatar menu; zero clipping on 360px width | `12px` outer gutter, stacked action bars |

### 3.4 Shell Vue 3 Component Contracts
| Component | Key Props | Emits / Slots |
| :--- | :--- | :--- |
| `AppShell.vue` | `pageTitle?: string`, `sandboxBanner?: boolean` | Slots: `default`, `#header-actions` |
| `AppSidebar.vue` | `collapsed: boolean`, `mobileOpen: boolean`, `experienceMode` | Emits: `close-mobile`; auto-highlights active Vue Router route & submenu |
| `AppTopbar.vue` | `scrolled: boolean`, `unreadCount: number` | Emits: `toggle-sidebar`, `open-quick-add`, `open-search` |
| `ThemeSwitcherDrawer.vue` | `open: boolean`, `activeTheme: ThemeId` | Emits: `update:open`, `select-theme(themeId)` |
| `AuthLayout.vue` | `title: string`, `subtitle?: string` | Centered `.card-authentication1` (`24rem`), default form slot + `#footer` |

---

## PART 4 — PROGRESSIVE DISCLOSURE UX PATTERNS (`FIN-P03-S04`)

Translates [`docs/PROGRESSIVE_DISCLOSURE_MATRIX.md`](PROGRESSIVE_DISCLOSURE_MATRIX.md) into concrete, non-destructive Vue 3 component patterns.

### 4.1 `FinProgressiveSection.vue` & `useExperienceMode()` Contract
- **Composable (`useExperienceMode`):** Exposes `mode` (`'essential' | 'balanced' | 'advanced'`), `isAtLeast(tier)`, `hasModuleData(moduleKey)` (Data-Presence Visibility Rule), and `setMode(tier)` (syncs via `/api/v1/financial-profile`).
- **Component (`FinProgressiveSection.vue`):**
  - **Props:** `sectionKey: string`, `label: string` (e.g., `"Advanced Accounting & FX Details"`), `minTier?: 'balanced' | 'advanced'` (default `'advanced'`), `hasPopulatedData?: boolean`, `rememberPreference?: boolean` (default `true`).
  - **Slots:** `default` (collapsible body), `#summary-badge` (optional pill showing e.g. `"3 splits"` or `"FX: 301.25"` when collapsed).
  - **Auto-Expand-on-Populated-Data Law:** When editing an existing record with `hasPopulatedData === true`, `FinProgressiveSection` MUST initialize expanded regardless of `experience_mode` so no user data is ever hidden during edits.
  - **Zero Silent Field Drop:** Collapsing a section visually hides optional inputs only; it NEVER strips populated form values or bypasses backend Laravel `FormRequest` validation.

### 4.2 Dual-Mode Entry Patterns Across High-Frequency & Complex Workflows
| Workflow | `essential` Default Surface | Expanded `balanced` / `advanced` Drawer Section |
| :--- | :--- | :--- |
| **1. Transactions** | 4-field quick entry (`Amount`, `Account`, `Category`, `Date` + optional Note) | Multi-category Split Balancer, Multi-Currency FX Override, Shared Expense Reimbursement Split, Cost-Center/Vehicle Attribution, Receipt Upload |
| **2. Income** | Simple Net Received (`Amount`, `Account`, `Source`, `Date`) | Gross-to-Net Payslip Breakdown (`Gross Amount` − itemized Tax/Pension/Insurance/Platform `Deductions` = `Net`) |
| **3. Budgets** | Monthly Category Limits with progress bars | Zero-Based / Virtual Envelope allocations, Percentage splits, Period-End Rollover rules |
| **4. Loans & Gold Pawn** | Simple Borrowed/Lent amount, rate & due date | 9-Convention Interest Engine selector (`day_count_basis`, prepayment mode, EAR preview) & Gold Pawn Itemized Weight/Karat/Ticket panel |
| **5. Assets** | Asset Name, Class & Current Value | Immutable Acquisition Cost/Date, Depreciation (`straight_line`/`declining_balance` + Salvage Floor), Ownership %, Valuation History |
| **6. Gig & Vehicle Activities** | Fast Shift / Daily / Weekly Summary (never forces per-ride logging) | Optional Odometer/Fuel logs, Vehicle Parts Maintenance intervals (`oil`, `tyres`, `chain/sprockets`, `brakes`), Maintenance Reserve/km |
| **7. What-If Scenario Studio** | Guided single-variable affordability check | Multi-adjustment Scenario Comparator with persistent high-visibility banner: **`SANDBOX MODE — Changes here never affect real balances`** |

### 4.3 Contextual Financial Help Popovers (`FinHelpPopover.vue`)
- Renders an accessible `?` icon button (`aria-label`, keyboard `Escape` dismissible) displaying plain-English 1-sentence explanations from **static localized `vue-i18n` strings** (strictly zero `v-html` / raw HTML):
  - **Reducing Balance vs. Flat Rate:** *"Reducing balance charges interest only on what you still owe; flat rate charges interest on your original loan amount for the entire term."*
  - **Liquid Net Worth:** *"Your immediately accessible cash and marketable investments minus short-term debts, excluding illiquid property, vehicles, and pledged gold."*
  - **Unallocated Funds:** *"Available liquid cash in budgetable accounts that has not yet been earmarked to budget envelopes or savings goals."*
  - **Maintenance Reserve:** *"An estimated cost-per-kilometre allowance set aside for upcoming tyre, oil, brake, and servicing replacements."*
  - **Effective Annual Rate (EAR):** *"The true yearly cost of a loan after accounting for compounding or flat-rate repayment timing."*

---

## PART 5 — REUSABLE FINANCIAL FORM CONTROLS (`FIN-P03-S05`)

Styled faithfully to Dashtreme `forms.html` while eliminating `<input type="number">` float bugs, mobile keyboard issues, and accidental mouse-wheel increments.

### 5.1 Universal Form Field Contracts & Security Attributes
- **Validation & `422` Mapping:** Every form control accepts `error?: string` (mapped directly from Laravel `422` validation bags), sets `aria-invalid="true"` + `aria-describedby`, and renders an accessible inline error message below the input.
- **Double-Click Prevention:** Submit buttons accept `loading: boolean`, lock `disabled` with an inline spinner while requests are in flight (paired with backend `Idempotency-Key`).
- **Security `autocomplete` Policy:** Explicitly bind `autocomplete="current-password"`, `"new-password"`, `"one-time-code"` (2FA), and `"off"` on sensitive financial reference/ticket/amount fields.

### 5.2 Financial Form Control Library (TypeScript Prop/Emit Contracts)

| Component | Key Props & Emits | Behavioral & Precision Rules |
| :--- | :--- | :--- |
| **`FinInput` / `FinTextarea`** | `modelValue: string`, `label`, `type`, `autocomplete?`, `error?`, `disabled?` | Supports Dashtreme `.form-control-rounded` & prefix/suffix icon slots |
| **`FinSelect`** | `modelValue: string \| number \| null`, `options: SelectOption[]`, `searchable?: boolean`, `error?` | Keyboard-navigable dropdown with empty-search feedback |
| **`FinCheckbox` / `FinRadio`** | `modelValue: boolean \| string`, `label`, `variant?: 'white' \| 'primary' \| 'success'` | Recreates Dashtreme `.icheck-material-white` / `primary` / `success` cleanly without jQuery |
| **`FinMoneyInput`** | `modelValue: DecimalString`, `currencyCode: string`, `decimalDigits: 0 \| 2 \| 3 \| 4`, `allowNegative?: boolean`, `error?` | `type="text" inputmode="decimal"`; emits exact `DecimalString` (never JS `number`); dynamic currency prefix/suffix badge; paste sanitizer strips currency symbols & commas (`"LKR 12,500.50"` → `"12500.50"`); zero wheel increments; rejects `"1e5"`, `"--5"`, `"abc"` |
| **`FinCurrencySelect`** | `modelValue: string`, `currencies: CurrencyDto[]`, `error?` | Instant search by `ISO-4217` code, currency name, or symbol |
| **`FinSplitBalancer`** | `targetTotal: DecimalString`, `rows: SplitRow[]`, `currencyCode`, `decimalDigits` | Multi-row editor (Splits, Shared Expenses, Payslip Deductions, Budget Allocations) showing live `Target Total`, `Allocated Sum`, `Remaining Unallocated` badge + one-click **"Assign Remainder"** button |
| **`FinDatePicker`** | `modelValue: string` (`YYYY-MM-DD`), `min?`, `max?`, `error?` | Pure `YYYY-MM-DD` string emission—**never** calls `Date.toISOString()` so users in `UTC+05:30` or `UTC-08:00` never suffer ±1 day shifts |
| **`FinRecurrencePicker`** | `modelValue: RecurrenceRuleDto`, `error?` | Visual cadence builder (daily/weekly/biweekly/monthly/quarterly/annual/custom N-interval + weekend shift rule) |

### 5.3 Mandatory Vitest Unit Scenarios (Enforced in Phase 04/06/09)
1. `FinMoneyInput` pasting `"LKR 12,500.50"` sanitizes cleanly to `"12500.50"`.
2. `FinMoneyInput` with `JPY` (`decimalDigits: 0`) blocks decimal point entry and emits integer string `"2369"`.
3. `FinMoneyInput` rejects `"1e4"`, `"--5"`, and `"abc"` without mutating to invalid numeric strings.
4. `FinSplitBalancer` updates live `Remaining Unallocated` badge accurately and **"Assign Remainder"** closes any exact minor-unit delta (`"0.00"` remaining).

---

## PART 6 — DATA DISPLAY PRIMITIVES (`FIN-P03-S06`)

Preserves Dashtreme's glassmorphic card, `.row-group` metric strip, and responsive table aesthetics across Transactions, Accounts, Amortization Schedules, Asset Holdings, and Vehicle Services.

### 6.1 Primitive Component Contracts (TypeScript Props & Slots)
| Component | Key Props | Slots / Behavior |
| :--- | :--- | :--- |
| **`FinCard`** | `title?: string`, `subtitle?: string`, `noPadding?: boolean` | `#actions` (Dashtreme `.card-action` slot), `default`, `#footer`; adapts `--fin-bg-card` across dark glass & `theme-light` |
| **`FinMetricStrip`** | `items: MetricStripItem[]` (`label`, `amount`, `currencyCode`, `icon`, `progressPct?`, `deltaPct?`, `tone?`) | 4-col responsive Dashtreme `.row-group` KPI strip (2-col tablet, 1-col mobile) with `3px` progress bar & delta badge |
| **`FinDataTable`** | `columns: TableColumn[]`, `rows: T[]`, `loading: boolean`, `selectable?: boolean`, `stickyHeader?: boolean`, `mobileMode?: 'scroll' \| 'cards'`, `pagination?: PaginationMeta` | Sortable headers, multi-select checkboxes, right-aligned `tabular-nums` numeric columns, inline row `#actions` menu, server-side pagination bar; `< 768px` switches to sticky-first-column horizontal scroll or stacked card rows |
| **`FinMoneyDisplay`** | `amount: DecimalString`, `currencyCode: string`, `decimalDigits: number`, `baseAmount?: DecimalString`, `baseCurrencyCode?: string`, `tone?: 'auto' \| 'income' \| 'expense' \| 'neutral'` | Formats exact server `DecimalString` without `parseFloat()` truncation; renders native + muted base-currency subtitle when foreign; integrates `useUiStore().privacyBlurEnabled` (`••••••`) |
| **`FinBadge`** | `label: string`, `tone: 'neutral' \| 'income' \| 'expense' \| 'warning' \| 'danger' \| 'gold'`, `icon?: string` | Pill status indicator pairing color with text/icon |
| **`FinProgressBar`** | `valuePct: number`, `heightPx?: number` (default `6`), `showOverflow?: boolean` | Normal (`< 80%`), Caution (`80%–99%`, `--fin-warning`), Overspent (`>= 100%`, `--fin-danger` overflow bar + badge) |
| **`FinTabs` / `FinAccordion`** | `modelValue: string`, `items: TabItem[]` | Keyboard-navigable tabs & collapsible panels (`Profile`, `Reports`, `Liabilities/Gold Pawn`) |

### 6.2 Security & Alignment Invariants
- **Zero `v-html` in Tables:** Every cell renders exclusively via Vue text interpolation (`{{ }}`) or typed cell slots, preventing stored XSS from imported CSV descriptions or payee names.
- **Vertical Decimal Alignment:** All monetary, quantity, rate, and percentage columns apply `text-end font-tabular` (`font-variant-numeric: tabular-nums`) so decimal points align cleanly down every table.

---

## PART 7 — CHARTING (`Chart.js v4`) & FINANCIAL CALENDAR (`@fullcalendar/vue3`) (`FIN-P03-S07`)

Charts are disciplined visual summaries of authoritative backend series—never derive totals from canvas pixels or rounded ticks, and never clutter every screen with decorative charts.

### 7.1 `Chart.js v4` (`vue-chartjs`) Wrapper Contracts & Presets
| Wrapper Component | Primary Finora Use Cases | Visual & Accessibility Rules |
| :--- | :--- | :--- |
| **`FinLineChart.vue`** | Cash-Flow Runway (with horizontal **Safety Margin** dashed reference line), Net Worth vs. Liquid Net Worth trend | Smooth subtle fill (`0.12` alpha), crisp point hover, `aria-label` summary + collapsible tabular data toggle |
| **`FinBarChart.vue`** | Monthly Income vs. Expense, MoM/YoY Comparisons, Budget Planned vs. Actual | Grouped or stacked bars, rounded top corners (`4px`), locale-formatted currency tooltips |
| **`FinDoughnutChart.vue`** | Expense Category Distribution, Asset Class Allocation | **Strict Top-6 + "Other" Cap:** Slices beyond the top 6 aggregate into `"Other"` to prevent unreadable rainbow charts |

### 7.2 Theme-Reactive Palettes, Privacy Blur & Security
- **Grid & Axis Contrast:** Dark glass themes use `rgba(255, 255, 255, 0.08)` grid lines & `rgba(255, 255, 255, 0.80)` tick labels; `bg-theme-light` uses `#e2e8f0` grid lines & `#334155` tick labels.
- **Colorblind-Safe Series Palette:** Distinct luminance/hue sequence (`#38bdf8`, `#4ade80`, `#fbbf24`, `#f472b6`, `#a78bfa`, `#fb923c`, `#94a3b8` Other).
- **Zero-Data & Privacy Blur:** Empty series render `<FinEmptyState>` instead of a blank `<canvas>`. When `privacyBlurEnabled` is active, axis currency ticks and hover tooltips mask figures as `••••••`.
- **XSS Defense:** Disable raw HTML external tooltips in Chart.js; render all category/series labels as plain escaped text.

### 7.3 Financial Calendar (`FinFinancialCalendar.vue` via `@fullcalendar/vue3`)
- Recreates Dashtreme `calendar.html` inside `<FinCard>` supporting **Month**, **Week**, and **List/Agenda** views.
- **Mobile Auto-Switch:** Automatically defaults to **List/Agenda** view below `640px` viewport while preserving manual view switcher buttons.
- **Color + Icon Event Chips (Escaped Plain Text):**
  - Income (`--fin-income` + arrow-up), Recurring Bills (`--fin-expense` + receipt), Loan Installments (`--fin-transfer` + bank), **Gold Pawn Maturities** (`--fin-gold-accent` + gem/shield), Document Expirations (`--fin-warning` + document).

---

## PART 8 — INTERACTION STATES, FEEDBACK & DESTRUCTIVE CONFIRMATIONS (`FIN-P03-S08`)

Every view across Phases 05–23 MUST implement all 5 non-happy-path and confirmation primitives uniformly; **silent API failures are strictly prohibited**.

### 8.1 Interaction-State Component Contracts (TypeScript Interfaces)
| Component / Composable | Key Props / API | Behavioral & Security Rules |
| :--- | :--- | :--- |
| **`FinSkeleton`** | `variant: 'card' \| 'kpi-strip' \| 'table-rows' \| 'text'`, `rows?: number` | Subtle shimmer placeholders matching card/table geometry; zero blocking full-screen `pace.js` spinners after initial boot |
| **`FinEmptyState`** | `variant: 'first-time' \| 'filtered' \| 'completed-queue'`, `icon`, `title`, `description`, `actionLabel?` | Distinct variants: (a) First-Time CTA (*"Add your first cash or bank account"*), (b) Filtered (*"Reset Filters"*), (c) Completed Queue (*"All caught up — No overdue bills"*) |
| **`FinErrorBanner`** | `message: string`, `requestId?: string`, `retryable?: boolean`, `@retry` | Surfaces sanitized user-facing error + `X-Request-Id` reference code (**never** raw SQL or stack traces); includes safe **"Retry"** button for failed reads; handles `422` summary & `409` conflict recovery |
| **`FinToastStack` / `useToast()`** | `toast.{success,info,warning,error}(msg, opts?)` | Non-intrusive top-right glass toasts with auto-dismiss (`4s`–`6s`), pause-on-hover, and manual close |
| **`FinConfirmDialog`** | `open: boolean`, `tier: 'standard' \| 'high-risk'`, `title`, `impactSummary: string`, `confirmPhrase?`, `loading: boolean` | **Standard Tier:** Archive account, void transaction, delete schedule. **High-Risk Tier:** Data reset/purge requiring exact typed `confirmPhrase` before enabling confirm button |

### 8.2 Plain-Language Financial Impact Confirmation Law
Every destructive confirmation dialog involving money MUST populate `impactSummary` with the exact downstream accounting effect in plain language—for example:
> *"Voiding this expense will post a reversal journal entry and restore LKR 4,500.00 to HNB Savings."*

---

## PART 9 — `WCAG 2.1 AA` ACCESSIBILITY, KEYBOARD & SCREEN-READER STANDARD (`FIN-P03-S09`)

Accessibility is a non-negotiable acceptance criterion across Phases 04–24 (`Cross-Cutting System I`).

### 9.1 Remediation of Legacy Dashtreme Accessibility Defects
1. **Focus Ring Restoration:** Dashtreme's `:focus { outline: 0 !important }` is **strictly removed**. All interactive elements (`button`, `a`, `input`, `select`, `textarea`, `[tabindex]`) display `:focus-visible { outline: none; box-shadow: var(--fin-focus-ring); }`.
2. **Bright-Gradient Contrast Scrim:** On vibrant gradient themes (`bg-theme13`, `bg-theme14`, `bg-theme15`), card surfaces enforce a minimum dark glass scrim (`rgba(0, 0, 0, 0.34)`) so all text sustains `>= 4.5:1` contrast (`>= 3:1` for large headings/icons).

### 9.2 Semantic Landmarks, Keyboard Operability & `useFocusTrap()`
- **Landmarks & Skip Link:** First focusable element on every page is `<a href="#main-content" class="sr-only focus:not-sr-only">Skip to main content</a>`; layout uses `<header>`, `<nav aria-label="Main navigation">`, `<main id="main-content">`, and `<footer>`, with exactly **one `<h1>`** per route.
- **100% Keyboard Operability:** Every core workflow (add transaction, filter table, switch theme, reconcile account, confirm void) is operable via `Tab`, `Shift+Tab`, `Enter`, `Space`, `Escape`, and Arrow keys.
- **`useFocusTrap(containerRef, isOpen, onClose)` Composable:** Used by `FinModal`, `FinDrawer`, `FinConfirmDialog`, and mobile `AppSidebar`; traps `Tab`/`Shift+Tab` inside the active container, closes on `Escape`, and restores focus to the exact triggering button upon close.

### 9.3 ARIA Live Regions, Icon Labels, Privacy Blur & Reduced Motion
- **Live Announcements:** `FinToastStack` and loading status banners use `aria-live="polite"`; critical form submission and destructive error alerts use `role="alert"` / `aria-live="assertive"`.
- **Icon-Only Buttons:** Every icon-only control (sidebar toggle, privacy blur eye, theme gear, row edit/delete) MUST carry a localized `aria-label`.
- **Privacy-Blur Screen-Reader Law:** When `privacyBlurEnabled === true`, `FinMoneyDisplay` renders `aria-label="Balance hidden"` (localized) and `aria-hidden="true"` on visual mask bullets—preventing screen readers from speaking masked monetary totals aloud in public.
- **Reduced Motion:** `@media (prefers-reduced-motion: reduce)` disables drawer slide animations, toast transitions, and skeleton shimmer keyframes.

### 9.4 Accessibility Verification Checklist (Paired with `docs/TESTING_STRATEGY.md`)
- **Automated Vitest ARIA Checks:** Verify `aria-invalid`, `aria-describedby`, `aria-label`, `role="dialog"`, `aria-modal="true"`, and `"Balance hidden"` privacy mode announcements on all `Fin*` primitives.
- **Manual Keyboard Walkthrough:** Tab through header → sidebar → main KPI/table → open drawer → submit/escape → verify focus returns cleanly to trigger.
