# Changelog

All notable architectural, planning, and implementation milestones for **Finora** are documented in this file.

## [Unreleased]

### Completed — PHASE 18 Sign-Off: Income Activities, Cost Centers & Vehicle Operations (`FIN-P18-S01` – `FIN-P18-S11`, 2026-12-17)
- **Income Activities, Summaries & Unit-Economics (`FIN-P18-S01` – `S02`, `S07`):** Created `income_activities` (7 activity types) and `activity_summaries` tables with `IncomeActivityPolicy`. Implemented `ActivitySummaryService` (summary-based shift/period logging with optional atomic `INCOME` ledger posting) and `ActivityUnitEconomicsService` (gross revenue, operating costs, net profit, margin %, cost/km, net profit/hour).
- **Vehicle Garage, Maintenance, Wear Health & Per-Km Reserve (`FIN-P18-S03` – `S06`):** Created `vehicles` (linked to Module 09 `assets`), `odometer_logs`, `fuel_logs`, `vehicle_service_records` (13 service types incl. oil, filters, chain/sprockets, tyres, brake pads, bearings, cables, insurance, licensing), and `vehicle_component_rules` tables. Implemented monotonic odometer guards, `VehicleMaintenanceService` (atomic expense posting + automatic component wear reset to `0%`), and `VehicleReserveCalculatorService` (per-km & per-1,000-km maintenance reserves + monthly asset depreciation).
- **Vue 3 Activities & Vehicles Workspace (`/activities`) (`FIN-P18-S08` – `S11`):** Built `useActivitiesStore`, `ActivitiesView.vue` (enabled in sidebar), `VehicleGarageTab.vue`, `VehicleMaintenanceTab.vue`, and `ActivityProfitabilityTab.vue`.
- Verified full `composer quality` (`158/158` Pest, `1,964` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`104/104` Vitest across 56 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 18 (`11 / 11` steps complete, `188 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P19-S01`.

### Completed — PHASE 17 Sign-Off: Cash Flow Forecasting, Affordability & What-If Planning (`FIN-P17-S01` – `FIN-P17-S10`, 2026-12-15)
- **Cash-Flow Projector, Safety Margin, Debt Payoff & Affordability (`FIN-P17-S01` – `S04`):** Implemented `CashFlowProjectionService` (daily/weekly/monthly liquidity runway fusing accounts + unified scheduled obligations, lowest projected balance & negative date), `financial_safety_rules` table & `SafetyMarginService` (minimum liquidity floor breach detection), `DebtPayoffPlannerService` (pure read-only Avalanche vs Snowball simulation computing interest & months saved), and `PurchaseAffordabilityService` (cash vs financed affordability verdicts against liquidity & safety floor).
- **Read-Only What-If Scenarios & Comparison Engine (`FIN-P17-S05` – `S06`):** Created `financial_scenarios` and `scenario_adjustments` tables with `FinancialScenarioPolicy` and strict read-only ledger isolation; implemented `ScenarioComparisonService` (`POST /api/v1/planning/scenarios/compare`) computing side-by-side ending and lowest balance deltas against baseline.
- **Vue 3 Cash-Flow & What-If Planning Workspace (`/planning`) (`FIN-P17-S07` – `S10`):** Built `usePlanningStore`, `PlanningView.vue` (enabled in sidebar), `DebtPayoffPlannerTab.vue`, `AffordabilityTab.vue`, and `ScenarioStudioTab.vue` (read-only scenario builder + side-by-side comparison matrix).
- Verified full `composer quality` (`151/151` Pest, `1,921` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`100/100` Vitest across 52 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 17 (`10 / 10` steps complete, `177 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P18-S01`.

### Completed — PHASE 16 Sign-Off: Savings & Financial Goals (`FIN-P16-S01` – `FIN-P16-S10`, 2026-12-15)
- **Schema, Multi-Account Earmarking & Unallocated Funds Coordination (`FIN-P16-S01` – `S03`):** Created `financial_goals` (all 9 goal archetypes), `goal_funding_accounts`, `goal_contributions`, and `goal_milestones` tables with MySQL `CHECK` constraints, 3 enums, 4 `BelongsToUser` models, and `FinancialGoalPolicy`. Implemented `GoalEarmarkService` (over-earmark `422` guard, credit-card rejection, and live `EarmarkedGoalsTotalContract` binding so Module 07 `Unallocated Funds` automatically deducts goal earmarks on budgetable accounts), `GoalManagementService` (auto-creating 25/50/75/100% milestones, fund release on cancel), and `GoalContributionService` (virtual `earmark`, atomic `transfer_contribution`, and `release` withdrawals).
- **Emergency Fund Calculator, Debt-Free Sync, Pace Projector & Milestones (`FIN-P16-S04` – `S06`):** Implemented `EmergencyFundCalculatorService` (3/6/12-month essential expense targets, `months_covered` runway & 4 readiness tiers, zero-history fallback), `DebtFreeGoalSyncService` (live principal payoff progress from linked Module 08 `liabilities`), `GoalProjectionService` (deterministic BigDecimal required monthly/weekly savings, pace status, and `?simulated_monthly_contribution=` what-if preview), and `GoalMilestoneService` (`GoalMilestoneReached` event, custom milestone CRUD, audited target adjustments recalculating system milestones).
- **Vue 3 Goals Workspace (`/goals`, `/goals/:id`) (`FIN-P16-S07` – `S10`):** Built `useGoalsStore`, `GoalsView.vue` (enabled in sidebar), `GoalFormModal.vue` (all 9 archetypes + 3m/6m emergency fill + linked liability picker), `GoalDetailView.vue`, `GoalContributionModal.vue`, `GoalWithdrawModal.vue`, `AdjustGoalModal.vue`, `EmergencyFundReadinessCard.vue`, and `GoalProjectionSimulatorCard.vue` (interactive monthly savings slider + Adopt button).
- Verified full `composer quality` (`145/145` Pest, `1,886` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`96/96` Vitest across 48 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 16 (`10 / 10` steps complete, `167 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P17-S01`.

### Completed — PHASE 15 Sign-Off: Recurring Payments, Schedules & Financial Calendar (`FIN-P15-S01` – `FIN-P15-S10`, 2026-12-15)
- **Schema, Recurrence Engine & Prospective Versioning (`FIN-P15-S01` – `S03`):** Created `recurring_schedules`, `recurring_schedule_versions`, and `schedule_occurrences` tables with MySQL `CHECK` constraints, 7 enums, 3 `BelongsToUser` models, and `RecurringSchedulePolicy`. Implemented `RecurrenceDateExpanderService` (all 10 frequencies, Day-31/Feb-29 clamping, `previous_business_day`/`next_business_day` weekend shift, 1,000-occurrence safety cap) and `RecurringScheduleService` (12-month materialization, prospective version splitting guaranteeing zero mutation of completed/skipped history, single-occurrence override, pause/resume/cancel).
- **Domain Sync, Occurrence Lifecycle & Projected Balance Overlay (`FIN-P15-S04` – `S06`):** Implemented `CalendarDomainSyncService` unifying manual schedules, active subscriptions, loan installments, gold pawn maturities/renewals, expected incomes, FD maturities, and credit card due dates; `OccurrenceLifecycleService` (idempotent `pay` with expected-vs-actual variance preservation, `match` existing without double-posting, `skip`, `snooze`, `finora:mark-overdue-occurrences`); and `CalendarProjectionService` (`/api/v1/calendar/{events,upcoming,balance-overlay}` excluding completed/skipped bills from future balance deltas and flagging negative-balance dates).
- **Vue 3 FullCalendar Financial Calendar Workspace (`/calendar`) (`FIN-P15-S07` – `S10`):** Installed `@fullcalendar/vue3` v7, built `useCalendarStore`, `FinFinancialCalendar.vue`, `CalendarView.vue` (enabled in sidebar), `FinRecurrencePicker.vue`, `RecurringScheduleModal.vue` (prospective versioning guard), `RecurringSchedulesTab.vue`, `UpcomingObligationsTab.vue` + `PayOccurrenceModal.vue` + `MatchOccurrenceModal.vue`, `CalendarBalanceStrip.vue` (cash shortfall warning), and `ObligationVarianceCard.vue`.
- Verified full `composer quality` (`139/139` Pest, `1,827` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`91/91` Vitest across 44 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 15 (`10 / 10` steps complete, `157 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P16-S01`.

### Completed — PHASE 14 Sign-Off: Asset Management, Investments & Net Worth Engine (`FIN-P14-S01` – `FIN-P14-S11`, 2026-12-15)
- **Schema, Acquisition, Valuation & Depreciation (`FIN-P14-S01` – `S03`):** Created `assets`, `asset_valuations`, `investment_holdings`, `investment_lots`, and `net_worth_snapshots` tables with MySQL `CHECK` constraints and FKs from `liabilities.linked_asset_id` & `pawn_pledges.linked_asset_id`. Implemented `AssetManagementService` (3 acquisition modes: `existing_owned`, `cash_purchase`, `financed_purchase`; anti-double-counting guard; immutable `acquisition_cost`) and `AssetValuationService` (non-destructive historical valuation timeline, `straight_line` & `declining_balance` depreciation floored strictly at `salvage_value`).
- **Investment Portfolio, Asset-Liability Coupling, Disposal & Net Worth Engine (`FIN-P14-S04` – `S07`):** Implemented `InvestmentPortfolioService` (FIFO & Weighted Average cost basis, 10-decimal crypto precision `DECIMAL(24,10)`, realized capital gain/loss ledger posting, oversell `422` guard, market quote updates, dividends), `AssetLiabilityCouplingService` (LTV & net equity + `SyncGoldAssetPledgeStatus` listener syncing `pledged`/`free` on `GoldPawnCreated`/`GoldPawnRedeemed`), `AssetDisposalService` (realized gain/loss posting, pledged-asset `422` & double-disposal `409` guards, cost-of-ownership summary), and `NetWorthEngineService` (strictly deduplicated Net Worth & Liquid Net Worth excluding pledged collateral, ownership %, and historical snapshot capture).
- **Vue 3 Assets, Investments & Net Worth Workspace (`FIN-P14-S08` – `S11`):** Built `useAssetsStore`, `AssetsView.vue` (`/assets`, enabled in sidebar), `CreateAssetModal.vue`, `AssetDetailView.vue` (`/assets/:id`), `DisposeAssetModal.vue`, `InvestmentsTab.vue` (Buy/Sell/Update Price modals + expandable purchase lots), and `NetWorthStatementTab.vue` (balance sheet breakdown, liquidity/solvency cards, snapshot capture, historical trend table).
- Verified full `composer quality` (`132/132` Pest, `1,755` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`85/85` Vitest across 40 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 14 (`11 / 11` steps complete, `147 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P15-S01`.

### Completed — PHASE 13 Sign-Off: Liability, Debt & Gold Pawn Management (`FIN-P13-S01` – `FIN-P13-S12`, 2026-12-15)
- **Schema, 9-Convention Interest Engine & Amortization (`FIN-P13-S01` – `S03`):** Created `liabilities`, `liability_schedules`, `liability_payments`, and `debt_receivables` tables with MySQL `CHECK` constraints. Implemented `InterestStrategyFactory` covering all 9 lending conventions (`simple`, `compound`, `fixed_fee`, `reducing_balance`, `flat_rate` + Newton-Raphson `EffectiveAprCalculator` disclosing Monthly IRR/Nominal APR/EAR, `daily_accrual`, `monthly_accrual`, `annual_accrual`, `custom_tiered` with minimum-day floor & tiered escalation), plus `AmortizationScheduleService` reconciling every final installment to exact `0.0000` closing principal and `POST /api/v1/liabilities/preview-schedule`.
- **Disbursement, Repayments, Late Fees & Early Settlement (`FIN-P13-S04` – `S05`):** Implemented `LiabilityManagementService` (existing-debt opening equity vs cash disbursement, 4-leg principal/interest/fee repayment splitter with deterministic waterfall, advance prepayment schedule regeneration, atomic void reversal) and `LiabilitySettlementService` (late fees, pure read-only settlement quote, atomic early settlement waiving future schedules).
- **Dedicated Gold Pawn Vault & Money Lent Receivables (`FIN-P13-S06` – `S08`):** Created `pawn_pledges`, `pawn_items`, and `pawn_renewals` tables with weight/karat `CHECK` constraints. Implemented `GoldPawnService` (itemized net gold grams, minimum-day floor & tiered redemption quotes, interest-only & partial-principal renewals, full redemption dispatching `GoldPawnRedeemed`) and `DebtReceivableService` (lending as Asset with zero Expense, partial/full repayments with optional interest income, Bad Debt write-off).
- **Vue 3 Debt, Loan Detail, Gold Pawn Vault & Money-Lent UI (`FIN-P13-S09` – `S12`):** Built `useLiabilitiesStore`, `LiabilitiesView.vue` (`/liabilities`, enabled in sidebar), `CreateLiabilityModal.vue` (with live schedule & EAR disclosure), `LiabilityDetailView.vue` (`/liabilities/:id`), `RecordLoanRepaymentDrawer.vue`, `EarlySettlementModal.vue`, `GoldPawnVaultTab.vue` + Create/Renew/Redeem modals, `MoneyLentTab.vue`, and `DebtPortfolioIntegrationTest.php` verifying `0.0000` ledger drift across all 4 simultaneous instruments.
- Verified full `composer quality` (`125/125` Pest, `1,672` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`81/81` Vitest across 36 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 13 (`12 / 12` steps complete, `136 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P14-S01`.

### Added — `liabilities`, `liability_schedules`, `liability_payments` & `debt_receivables` Schema (`FIN-P13-S01`, 2026-12-15)
- Created migration for 4 tables (all `DECIMAL(19,4)` money, FKs `RESTRICT` except schedule `CASCADE`/payment-schedule `SET NULL`, unique `ledger_account_id` and `transaction_id`, tenant indexes) with MySQL `CHECK` constraints (`principal_original > 0`, `principal_outstanding >= 0`, `interest_rate >= 0`, `principal + interest + fee = total_paid`, receivable principal/rate rules).
- Added 12 enums (`LiabilityType`, `InterestConvention` [9], `DayCountBasis`, `CompoundingFrequency`, `LiabilityStatus`, `PaymentType`, plus rate period, payment frequency, prepayment mode, schedule/receivable status & interest convention), 4 `BelongsToUser` models, `LiabilityPolicy`, `DebtReceivablePolicy`, and `LiabilityFactory`/`DebtReceivableFactory`.
- Added `LiabilitySchemaTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `111/111` Pest).

### Completed — PHASE 12 Sign-Off: Budgeting & Money Allocation Engine (`FIN-P12-S01` – `FIN-P12-S10`, 2026-12-15)
- **Schema, Period Lifecycle & Variance Engine (`FIN-P12-S01` – `S03`):** Created `budgets`, `budget_periods`, `budget_allocations`, `budget_envelopes`, and `envelope_movements` tables with MySQL `CHECK` constraints, 6 domain enums, `BelongsToUser` models, and `BudgetPolicy`. Implemented `BudgetLifecycleService` (monthly incl. Feb leap year, weekly Mon–Sun, custom payday cycle 1–28, overlap & closed-period `409` guards) and `BudgetVarianceService` (ledger-backed net personal spend excluding transfers & shared receivables, anti-double-counting parent/child category tree, flexible bucket roll-up, unbudgeted spending detection, and daily safe-to-spend).
- **ZBB, Percentage Splits, Virtual Envelopes & Rollover (`FIN-P12-S04` – `S06`):** Implemented `BudgetAllocationStrategyService` (Zero-Based Budgeting `balanced`/`under_allocated`/`over_allocated`, one-click remainder sweep, penny-exact `MoneyMathService::allocateByWeights` percentage targets summing strictly to `100.00%`), `BudgetEnvelopeService` (fund, atomic ascending-ID-locked reallocate, release with zero ledger/account mutation), `UnallocatedFundsService` (`Budgetable Liquid Cash − Envelopes − Earmarked Goals` with `EarmarkedGoalsTotalContract`), and `BudgetRolloverService` (all 4 rollover modes: `reset`, `carry_positive`, `carry_both`, `sweep_to_savings` + audit logging + double-close `409`).
- **Threshold & Burn-Rate Pace Alerts (`FIN-P12-S07`):** Implemented `BudgetAlertEvaluatorService` and `BudgetThresholdCrossed` event covering warning thresholds, exceeded budgets, savings fulfillment, and Day 5+ burn-rate pace projections (explicitly suppressing Days 1–4 false alarms).
- **Vue 3 Budgets Workspace (`/budgets`) (`FIN-P12-S08` – `S10`):** Built `useBudgetsStore`, `BudgetsView.vue` (enabled in sidebar), `BudgetFormModal.vue` (5 methodologies), `UnallocatedFundsBanner.vue`, `BudgetAllocationWorksheetTab.vue` (ZBB bar, 100% percentage split editor, closed-period lock), `BudgetEnvelopesTab.vue`, `EnvelopeReallocateModal.vue`, and `PeriodRolloverWizardModal.vue`.
- Verified full `composer quality` (`107/107` Pest, `1,446` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`74/74` Vitest across 32 files, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 12 (`10 / 10` steps complete, `124 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P13-S01`.

### Completed — PHASE 11 Sign-Off: Expense Management, Shared Expenses & Spending Controls (`FIN-P11-S01` – `FIN-P11-S10`, 2026-12-15)
- **Expense Metadata, Merchants & Subscriptions (`FIN-P11-S01` – `S02`):** Created `merchants` (unique normalized names), `expense_details` (fixed/variable/discretionary, essential, tax-relevant, personal vs reimbursable shares), `spending_limits`, and `subscriptions` tables. Implemented `SubscriptionService` with deterministic BigDecimal monthly/annual run-rate normalization, idempotent payment posting, next-billing-date advancement, and silent price-hike detection.
- **Shared Expenses & Multi-Split Reimbursements (`FIN-P11-S03` – `S04`):** Created `shared_expense_splits` and `expense_reimbursements` tables. Implemented `SharedExpenseService` (equal, percentage, exact, and 100%-reimbursable splits isolating friend/employer shares into `Asset:SharedExpenseReceivable` so personal spending and budgets are never inflated, plus write-off forgiveness) and `ExpenseReimbursementService` (partial and multi-split lump-sum settlements crediting `SharedExpenseReceivable` with zero Income distortion and overpayment `422` guards).
- **Spending Limits, Velocity Analytics & Merchant Merge (`FIN-P11-S05` – `S06`):** Implemented `SpendingLimitEvaluatorService` (daily/weekly/monthly caps across categories with descendant roll-up, merchants, and discretionary spending, with refund reduction), `ExpenseAnalyticsService` (net personal spend, fixed/variable/discretionary & essential mix, daily burn rate, projected EOM, top categories, day-of-week distribution), and `MerchantService` (directory, atomic merge across `expense_details`/`subscriptions`/`spending_limits`, top merchants).
- **Vue 3 Expense Workspace (`/expenses`) (`FIN-P11-S07` – `S10`):** Built `useExpensesStore`, `ExpensesView.vue` (enabled in sidebar), `SubscriptionsTab.vue` + modals, `SharedExpensesTab.vue` + splitter/reimbursement modals, and `SpendingLimitsAndMerchantsTab.vue` + limit & merchant merge modals.
- Verified full `composer quality` (`100/100` Pest, `1,330` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`68/68` Vitest, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 11 (`10 / 10` steps complete, `114 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P12-S01`.

### Completed — PHASE 10 Sign-Off: Income Management & Forecasting (`FIN-P10-S01` – `FIN-P10-S10`, 2026-12-15)
- **Income Schema, Sources & Gross-to-Net Ledger Posting (`FIN-P10-S01` – `S03`):** Created `income_sources` (all 9 income types, fixed/variable/mixed stability, pay cadence, default deduction templates), `income_records`, and `income_deductions` (expense category OR asset-tracked pension/savings destination account) with MySQL `CHECK` constraints. Implemented `IncomePostingService` posting balanced multi-line double-entry journals via `TransactionPostingService::postCustomJournalTransaction()` with Largest-Remainder FX allocation (`0.0000` drift) and full void reversal.
- **Expected Incomes, 3-Band Forecaster & Gross-vs-Net Analytics (`FIN-P10-S04` – `S06`):** Created `expected_incomes` pipeline (zero ledger impact until received, partial/full receipt transitions, existing-deposit matching without double-posting, overdue detection), `IncomeForecastingService` (fixed cadence projection + variable 25th/50th/75th percentile bands + CoV stability score + expected-income replacement without double-counting), and `IncomeAnalyticsService` (gross/deductions/net summary, by source/type/deduction type, monthly trend, excluding voided records).
- **Vue 3 Income Hub, Payslip Drawer, Expected Pipeline & Charts (`FIN-P10-S07` – `S10`):** Built `useIncomeStore`, `IncomeHubView.vue` (`/income`, enabled in sidebar), `IncomeSourceFormModal.vue`, progressive `IncomeRecordDrawer.vue` (source template auto-fill, live BigInt gross-minus-deductions preview), `ExpectedIncomeTab.vue`, `ExpectedIncomeFormModal.vue`, `ReceiveOrMatchIncomeModal.vue`, reusable `FinBarChart.vue` & `FinDoughnutChart.vue`, and `IncomeForecastTab.vue`.
- Verified full `composer quality` (`97/97` Pest, `1,251` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`64/64` Vitest, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 10 (`10 / 10` steps complete, `104 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P11-S01`.

### Completed — PHASE 09 Sign-Off: Core Transaction Management & CSV Ingestion (`FIN-P09-S02` – `FIN-P09-S12`, 2026-12-15)
- **Backend Posting, Splits & Domain Hooks (`FIN-P09-S02` – `S04`):** Built `TransactionPostingService` for all 5 standard transaction types (`income`, `expense`, `transfer`, `refund`, `adjustment`), deterministic auto-categorization, duplicate fingerprinting, multi-line split posting with exact-sum & Largest-Remainder FX allocation (`MoneyMathService::allocateByWeights`), and `postCustomJournalTransaction()` extension hooks (`source_module`, `source_record_id`, `DomainTransactionGuardContract`) for downstream modules.
- **Ledger-Safe Edits, Voids, Templates, Duplicates, Bulk & Search (`FIN-P09-S05` – `S08`):** Built `TransactionMutationService` (metadata-only vs `reverseAndReplace` monetary edits, `RECONCILED_TRANSACTION_LOCKED` guards, full revision snapshots), `transaction_templates` with idempotent quick-apply, `DuplicateDetectionService` (exact & ±2-day probable detection), `TransactionBulkActionService` (`recategorize`, `add_tags`, `remove_tags`, `void`, formula-safe `export_csv`), and `TransactionQueryService` (parent-to-child category expansion, split tag filtering, zero-N+1 pagination, `meta.summary` excluding transfers/voids).
- **CSV Import Pipeline (`FIN-P09-S09`):** Installed `league/csv`, created `import_batches` & `import_rows` tables, `CsvTransactionImportService`, `ProcessTransactionImportBatchJob` (sync ≤250 / queued >250), and `/api/v1/imports/transactions*` endpoints supporting upload, signed & debit/credit column mapping, dry-run preview with rule matching & duplicate flagging, idempotent commit, and full ledger-reversing batch rollback.
- **Vue 3 Transactions UI, Entry Drawer & 4-Step CSV Wizard (`FIN-P09-S10` – `S12`):** Built `TransactionsView.vue` (`/transactions`), `TransactionBulkBar.vue`, `TransactionRevisionDrawer.vue`, `FinSplitBalancer.vue`, global `TransactionEntryDrawer.vue` wired to `AppShell.vue` `+ Transaction`, and `TransactionImportWizardView.vue` (`/transactions/import`) with 4-step guided import, duplicate opt-in, error-rows CSV download, and one-click batch rollback.
- Verified full `composer quality` (`92/92` Pest, `1,122` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`58/58` Vitest, `vue-tsc`, `eslint`, `vite build`). Signed off **PHASE 09 (`12 / 12` steps complete, `94 / 259` cumulative)** and advanced Next Recommended Prompt to `FIN-P10-S01`.

### Added — `transactions`, `transaction_splits` & `transaction_revisions` Schema (`FIN-P09-S01`, 2026-12-14)
- Created migration for `transactions` (1-to-1 unique `journal_entry_id`, all FKs `RESTRICT`, 12-type `transaction_type`, `DECIMAL(19,4)` amounts, FX snapshot columns, duplicate fingerprint, `CHECK (amount > 0)`), `transaction_splits` (`CHECK (amount > 0)`), and `transaction_revisions`, plus `TransactionType` (12 cases), `TransactionStatus`, `Transaction`/`TransactionSplit` (`BelongsToUser` + `HasTags`), immutable `TransactionRevision`, `TransactionPolicy`, and a ledger-backed `TransactionFactory`.
- Added `TransactionSchemaTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `84/84` Pest passing).

### Fixed — Material Design Iconic Font glyph mappings
- Bundled `zmdi-glyphs.css` (1,664 glyph rules) and replaced 3 non-existent icon keys so Categories, pickers, and sidebar icons render.

### Completed — PHASE 08 Sign-Off: `FinCategorySelect`, `FinTagInput` & Live UI Navigation (`FIN-P08-S10`, 2026-12-14)
- Created reusable `FinCategorySelect.vue` (searchable 3-level indented tree with breadcrumbs & archived-selection preservation) and `FinTagInput.vue` (color-coded multi-select chips with inline `+ Create "<typed>"` tag creation), exported from `frontend/src/components/ui/index.ts`, and wired into `CategorizationRuleModal.vue`.
- Updated live UI navigation: enabled **Categories & Tags** (`/categories`) and **Automation & Rules** (`/categories/rules`) in `frontend/src/layouts/navigation.ts`, and added `CategorySectionNav.vue` across Categories, Tags & Labels (`/categories/tags`), and Auto-Categorization Rules views.
- Added `CategorySelectAndTagInput.spec.ts`, verified full `composer quality` (`79/79` Pest, `939` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`53/53` Vitest, `vue-tsc`, `eslint`, `vite build`).
- Signed off **PHASE 08 (`10 / 10` steps complete, `82 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P09-S01`.

### Added — Vue 3 Categorization Rule Builder & Dry-Run Tester (`FIN-P08-S09`, 2026-12-14)
- Created `CategorizationRulesView.vue` (`/categories/rules`), `CategorizationRuleModal.vue` (dynamic condition rows with `FinMoneyInput` for amount conditions, priority, `ALL`/`ANY`, category & tag assignment, `stop_on_match`), and `RuleDryRunModal.vue` wired to `POST /api/v1/categorization-rules/dry-run`.
- Added `CategorizationRules.spec.ts` (`npm run quality`: `vue-tsc`, `eslint` `0` err/`0` warn, `51/51` Vitest, `vite build`).

### Added — Dashtreme Icon/Color Pickers & Tag Manager UI (`FIN-P08-S08`, 2026-12-14)
- Created allow-listed `iconCatalog.ts` (80+ semantic financial `zmdi` icons & 16 accessible color tokens), `FinIconPicker.vue`, `FinColorPicker.vue` (wired into `CategoryFormModal.vue`), `useTagsStore`, and `TagsManagerView.vue` (`/categories/tags`, with kind tabs, usage counts, and delete confirmation).
- Added `PickersAndTags.spec.ts` (`npm run quality`: `vue-tsc`, `eslint` `0` err/`0` warn, `49/49` Vitest, `vite build`).

### Added — Vue 3 Category Tree Manager & Merge Modal (`FIN-P08-S07`, 2026-12-14)
- Created `frontend/src/types/categories.ts`, `useCategoriesStore`, `CategoriesView.vue` (4 domain tabs via `FinTabs`, expandable 3-level nested tree with rolled-up `FinMoneyDisplay` totals, search filter, archived toggle, `+ Subcategory` depth-2 guard, archive confirmation), `CategoryFormModal.vue`, and `CategoryMergeModal.vue`.
- Registered `/categories` route and added `CategoriesView.spec.ts` (`npm run quality`: `vue-tsc`, `eslint` `0` err/`0` warn, `46/46` Vitest, `vite build`).

### Added — Hierarchical Category Roll-Up Summary API (`FIN-P08-S06`, 2026-12-14)
- Created `CategorySummaryService` and `GET /api/v1/categories/summary` computing single-query base-currency `direct_base_total`, bottom-up `rolled_up_base_total` (zero grandchild double-counting), `share_of_domain_percent`, contra-expense refund reduction, reversal net-zero cancellation, and optional prior-period `delta_percent`.
- Added `CategorySummaryTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `79/79` Pest passing).

### Added — Deterministic Categorization Rules Engine (`FIN-P08-S05`, 2026-12-14)
- Created `categorization_rules` migration, `CategorizationRule`, `CategorizationRulePolicy`, `CategorizationCandidateDto`, `CategorizationMatchResult`, `CategorizationRuleMatcherService` (priority-ordered evaluation, `all`/`any` logic, `stop_on_match`, non-ReDoS string matching, `BigDecimal::compareTo()` amount thresholds), and `/api/v1/categorization-rules*` + `/dry-run` endpoints.
- Added `CategorizationRuleTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `78/78` Pest passing).

### Added — Polymorphic `tags`, `labels` & `HasTags` Trait (`FIN-P08-S04`, 2026-12-14)
- Created `tags` (`UNIQUE(user_id, slug)`, `tag_kind: tag|label`, color/icon metadata) and polymorphic `taggables` migrations, `Tag` model (`BelongsToUser`), reusable `HasTags` trait (`syncUserTags` enforcing strict tenant ownership), `TagPolicy`, and `/api/v1/tags` CRUD endpoints with usage counts & search.
- Added `TagCrudTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `77/77` Pest passing).

### Added — Category CRUD, Cycle Guards, Reordering, Merge & Archival (`FIN-P08-S03`, 2026-12-14)
- Implemented `CategoryManagementService` (single-query O(N) tree assembly, `depth <= 2` enforcement, `CATEGORY_CYCLE_DETECTED` guard on reparent/merge, immutable `domain_type`, batch reordering, cascade archival/unarchival, and atomic category merge), `CategoryController`, and Form Requests for `/api/v1/categories*`.
- Added `CategoryCrudTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `76/76` Pest passing).

### Added — Non-Country-Locked Starter Category Provisioner (`FIN-P08-S02`, 2026-12-14)
- Created `StarterCategoryCatalog` (41 internationally neutral categories across `income`, `expense`, `asset`, `liability` with nested subcategories), idempotent `DefaultCategoryProvisioner`, `ProvisionUserStarterCategories` listener wired to `UserRegistered`, and `finora:seed-starter-categories` Artisan command.
- Added `DefaultCategoryProvisionerTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `74/74` Pest passing).

### Added — Hierarchical `categories` Schema & Ledger Linkage (`FIN-P08-S01`, 2026-12-14)
- Created `categories` migration (`income`, `expense`, `asset`, `liability` domains, `ON DELETE RESTRICT` on `ledger_account_id` and self-referencing `parent_id`, `depth <= 2` hierarchy), `CategoryDomainType`, `Category` model (`BelongsToUser`), `CategoryPolicy`, and `CategoryFactory`.
- Added `CategoryModelTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `73/73` Pest passing).

### Completed — PHASE 07 Sign-Off: Account Detail, Balance Chart & Reconciliation Workbench (`FIN-P07-S10`, 2026-12-14)
- Installed `chart.js` and `vue-chartjs`, created privacy-blur-aware `FinLineChart.vue`, `ReconciliationWorkbenchModal.vue` (statement start, interactive cleared line toggling, discrepancy live banner, explicit adjustment posting option, and cancellation), and `AccountDetailView.vue` (balance history chart with `30d`/`90d`/`1y` ranges, paginated ledger register `FinDataTable` linked to `LedgerEntryInspectorDrawer`, reconciliation history, and 404 handling).
- Registered `/accounts/:id` route, added `AccountDetailAndReconciliation.spec.ts`, verified full `composer quality` (`71/71` Pest, `853` assertions, Pint + Larastan L6 `0` err) and `npm run quality` (`45/45` Vitest, `vue-tsc`, `eslint`, `vite build`).
- Signed off **PHASE 07 (`10 / 10` steps complete, `72 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P08-S01`.

### Added — Vue 3 Inter-Account & Cross-Currency Transfer Modal (`FIN-P07-S09`, 2026-12-14)
- Created `AccountTransferModal.vue` with active-only account selectors preventing self-transfer, automatic `/exchange-rates/resolve` lookup for cross-currency pairs with optional exact destination override, `Pay Credit Card Bill` badge for credit card destinations, `FinProgressiveSection` for transfer fees/memo, and `withIdempotencyKey()` submission.
- Wired `AccountTransferModal` into `AccountsView.vue` and added `AccountTransferModal.spec.ts` (`npm run quality`: `vue-tsc`, `eslint` `0` err/`0` warn, `43/43` Vitest, `vite build`).

### Added — Vue 3 Financial Accounts Overview & Create/Edit Modal (`FIN-P07-S08`, 2026-12-14)
- Created `frontend/src/types/accounts.ts`, `useAccountsStore` (`frontend/src/stores/accounts.ts`), `AccountFormModal.vue` (supporting all 9 account types, type-conditional Credit Card/Fixed Deposit/Investment metadata, `FinProgressiveSection` inclusion flags, and currency/type lock when `has_ledger_entries` is true), and `AccountsView.vue` (`FinMetricStrip`, FX warning banner, grouped cards, credit card utilization bar, FD maturity display, archived toggle, and `FinConfirmDialog` for non-zero archival).
- Registered `/accounts` route and added `AccountsView.spec.ts` (`npm run quality`: `vue-tsc`, `eslint` `0` err/`0` warn, `42/42` Vitest, `vite build`).

### Added — Account Balance History, Ledger Register & Safe Archival (`FIN-P07-S07`, 2026-12-14)
- Created `AccountHistoryService` (`getHistory` time-series for `30d`/`90d`/`1y`/`custom` and `getLedgerLines` paginated register with deterministic `BigDecimal` running balance and reconciliation cleared indicator).
- Added `archive`, `unarchive`, and `delete` to `AccountManagementService` (blocking archive during active reconciliations `409`, requiring explicit `force_archive_with_nonzero_balance` for non-zero balances `422`, deactivating linked `ledger_account`, and forbidding hard-delete when history exists `409 ACCOUNT_HAS_HISTORY_ARCHIVE_INSTEAD`), plus `AccountHistoryAndArchiveTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `71/71` Pest passing).

### Added — Statement Reconciliation Engine & Adjustments (`FIN-P07-S06`, 2026-12-14)
- Created `account_reconciliations` and `account_reconciliation_items` migrations, `ReconciliationStatus`, `AccountReconciliation`, `AccountReconciliationItem`, `AccountReconciliationService` (single active `in_progress` lock per account, cleared balance carry-forward from prior completed statement, line clearing toggle, zero-discrepancy finalization, explicit `post_adjustment_if_needed` journal entry against `SystemLedgerKey::RECONCILIATION_ADJUSTMENT_EQUITY`, and cancellation), `AccountReconciliationResource`, and `AccountReconciliationController`.
- Added `AccountReconciliationTest.php` verifying full lifecycle, discrepancy guard (`RECONCILIATION_DISCREPANCY_UNRESOLVED`), adjustment entry auto-clearing, cancellation, and zero-drift ledger invariants (`composer quality`: Pint, Larastan L6 `0` err, `69/69` Pest passing).

### Added — Same & Cross-Currency Inter-Account Transfer Service (`FIN-P07-S05`, 2026-12-14)
- Implemented `TransferDto`, `AccountTransferService` (ascending `lockForUpdate()`, same-currency, Credit Card bill payment `Bank -> CreditCard`, optional transfer fees to `SystemLedgerKey::TRANSFER_FEE_EXPENSE`, and cross-currency transfers with automatic `SystemLedgerKey::FX_REALIZED_VARIANCE` balancing for non-base currency pairs), `StoreAccountTransferRequest`, and `AccountTransferController` (`POST /api/v1/financial-accounts/transfers` with `idempotent` middleware).
- Added `AccountTransferTest.php` verifying zero-drift ledger invariants, idempotent replay, self-transfer/archived/cross-tenant guards (`composer quality`: Pint, Larastan L6 `0` err, `67/67` Pest passing).

### Added — Multi-Currency Account Balance Summary API (`FIN-P07-S04`, 2026-12-14)
- Created `AccountSummaryService` with per-user cache (`finora:u:{id}:accounts:summary`) aggregating liquid cash, fixed deposits, investment cash, credit card debt, net account position, budgetable liquid pool, type/currency breakdowns, and non-fatal `fx_warnings` when an FX rate is missing.
- Wired automatic cache invalidation on `SyncAccountBalanceOnLedgerPosted` and `AccountManagementService::create()/update()`, exposed `GET /api/v1/financial-accounts/summary`, and added `AccountSummaryTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `64/64` Pest passing).

### Added — Credit Card, Fixed Deposit & FX Account Metadata Metrics (`FIN-P07-S03`, 2026-12-14)
- Created `CreditCardMetadata`, `FixedDepositMetadata`, `InvestmentAccountMetadata`, and `AccountMetricsService` (strict unknown-key metadata sanitization, `BigDecimal` Credit Card available credit & utilization %, Fixed Deposit estimated maturity value & days countdown, and live Foreign Currency base-currency equivalent).
- Added type-conditional metadata validation in `StoreFinancialAccountRequest` and wired `metrics` into `FinancialAccountResource`, plus `AccountMetadataMetricsTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `63/63` Pest passing).

### Added — Account CRUD & Atomic Opening Balance Posting (`FIN-P07-S02`, 2026-12-14)
- Implemented `AccountManagementService`, synchronous `SyncAccountBalanceOnLedgerPosted` listener, `FinancialAccountController` (`GET`/`POST`/`GET {id}`/`PATCH {id}` `/api/v1/financial-accounts` with `idempotent` middleware), `StoreFinancialAccountRequest`, `UpdateFinancialAccountRequest`, and `FinancialAccountResource`.
- Verified opening balances post strictly to `Opening Balance Equity` (supporting Asset, Credit Card Liability, and Foreign Currency FX snapshots), zero opening balance skips journal creation, and currency/account_type lock once ledger entries exist (`422 ACCOUNT_IMMUTABLE_PROPERTY`).
- Added `FinancialAccountCrudTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `62/62` Pest passing).

### Added — `financial_accounts` Schema for All 9 Account Types (`FIN-P07-S01`, 2026-12-14)
- Created `financial_accounts` migration (`DECIMAL(19,4)`, `ON DELETE RESTRICT` on `ledger_account_id`), `AccountType` enum (all 9 types mapping `credit_card` -> `LIABILITY`, others -> `ASSET`), `FinancialAccount` model (`BelongsToUser`), `FinancialAccountPolicy`, and `FinancialAccountFactory`.
- Added `FinancialAccountModelTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `60/60` Pest passing).

### Completed — PHASE 06 Sign-Off: Accounting Ledger Invariant Suite (`FIN-P06-S10`, 2026-12-14)
- Created reusable `backend/tests/Support/LedgerInvariantAssertions.php` (`assertLedgerBalanced`, `assertTrialBalanceZeroDrift`, `assertSnapshotsMatchLiveLedger`) and `LedgerInvariantStressTest.php` executing 50+ interleaved multi-currency entries (`LKR`, `USD`, `JPY`, `KWD`), Largest-Remainder splits (3, 7, 11 ways), historical FX shifts, backdated postings, reversals, and edit-replacements across isolated users with exact `0.0000` drift.
- Verified full `composer quality` (`58/58` Pest, Pint + Larastan L6 `0` errors) and `npm run quality` (`41/41` Vitest, `vue-tsc`, `eslint`, `vite build`).
- Signed off **PHASE 06 (`10 / 10` steps complete, `62 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P07-S01`.

### Added — Vue 3 Financial Money Primitives & Ledger Entry Inspector (`FIN-P06-S09`, 2026-12-14)
- Created `useReferenceStore`, string-based `useMoneyFormatter.ts` (zero JS `Number()` coercion for 14+ digit balances), `FinMoneyDisplay.vue` (tabular + Privacy Blur `"Balance hidden"`), `FinMoneyInput.vue` (`inputmode="decimal"`, paste sanitizer, `JPY` 0-decimal enforcement, scientific-notation & wheel blocking), `FinCurrencySelect.vue`, and `LedgerEntryInspectorDrawer.vue` (balanced DR === CR table).
- Added `FinMoney.spec.ts` (`npm run quality`: `vue-tsc`, `eslint`, `41/41` Vitest, `vite build`).

### Added — `LedgerBalanceService`, Monthly Snapshots & Inspector API (`FIN-P06-S08`, 2026-12-14)
- Created `ledger_balance_snapshots` migration, `LedgerBalanceSnapshot` model, `LedgerBalanceDto`/`LedgerPeriodDto`/`TrialBalanceDto`, `LedgerSnapshotService` (auto-syncing on `JournalEntryPosted`, including backdated entries), `LedgerBalanceService` (point-in-time balance, period activity, zero-drift Trial Balance), `JournalEntryPolicy`, `JournalEntryResource`, and read-only `GET /api/v1/ledger/entries` & `GET /api/v1/ledger/entries/{id}`.
- Added `LedgerBalanceServiceTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `57/57` Pest passing).

### Added — Immutable `LedgerReversalService` & Replacement Engine (`FIN-P06-S07`, 2026-12-14)
- Created `JournalAlreadyReversedException` (`409`) and `LedgerReversalService` (`reverse()` reusing frozen historical FX rates & base amounts for exact `0.0000` net impact, rejecting double-reversals, and atomic `reverseAndReplace()`).
- Added `LedgerReversalServiceTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `55/55` Pest passing).

### Added — `Idempotency-Key` Middleware & Pruning Command (`FIN-P06-S06`, 2026-12-14)
- Created `idempotency_records` migration, `IdempotencyRecord`, `IdempotencyService`, `EnforceIdempotency` (`'idempotent'` middleware alias backed by `DistributedLockService`, replaying `2xx` with `X-Idempotent-Replay: true`, returning `409 DUPLICATE_IDEMPOTENCY_CONFLICT` on mutated payload, never caching `4xx`/`5xx`), and `finora:prune-idempotency-keys` command.
- Added `IdempotencyMiddlewareTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `53/53` Pest passing).

### Added — Atomic `LedgerPostingService` & Zero-Sum Validation (`FIN-P06-S05`, 2026-12-14)
- Created `JournalPostingDraft`, `JournalLineDraft`, `JournalEntryPosted`, `UnbalancedJournalException`, and `LedgerPostingService` enforcing deadlock-safe ascending `lockForUpdate()` on `ledger_accounts`, tenant ownership verification, FX snapshot conversion, strict `0.0000` zero-sum validation (`BigDecimal::compareTo`), sequential `JE-YYYYMM-NNNNNN` numbering, and `AuditLogger` correlation.
- Added `LedgerPostingServiceTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `52/52` Pest passing).

### Added — `journal_entries` & `journal_lines` with MySQL `CHECK` Constraints (`FIN-P06-S04`, 2026-12-14)
- Created `journal_entries` and `journal_lines` migrations (`DECIMAL(19,4)`, `DECIMAL(24,10)`, `ON DELETE RESTRICT` across all FKs, and 4 database-level `CHECK` constraints rejecting negative, zero, dual-side, or non-positive FX lines).
- Created `JournalEntryStatus`, `JournalEntry` (immutable except reversal status/linkage), `JournalLine` (strictly append-only throwing `LogicException` on `update`/`delete`), and `JournalSchemaConstraintsTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `50/50` Pest passing).

### Added — `ledger_accounts` Chart & `SystemLedgerProvisioner` (`FIN-P06-S03`, 2026-12-14)
- Created `ledger_accounts` migration, `LedgerAccountType`, `NormalBalance`, `SystemLedgerKey` (10 canonical system accounts), `LedgerAccount` model (`BelongsToUser` + system deletion guard), `SystemLedgerProvisioner`, and `ProvisionUserSystemLedgerAccounts` listener wired to `UserRegistered`.
- Added `SystemLedgerProvisionerTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `49/49` Pest passing).

### Added — `exchange_rates` Schema & Historical FX Snapshot Resolver (`FIN-P06-S02`, 2026-12-14)
- Created `exchange_rates` migration (`DECIMAL(24,10)`, `DATE`, `UNIQUE(user_id, from, to, rate_date)`), `ExchangeRate` model, `FxFeedProviderContract`, `FxRateUnavailableException`, `ExchangeRateResolverService` (5-tier priority: identity -> manual override -> direct user/system exact/prior -> inverse `1/rate` -> loud `422 FX_RATE_UNAVAILABLE`), and `/api/v1/exchange-rates` endpoints.
- Added `ExchangeRateResolverTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `48/48` Pest passing).

### Added — Immutable `MoneyValue` & `MoneyMathService` (`FIN-P06-S01`, 2026-12-14)
- Created `App\Shared\Money\{MoneyValue, MoneyMathService, CurrencyMismatchException, InvalidMonetaryAmountException}` using `Brick\Math\BigDecimal` with `RoundingMode::HalfUp`, 10-decimal internal FX conversion, Hamilton / Largest Remainder allocation (`allocateEqual` / `allocateByWeights`), and strict DoS-safe decimal string parsing (zero PHP `float` parameters).
- Added `MoneyMathServiceTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `46/46` Pest passing).

### Completed — PHASE 05 Sign-Off: Profile, Settings, Active Sessions & Audit History (`FIN-P05-S11`, 2026-12-14)
- Built `ProfileSettingsView.vue` (`/settings/profile`) with Dashtreme `profile.html` 2-column layout and 5 functional tabs: Personal Profile (with email verification badge & resend action), Financial Profile (with `FinConfirmDialog` warning on base currency change), Appearance & Preferences (live theme sync, timezone/locale/date format, Privacy Blur & opt-in AI toggle), Security & Active Sessions (password change, device revoke & password-confirmed Revoke All Other Sessions modal), and paginated Activity Audit Log (`FinDataTable`).
- Added `ProfileSettingsView.spec.ts` and verified both full quality gates (`composer quality` `42/42` Pest / `531` assertions; `npm run quality` `38/38` Vitest / `vite build`).
- Signed off **PHASE 05 (`11 / 11` steps complete, `52 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P06-S01`.

### Added — Vue 3 Progressive Onboarding Wizard & Experience Tier Selector (`FIN-P05-S10`, 2026-12-14)
- Built 4-step `OnboardingView.vue` (`/onboarding`) with accessible `aria-current="step"` stepper, live country-to-currency suggestion (preserving explicit user override), financial year presets, 3-card Experience Tier Selector, live Dashtreme 15+1 theme preview, and skip/complete flow wired to `/api/v1/reference/*` and `/api/v1/onboarding/*`.
- Added `OnboardingView.spec.ts` (`npm run quality`: `vue-tsc`, `eslint`, `37/37` Vitest, `vite build`).

### Added — Vue 3 Dashtreme Auth Screens, Pinia Auth Store & Router Guards (`FIN-P05-S09`, 2026-12-14)
- Created `frontend/src/types/identity.ts`, `frontend/src/utils/redirect.ts` (open-redirect sanitizer), and `frontend/src/stores/auth.ts` (`useAuthStore` with Sanctum CSRF handshake, theme/privacy-blur sync, and logout state reset).
- Built `LoginView.vue`, `RegisterView.vue` (with live password strength bar), `ForgotPasswordView.vue`, and `ResetPasswordView.vue` inside `AuthLayout.vue`; wired Vue Router `requiresAuth`/`guestOnly`/`isOnboarding` guards and `AppShell`/`AppTopbar` user identity + logout flow.
- Added `AuthViews.spec.ts` (`npm run quality`: `vue-tsc`, `eslint`, `36/36` Vitest, `vite build`).

### Added — Guided Onboarding State Machine API (`FIN-P05-S08`, 2026-12-14)
- Implemented `OnboardingService`, `OnboardingController`, and `SaveOnboardingStepRequest` exposing `GET /api/v1/onboarding`, `PATCH /api/v1/onboarding/step` (`welcome_profile` -> `financial_year` -> `appearance` -> `ready`), `POST /api/v1/onboarding/complete` (idempotent), and `POST /api/v1/onboarding/skip` (validating active `base_currency_code`).
- Added `OnboardingTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `42/42` Pest passing).

### Added — Profile, Financial Profile & Settings API (`FIN-P05-S07`, 2026-12-14)
- Implemented `ProfileUpdateService`, `ProfileController`, `FinancialProfileController`, `SettingsController`, and strict FormRequests (`UpdateProfileRequest`, `UpdateFinancialProfileRequest`, `UpdateSettingsRequest`) exposing `GET`/`PATCH /api/v1/{profile,financial-profile,settings}` with `user_id` prohibition, FY day `1..28` guard, IANA timezone validation, and audit logging on base currency, FY, and AI opt-in changes.
- Added `ProfileSettingsTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `40/40` Pest passing).

### Added — Immutable `audit_logs` Service & Secret Scrubber (`FIN-P05-S06`, 2026-12-14)
- Created `audit_logs` migration (append-only, no `updated_at`), immutable `App\Shared\Models\AuditLog` (throwing `LogicException` on `update`/`delete`), `App\Shared\Services\AuditLogger` (automatic `X-Request-Id` correlation & recursive secret redaction), and tenant-scoped `GET /api/v1/audit-logs`.
- Wired security audit events into `AuthController`, `PasswordController`, and `SessionController`, plus `AuditLoggerTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `38/38` Pest passing).

### Added — Active Session Tracking & Remote Revocation (`FIN-P05-S05`, 2026-12-14)
- Created `user_sessions` migration, `UserSession` model (`BelongsToUser`), `UserSessionPolicy`, `SessionManagerService` (5-min throttled `last_active_at` touch, device label parsing, token/web credential invalidation), `TrackAndVerifyUserSession` middleware, and `SessionController` (`GET /api/v1/auth/sessions`, `DELETE /sessions/others` requiring `current_password`, `DELETE /sessions/{id}`).
- Wired session recording into `AuthController` and added `SessionManagementTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `35/35` Pest passing).

### Added — Password Recovery, Authenticated Change & Email Verification (`FIN-P05-S04`, 2026-12-14)
- Implemented `PasswordController` (`/api/v1/auth/forgot-password` anti-enumeration `200`, `/reset-password` with token revocation, `PUT /password` rejecting identical reuse) and `EmailVerificationController` (signed `GET /email/verify/{id}/{hash}` and throttled `POST /email/verification-notification`).
- Added queued `ResetPasswordNotification` and `VerifyEmailNotification` formatting SPA links, plus `PasswordAndVerificationTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `32/32` Pest passing).

### Added — Sanctum Auth Endpoints & Rate Limiting (`FIN-P05-S03`, 2026-12-14)
- Implemented `AuthController` (`POST /api/v1/auth/register`, `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`), `RegisterRequest`, `LoginRequest`, `UserResource`, and `UserRegistered` event.
- Enforced case-insensitive email normalization, strong password policy (`10+` chars mixed case/number/symbol), anti-enumeration generic `401 INVALID_CREDENTIALS`, `403 ACCOUNT_DEACTIVATED`, `5/min` brute-force `429` lockout with `Retry-After`, SPA session regeneration/invalidation, and Bearer token issuance/revocation.
- Added `AuthTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `28/28` Pest passing).

### Added — Identity Schema, Models, Provisioning & `BelongsToUser` Scope (`FIN-P05-S02`, 2026-12-14)
- Added `users` identity columns (`public_id`, `status`, `last_login_at`) and created `user_profiles`, `financial_profiles`, `user_settings`, and `onboarding_progress` migrations with strict InnoDB foreign keys and `UNIQUE(user_id)`.
- Implemented `App\Shared\Traits\BelongsToUser` global tenant scope (`finora_tenant`) with auto-assignment on create and explicit `withoutTenantScope()` escape hatch.
- Implemented `App\Domains\Identity\Models\{User, UserProfile, FinancialProfile, UserSetting, OnboardingProgress}`, factories, and atomic `UserProvisioningService` (`DB::transaction()`).
- Added `TenantScopeTest.php` (`composer quality`: Pint, Larastan L6 `0` err, `24/24` Pest passing).

### Added — ISO Reference Catalogs & Cached Endpoints (`FIN-P05-S01`, 2026-12-13)
- Created `currencies` (`CHAR(3)` PK) and `countries` (`CHAR(2)` PK, FK `default_currency_code -> currencies.code ON DELETE RESTRICT`) migrations and Eloquent models in `App\Domains\Reference\Models\{Currency, Country}`.
- Created idempotent `CurrencySeeder` (`48` ISO-4217 currencies covering `0`, `2`, and `3` decimal digits including `LKR`, `USD`, `JPY`, `KWD`) and `CountrySeeder` (`53` ISO-3166-1 alpha-2 countries with default currency, FY start, locale, and timezone), wired into `DatabaseSeeder`.
- Implemented `App\Domains\Reference\Http\Controllers\ReferenceController` exposing public read-only cached (`24h` TTL) `GET /api/v1/reference/{currencies,countries,timezones}` endpoints with `?search=` filtering and `throttle:60,1`.
- Added `backend/tests/Feature/Api/V1/ReferenceTest.php` (`composer quality`: Pint pass, Larastan L6 `0` errors, `21/21` Pest tests passing); updated `docs/API_SPECIFICATION.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P05-S02`).

### Completed — PHASE 04 Sign-Off & Full-Stack Handshake Verification (`FIN-P04-S11`, 2026-12-13)
- Added `/system-status` diagnostic route and `frontend/src/modules/dashboard/views/SystemStatusView.vue` (plus `SystemStatusView.spec.ts`) calling live `GET /api/v1/health` and `ensureCsrfCookie()` inside `<AppShell>` with zero mock data, aligned `frontend/src/types/api.ts` envelope (`success: true`/`false`) with `ApiResponder`.
- Verified live Vite dev proxy (`http://localhost:5173`) -> Laravel (`http://127.0.0.1:8000`): `/api/v1/health` (`200 OK` + `X-Request-Id`), `/sanctum/csrf-cookie` (`204 No Content` + `XSRF-TOKEN` & `finora-session` cookies), and strict CORS origin enforcement.
- Verified `php artisan migrate:fresh --env=testing`, backend `composer quality` (`16/16` Pest / `103` assertions, Pint + Larastan L6 `0` errors), and frontend `npm run quality` (`vue-tsc`, `eslint` `0` err/`0` warn, `32/32` Vitest, `vite build`).
- Updated `README.md` with verified local startup & quality commands, signed off **PHASE 04 (`11 / 11` steps complete, `41 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md`, and advanced Next Recommended Prompt to `FIN-P05-S01`.

### Added — `FinDataTable`, Feedback Primitives & Typed Axios `/api/v1` Client (`FIN-P04-S10`, 2026-12-13)
- Created `frontend/src/types/api.ts` (`ApiSuccessResponse<T>`, `ApiPaginatedResponse<T>`, `ApiErrorResponse`, `ValidationErrors`, `FinoraApiError`) and `frontend/src/services/api/client.ts` (Axios `/api/v1` client with `withCredentials`, `withXSRFToken`, `ensureCsrfCookie()`, `withIdempotencyKey()`, `registerUnauthorizedHandler()`, and response interceptor normalizing `422`/`401`/`429`/network errors without swallowing errors or coercing monetary strings).
- Created `frontend/src/stores/toast.ts` (`useToastStore`) and mounted `FinToastStack.vue` globally in `frontend/src/App.vue` (`aria-live="polite"`, auto-dismiss with pause-on-hover).
- Built `FinDataTable.vue` (sortable headers, multi-row selection, right-aligned `fin-tabular` numeric columns, loading skeleton, empty slot, pagination footer), `FinSkeleton.vue`, `FinEmptyState.vue`, and `FinErrorBanner.vue` (displaying `request_id` + Retry), exported via `frontend/src/components/ui/index.ts`.
- Added `client.spec.ts` and `DataTableAndFeedback.spec.ts` (`30/30` Vitest tests passing; `npm run quality` green) and updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S11`).

### Added — Core Vue 3 UI Primitives & Focus-Trapped Overlays (`FIN-P04-S09`, 2026-12-13)
- Created `frontend/src/composables/useFocusTrap.ts` implementing WCAG 2.1 AA Tab/Shift+Tab focus containment, `Escape` handling, and triggering-element focus restoration.
- Built 15 reusable Finora UI primitives in `frontend/src/components/ui/` + barrel `index.ts`: `FinCard`, `FinMetricStrip` (with `fin-tabular` & `privacyBlur` masking), `FinBadge`, `FinProgressBar`, `FinTabs`, `FinProgressiveSection` (auto-expands when `hasPopulatedData === true`), `FinButton` (loading lock), `FinInput`, `FinTextarea`, `FinSelect`, `FinCheckbox`, `FinDatePicker` (strict `YYYY-MM-DD` strings without UTC `Date` drift), `FinModal`, `FinDrawer`, and `FinConfirmDialog` (financial impact summary + `high-risk` typed `confirmPhrase` guard).
- Added `frontend/tests/unit/components/ui/Primitives.spec.ts` (`21/21` Vitest tests passing; `npm run quality` green) and updated `docs/DESIGN_SYSTEM.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S10`).

### Added — Pure Vue 3 Dashtreme App Shell (`FIN-P04-S08`, 2026-12-13)
- Created `frontend/src/layouts/{navigation.ts,AppShell.vue,AppSidebar.vue,AppTopbar.vue,AppFooter.vue,ThemeSwitcherDrawer.vue,BackToTopButton.vue,AuthLayout.vue}` with zero jQuery, zero `v-html`, full keyboard `Escape`/click-outside handling, Skip-to-Main-Content link, progressive-disclosure "More Tools" sidebar accordion, scroll-aware topbar, Privacy-Blur toggle, 15+1 Theme Switcher drawer, and `<FinBrandLogo>` integration.
- Wired `HomePlaceholderView.vue` into `<AppShell>` and added `tests/unit/layouts/AppShell.spec.ts` (`11/11` Vitest tests passing; `npm run quality` green); updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S09`).

### Added — Dashtreme Tokens, Icon Fonts & 15+1 Theme Engine (`FIN-P04-S07`, 2026-12-13)
- Copied audited Dashtreme static assets (`bg-themes/1.png`–`6.png`, `Material-Design-Iconic-Font`, `Simple-Line-Icons`, `FontAwesome` `.woff2`/`.woff`, and 10 SVG locale flags) into `frontend/src/assets/` with MIT attribution in `frontend/THIRD_PARTY_LICENSES.md` (zero legacy jQuery or external placeholder URLs).
- Created `frontend/src/styles/{tokens,themes,icons,dashtreme-core}.css` implementing `--fin-*` dark glass & High-Contrast Light Mode tokens, `.fin-tabular`, accessible `:focus-visible` rings, 15+1 themes, and `prefers-reduced-motion`.
- Implemented full `useUiStore` (`theme1`–`theme15` + `theme-light`, invalid fallback, `privacyBlur`, `sidebarCollapsed`, `mobileSidebarOpen`, `themeDrawerOpen`, `localStorage` persistence & `document.body` sync) + `tests/unit/stores/ui.spec.ts` (`7/7` Vitest passed; `npm run quality` green).
- Updated `docs/DESIGN_SYSTEM.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S08`).

### Added — Vue 3 + TypeScript + Vite SPA Scaffold (`FIN-P04-S06`, 2026-12-10)
- Scaffolded `frontend/` with Vue 3 (`^3.5.13`), TypeScript (`strict`, `noUncheckedIndexedAccess`, `noImplicitOverride`), Vite 6 (dev proxy for `/api` & `/sanctum`), Pinia 3, Vue Router 4, Axios, Tailwind CSS, self-hosted `@fontsource/roboto`, ESLint (`vue/no-v-html: error`, `no-explicit-any: error`), Prettier, and Vitest + Vue Test Utils.
- Created modular `frontend/src/` skeleton, `types/money.ts` (`DecimalString`, `MonetaryValue`, `ExperienceMode`, `ThemeId`), `stores/ui.ts`, `router/index.ts`, `App.vue`, and `tests/unit/smoke.spec.ts` (`npm run quality` passing: `vue-tsc`, `eslint`, `3/3` Vitest, `vite build`).
- Updated `README.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S07`).

### Added — Private Storage, Queue Lanes, Distributed Locks & Health Endpoint (`FIN-P04-S05`, 2026-12-10)
- Configured 6 named queue lanes (`critical-ledger`, `notifications`, `imports`, `exports`, `ai`, `default`) with `after_commit => true` and MySQL `job_batches`/`failed_jobs` defaults in `backend/config/queue.php`, plus `backend/storage/app/private/.gitkeep`.
- Created `App\Shared\Services\DistributedLockService` (`finora:lock:` prefix + `ledgerKeyForUser` helper) and `App\Shared\Http\Controllers\HealthController` (`GET /api/v1/health` checking DB + private storage without leaking sensitive internals, returning `200` or `503`).
- Added `HealthEndpointTest.php` and `DistributedLockServiceTest.php` (`composer quality`: Pint pass, Larastan L6 0 errors, 16/16 Pest tests / 103 assertions); documented `/api/v1/health` in `docs/API_SPECIFICATION.md` and updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S06`).

### Added — Base `/api/v1` Envelopes, RequestId Middleware & Exception Handler (`FIN-P04-S04`, 2026-12-10)
- Created `App\Shared\Enums\ErrorCode` (18 canonical domain & HTTP error codes), `App\Shared\Exceptions\FinoraDomainException`, `App\Shared\Http\Middleware\AttachRequestId` (strict header sanitization preventing log injection + `Log::withContext`), and `App\Shared\Http\ApiResponder` (`ok`, `created`, `accepted`, `paginated`, `error`).
- Wired `AttachRequestId` globally to `api` middleware and registered structured JSON renderers in `backend/bootstrap/app.php` for `FinoraDomainException`, `ValidationException` (`422`), `AuthenticationException` (`401`), `AuthorizationException` (`403`), `ModelNotFoundException`/`NotFoundHttpException` (`404`), `ThrottleRequestsException` (`429`), and sanitized fallback `500` when `APP_DEBUG=false`.
- Added 7 Pest feature tests in `backend/tests/Feature/Shared/ApiEnvelopeTest.php` (`composer quality`: Pint pass, Larastan L6 0 errors, 12/12 Pest tests / 73 assertions); aligned `docs/API_SPECIFICATION.md` and updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S05`).

### Added — Backend Quality Suite & Pest Harness (`FIN-P04-S03`, 2026-12-10)
- Installed `pestphp/pest v4.7.8`, `pestphp/pest-plugin-laravel v4.1.0`, `pestphp/pest-plugin-arch v4.0.2`, and `larastan/larastan v3.16.0` (`phpstan 2.4.0`) in `backend/`.
- Configured `backend/pint.json` (`declare_strict_types`, ordered imports, strict comparison), `backend/phpstan.neon` (Level 6), `backend/tests/Pest.php` (`RefreshDatabase` on Feature tests against MySQL `finora_testing`), `backend/.env.testing`, and `composer lint` / `lint:fix` / `analyse` / `test` / `quality` scripts.
- Added `MoneyDecimalPrecisionTest.php` verifying `Brick\Money\Money` exact decimal precision (`0.10 + 0.20 === '0.30'` and `100.00 / 3` = `['33.34', '33.33', '33.33']`); updated `docs/TESTING_STRATEGY.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S04`).

### Added — Laravel Modular Monolith Backend Scaffold (`FIN-P04-S02`, 2026-12-10)
- Scaffolded `backend/` with `laravel/laravel v13.11.0` (`laravel/framework v13.46.0`), `laravel/sanctum v4.5.0`, and `brick/money 0.15.2` (zero security advisories).
- Configured PSR-4 autoloading for `App\Domains\` and `App\Shared\`, strict InnoDB/UTF8mb4 MySQL config, UTC timezone, private non-public disk (`Storage::disk('private')`), credentialed CORS bound to `FRONTEND_URL`, `Model::shouldBeStrict(!isProduction())`, Sanctum stateful API middleware, `/api/v1/health` probe, and MySQL `finora_testing` PHPUnit configuration.
- Created local `finora` and `finora_testing` databases, ran baseline migrations (`users`, `cache`, `jobs`, `personal_access_tokens`), and verified `php artisan test` (`3` tests, `10` assertions passing).
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S03`).

### Added — Monorepo Workspace Layout & Editor Standards (`FIN-P04-S01`, 2026-12-10)
- Created `.editorconfig` enforcing UTF-8, LF line endings, 4-space PHP indentation, and 2-space TypeScript/Vue/JSON/YAML indentation.
- Created monorepo workspace placeholders (`backend/.gitkeep`, `frontend/.gitkeep`, `scripts/.gitkeep`) and added `*.sql` / `*.sql.gz` local dump exclusions to `.gitignore`.
- Updated `README.md` with verified local toolchain prerequisites, XAMPP `php.ini` (`extension=intl`) note, and `finora` / `finora_testing` database provisioning SQL; updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P04-S02`).

### Completed — PHASE 03 Sign-Off & Complete Vue Route Map (`FIN-P03-S10`, 2026-12-10)
- Appended Part 10 to `docs/DESIGN_SYSTEM.md` defining the complete Vue Router 4 route hierarchy (`requiresAuth`, `guestOnly`, `requiresFreshAuth`) covering all 16 product modules + Auth/Onboarding/Ledger/Portability, 13 primary screen wireframe summaries, and the canonical shared `Fin*` UI component inventory.
- Signed off **PHASE 03 (`10 / 10` steps complete, `30 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P04-S01` (Monorepo Code Scaffolding).

### Added — WCAG 2.1 AA Accessibility Standard (`FIN-P03-S09`, 2026-12-10)
- Appended Part 9 to `docs/DESIGN_SYSTEM.md` remediating Dashtreme's `:focus { outline: 0 }` defect with `:focus-visible` rings, defining bright-gradient dark glass scrims, skip-link & semantic landmarks, `useFocusTrap()` composable, `aria-live` polite/assertive regions, Privacy-Blur `"Balance hidden"` screen-reader law, `prefers-reduced-motion` support, and keyboard/Vitest ARIA checklists.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S10`).

### Added — Interaction States & Destructive Confirmations (`FIN-P03-S08`, 2026-12-10)
- Appended Part 8 to `docs/DESIGN_SYSTEM.md` specifying `FinSkeleton` (no blocking `pace.js`), `FinEmptyState` (3 variants), `FinErrorBanner` (`X-Request-Id` + safe Retry, zero raw traces), `FinToastStack` / `useToast()`, and two-tier `FinConfirmDialog` with mandatory plain-language financial/ledger reversal impact summaries.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S09`).

### Added — Chart.js v4 & FullCalendar Vue 3 Visual Guidelines (`FIN-P03-S07`, 2026-12-10)
- Appended Part 7 to `docs/DESIGN_SYSTEM.md` defining `FinLineChart`, `FinBarChart`, `FinDoughnutChart` (strict Top-6 + "Other" cap), theme-reactive colorblind-safe palettes, Privacy-Blur & empty-state handling, and `FinFinancialCalendar` (`@fullcalendar/vue3`, auto List/Agenda `< 640px`, escaped event chips).
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S08`).

### Added — Data Display Primitives Specification (`FIN-P03-S06`, 2026-12-10)
- Appended Part 6 to `docs/DESIGN_SYSTEM.md` specifying `FinCard`, `FinMetricStrip` (Dashtreme `.row-group`), `FinDataTable` (right-aligned `tabular-nums`, sticky headers, mobile scroll/card modes, zero `v-html`), `FinMoneyDisplay` (exact `DecimalString` + foreign subtitle + Privacy-Blur), `FinBadge`, `FinProgressBar` (80%/100% overflow), `FinTabs`, and `FinAccordion`.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S07`).

### Added — Financial Form Controls Specification (`FIN-P03-S05`, 2026-12-10)
- Appended Part 5 to `docs/DESIGN_SYSTEM.md` specifying `FinInput`, `FinTextarea`, `FinSelect`, `FinCheckbox`/`FinRadio` (Dashtreme `.icheck-material-*`), `FinMoneyInput` (`DecimalString` + paste sanitizer + ISO scale), `FinCurrencySelect`, `FinSplitBalancer`, timezone-safe `FinDatePicker` (`YYYY-MM-DD`), `FinRecurrencePicker`, `422` error binding, security `autocomplete` attributes, and mandatory Vitest cases.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S06`).

### Added — Progressive Disclosure UX Patterns (`FIN-P03-S04`, 2026-12-10)
- Appended Part 4 to `docs/DESIGN_SYSTEM.md` defining `FinProgressiveSection.vue` (auto-expand when editing populated records, zero silent field drop), `useExperienceMode()` composable, 7 Dual-Mode Entry patterns (Transactions, Income, Budgets, Loans/Gold Pawn, Assets, Gig/Vehicle Activities, What-If Sandbox with persistent `SANDBOX MODE` banner), and static localized `FinHelpPopover` financial explanations.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S05`).

### Added — Responsive Dashtreme App Shell & Navigation (`FIN-P03-S03`, 2026-12-10)
- Appended Part 3 to `docs/DESIGN_SYSTEM.md` defining the collapsible 250px sidebar & 5-group 16-module IA (≤2 clicks), scroll-aware 60px topbar (`Ctrl+K`, Quick-Add, Privacy-Blur toggle, Bell, Language, Secure Logout), 260px Theme Switcher Drawer, `BackToTopButton`, responsive breakpoints down to `360px`, and Vue 3 shell component contracts.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S04`).

### Added — Color, Typography & 15+1 Theme Design Tokens (`FIN-P03-S02`, 2026-12-10)
- Appended Part 2 to `docs/DESIGN_SYSTEM.md` defining `--fin-*` CSS custom properties for Dashtreme Dark Glass (`theme1`–`theme15`) and High-Contrast Light Mode (`theme-light`) meeting WCAG 2.1 AA contrast, self-hosted `@fontsource/roboto` typography + mandatory `tabular-nums`, spacing/radii/z-index scales, and Tailwind `@layer` coexistence rules.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S03`).

### Added — Dashtreme UI Reference Audit & Asset Migration Plan (`FIN-P03-S01`, 2026-12-10)
- Created `docs/DESIGN_SYSTEM.md` (Part 1) auditing all 9 HTML pages, MIT license (`Codervent`), layout geometry/breakpoints (`250px`/`60px`/`260px`/`24rem`), Keep/Refactor/Discard asset plan (eliminating legacy jQuery/Bootstrap 4/Chart.js v2 CVEs and external placeholder URLs), and Dashtreme-to-Vue 3 class mapping.
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P03-S02`).

### Completed — PHASE 02 Sign-Off & Schema Normalization Audit (`FIN-P02-S10`, 2026-12-10)
- Audited all Phase 02 artifacts (`docs/ARCHITECTURE.md`, `docs/DECISION_LOG.md`, `docs/DATABASE_SCHEMA.md`, `docs/API_SPECIFICATION.md`) across all 19 repository Markdown files: `89` unique normalized MySQL 8.0 `InnoDB` tables, `217/217` foreign keys verified (`0` broken), `0` `FLOAT`/`DOUBLE` column definitions, `ADR-001`–`ADR-016` all `Accepted`, `139/139` relative links valid, and PII-redacted columns explicitly flagged.
- Signed off **PHASE 02 (`10 / 10` steps complete, `20 / 259` cumulative)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P03-S01`.

### Added — Security, Tenant Isolation, Concurrency & Audit Architecture (`FIN-P02-S09`, 2026-12-10)
- Appended Part 4 (Section 6) to `docs/ARCHITECTURE.md` defining 3-layer tenant isolation (`BelongsToUser` + Policies + user-scoped `Rule::exists`), ascending `id` `lockForUpdate()` deadlock prevention, append-only `audit_logs` & zero-secret logging law, private document upload threat model, AI PII redaction/read-only defense, and OWASP Top 10 / ASVS Level 2 control mapping.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S10`).

### Added — Versioned `/api/v1` REST API Specification (`FIN-P02-S08`, 2026-12-10)
- Created `docs/API_SPECIFICATION.md` defining `/api/v1` envelopes (single, paginated/cursor, `202 Accepted` async jobs, structured error), decimal-string monetary transport, `Idempotency-Key` 24h replay/conflict contract, 14 canonical domain error codes, rate-limiting tiers, and complete 16-module route prefix catalog.
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S09`).

### Added — Planning, Vehicles, Documents, Automation, AI & Portability Schema (`FIN-P02-S07`, 2026-12-10)
- Appended Part 4 (26 tables, #64–#89) and Complete Table-of-Tables Summary to `docs/DATABASE_SCHEMA.md` covering isolated What-If Scenarios, Income Activities & full Vehicle Maintenance/Service/Component rules, Private Documents Vault + polymorphic attachments + access logs, Saved Reports/Exports, Notifications/Automation, Guardrailed AI, and Data Portability (`89` total normalized MySQL 8.0 tables).
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S08`).

### Added — Liabilities, Gold Pawn, Assets, Calendar & Goals Schema (`FIN-P02-S06`, 2026-12-10)
- Appended Part 3 (19 tables, #45–#63) to `docs/DATABASE_SCHEMA.md` covering Liabilities, Gold Pawn pledges/items/renewals, Debt Receivables, Assets/Valuations/Investments/Lots/Net Worth Snapshots, prospectively versioned Recurring Schedules/Occurrences, and multi-account Savings Goals.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S07`).

### Added — Categories, Transactions, Income, Expenses & Budgets Schema (`FIN-P02-S05`, 2026-12-10)
- Appended Part 2 (25 tables, #20–#44) to `docs/DATABASE_SCHEMA.md` covering Categories/Tags/Rules, Transactions/Splits/Templates/Revisions/CSV Imports, Gross-to-Net Income, Merchants/Expenses/Subscriptions/Shared Reimbursements/Limits, and decoupled virtual Budgeting/Envelopes.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S06`).

### Added — Identity, Ledger & Financial Accounts MySQL Blueprint (`FIN-P02-S04`, 2026-12-10)
- Created `docs/DATABASE_SCHEMA.md` (Part 1) specifying 19 MySQL 8.0 `InnoDB` tables across Reference/Identity, Multi-Currency/Ledger, and Financial Accounts with strict `DECIMAL(19,4)`/`DECIMAL(24,10)` types, check constraints, `ON DELETE RESTRICT` financial history protection, and tenant-leading composite indexes.
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S05`).

### Added — Vue 3 + TypeScript SPA Architecture ADRs (`FIN-P02-S03`, 2026-12-10)
- Appended `ADR-012` through `ADR-016` (`Accepted`) to `docs/DECISION_LOG.md` locking `<script setup lang="ts">` + strict `DecimalString` typing, Pinia store topology, Vue Router 4 guards + lazy chunks, typed Axios `/api/v1` client with Sanctum CSRF & automatic `Idempotency-Key`, and pure Vue 3 Dashtreme adaptation without jQuery (`vue-chartjs`, `@fullcalendar/vue3`, zero `v-html`).
- Appended Part 3 (Section 5) to `docs/ARCHITECTURE.md` documenting `frontend/src/` structure, theme/privacy-blur sync, and interceptor contracts.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S04`).

### Added — Backend Stack, Decimal Math, Queue & Storage ADRs (`FIN-P02-S02`, 2026-12-10)
- Appended `ADR-006` through `ADR-011` (`Accepted`) to `docs/DECISION_LOG.md` locking `brick/money` + `ext-bcmath`, MySQL 8.0 strict mode, Sanctum SPA cookie + mobile token auth, 6 Redis queue lanes, tenant-namespaced versioned caching, and private non-public document storage.
- Appended Part 2 (Section 4) to `docs/ARCHITECTURE.md` detailing queue lanes, `finora:u:{user_id}:...` cache invalidation, and `finora:lock:ledger:u:{user_id}` lock budgets.
- Updated `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S03`).

### Added — Modular Monolith Domain Boundaries (`FIN-P02-S01`, 2026-12-10)
- Created `docs/ARCHITECTURE.md` (Part 1) defining the canonical monorepo directory tree, 20 backend `App\Domains\*` namespaces mapping all 16 modules and 12 cross-cutting systems, `App\Shared\` primitives, strict inter-domain dependency matrix (read-only `Planning` & `Intelligence`), synchronous ACID vs. `afterCommit()` rules, and mandatory 3-step controller security pipeline.
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (`Next: FIN-P02-S02`).

### Completed — PHASE 01 Sign-Off & Consistency Audit (`FIN-P01-S10`, 2026-12-10)
- Completed formal cross-document consistency audit across all 16 root and `docs/` Markdown files (`110/110` relative links valid, `0` broken; `29` verified financial math test vectors `TV-01`–`TV-29`; `18` balanced double-entry event templates; `6` negative temporal/isolation scenarios `NT-01`–`NT-06`; `6` localization boundary cases `LOC-01`–`LOC-06`; `5` baseline ADRs `ADR-001`–`ADR-005`).
- Resolved `Budget Rollover` enum alignment in `FINORA_PROJECT_GLOSSARY.md` (`reset`, `carry_surplus`, `carry_deficit_and_surplus`, `sweep_surplus_to_goal`) to match `FINORA_MASTER_MODULES.md`, `docs/PROGRESSIVE_DISCLOSURE_MATRIX.md`, and `docs/FINANCIAL_RULES.md`.
- Signed off **PHASE 01 (`10 / 10` steps complete)** in `docs/IMPLEMENTATION_STATUS.md` and advanced Next Recommended Prompt to `FIN-P02-S01`.

### Added — Master QA & Financial Verification Strategy (`FIN-P01-S09`, 2026-12-10)
- Created `docs/TESTING_STRATEGY.md` establishing Finora's 5-layer test pyramid (Pure Financial Math Unit, Ledger/Concurrency Integration, API Feature & Cross-Tenant Security, Vitest Frontend Component, Playwright E2E), dedicated MySQL `finora_testing` policy (no SQLite), exact decimal string equality law, reusable financial invariant helpers (`assertLedgerBalanced`, `assertAccountMatchesLedger`, `assertScenarioZeroLedgerMutation`), 5-point Cross-Tenant IDOR Security Checklist, Pint/Larastan Level 6+/`vue-tsc`/ESLint static gates, and full `FINANCIAL_RULES.md` coverage cross-check.
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S09` complete and advancing Next Recommended Prompt to `FIN-P01-S10`).

### Added — Internationalization, Regional Financial Year & Non-Hardcoding Rules (`FIN-P01-S08`, 2026-12-10)
- Created `docs/LOCALIZATION_SPEC.md` defining ISO-4217 / ISO-3166-1 / BCP-47 / IANA timezone standards, strict allow-list validation, zero hardcoded country financial rules (Principle #9), configurable Financial Year & Q1–Q4 resolution algorithm, UTC timestamp vs. timezone-independent `DATE` storage law, Feb 29 leap-year recurrence clamping, `Intl.NumberFormat` currency formatting, RTL CSS logical property guidelines, and 6 boundary test cases (`LOC-01`–`LOC-06`).
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S08` complete and advancing Next Recommended Prompt to `FIN-P01-S09`).

### Added — Historical Immutability, Schedule Versioning & Scenario Isolation (`FIN-P01-S07`, 2026-12-10)
- Appended Part 5 (Section 11) to `docs/FINANCIAL_RULES.md` defining the `schedule_occurrences` state machine (`upcoming -> due -> overdue -> completed | skipped`), `single_occurrence_override` vs. `prospective_version_split` edit confirmation semantics, non-destructive schedule deletion, closed budget period recalculation audit policy, strict read-only What-If Scenario Sandbox & `"SANDBOX SIMULATION"` UX contract, read-only AI authority boundary (`ScenarioSimulatorService` and `App\Domains\Intelligence\*` isolated from `LedgerPostingService`), and 6 negative test scenarios (`NT-01`–`NT-06`).
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S07` complete and advancing Next Recommended Prompt to `FIN-P01-S08`).

### Added — Net Worth, Asset Valuation & Cost-Center Formulas (`FIN-P01-S06`, 2026-12-10)
- Appended Part 4 (Sections 8–10) to `docs/FINANCIAL_RULES.md`, completing the authoritative financial rules specification with Anti-Double-Counting Net Worth & Liquid Net Worth formulas, historical point-in-time reconstruction, non-destructive `asset_valuations`, Straight-Line & Declining-Balance depreciation with salvage floor, `FIFO` & `Weighted Average` investment cost basis, anti-double-counting Vehicle/Activity Cost-Center unit economics (`cost/km`, `maintenance reserve/km`, `net profit/hr`), executive financial health ratios with zero-denominator guardrails, and 8 verified numerical test vectors (`TV-22`–`TV-29`).
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S06` complete and advancing Next Recommended Prompt to `FIN-P01-S07`).

### Added — Loan, Lease & Gold Pawn Interest Specifications (`FIN-P01-S05`, 2026-12-10)
- Appended Part 3 (Sections 6–7) to `docs/FINANCIAL_RULES.md` specifying all 4 day-count conventions (`ACT/365`, `ACT/360`, `30/360`, `WHOLE_MONTHS`), all 9 interest calculation conventions (Simple, Compound, Fixed/Zero, Reducing-Balance EMI with final-installment rounding adjustment, Flat-Rate with mandatory EAR/IRR disclosure, Daily, Monthly, Annual, Custom Tiered), repayment waterfall & partial-payment guard, advance prepayment modes, early settlement payoff formula, symmetrical `Money Lent to Others` rules, Gold Pawn collateral/renewal/redemption/tiered-overdue lifecycle, PII redaction notes, and 9 verified numerical test vectors (`TV-13`–`TV-21`).
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S05` complete and advancing Next Recommended Prompt to `FIN-P01-S06`).

### Added — Double-Entry Ledger Posting Matrix (`FIN-P01-S04`, 2026-12-10)
- Appended Part 2 (Sections 4–5) to `docs/FINANCIAL_RULES.md` defining the 5 canonical ledger classifications, 10 auto-provisioned per-user system ledger accounts, zero-sum & tenant-isolation posting invariants, archival/reconciled guards, immutable void/reversal/edit-replacement mechanics, and complete balanced Debit/Credit posting templates for all 18 financial event types (with Account Balance, Income Statement, Cash Flow, and Net Worth impacts).
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S04` complete and advancing Next Recommended Prompt to `FIN-P01-S05`).

### Added — Monetary Precision, Rounding & Multi-Currency FX Specification (`FIN-P01-S03`, 2026-12-10)
- Created `docs/FINANCIAL_RULES.md` (Part 1: Sections 1–4) defining MySQL decimal storage standards (`DECIMAL(19,4)`, `DECIMAL(24,10)`, `DECIMAL(10,6)`), backend-only `bcmath` computation rules, canonical string-backed JSON monetary contract, strict input validation security rules, Commercial `HALF_UP` rounding, Largest Remainder Method split allocation, deterministic 6-step FX lookup fallback order (never defaulting to `1.0`), frozen historical FX snapshots, cross-currency transfer FX variance handling, base-currency change workflow, and 12 verified numerical test vectors (`TV-01`–`TV-12`).
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S03` complete and advancing Next Recommended Prompt to `FIN-P01-S04`).

### Added — Personas & Progressive Disclosure Matrix (`FIN-P01-S02`, 2026-12-10)
- Created `docs/PROGRESSIVE_DISCLOSURE_MATRIX.md` defining 5 primary user personas (plus Future Household Collaborator architectural readiness), 9 Core User Questions mapping, non-destructive `experience_mode` (`essential`, `balanced`, `advanced`) rules, Data-Presence Visibility Rule, Privacy-Blur Toggle specification, summary-first Gig Worker entry law, and the complete 16-module progressive disclosure matrix.
- Updated `docs/PROJECT_CONTEXT.md` and `docs/IMPLEMENTATION_STATUS.md` (marking `FIN-P01-S02` complete and advancing Next Recommended Prompt to `FIN-P01-S03`).

### Added — Living Context Governance (`FIN-P01-S01`, 2026-12-10)
- Created `docs/PROJECT_CONTEXT.md` establishing product identity, locked stack, 15 product principles, repository layout, living documentation index, Fresh-Session Reading Order, and Conflict Escalation Protocol.
- Created `docs/DECISION_LOG.md` with standard ADR template, conflict escalation rules, and baseline accepted ADRs (`ADR-001` through `ADR-005`).
- Updated `docs/IMPLEMENTATION_STATUS.md` with completed/pending/blocked tracking sections, marking `FIN-P01-S01` complete and advancing Next Recommended Prompt to `FIN-P01-S02`.

### Added — Master Planning Baseline (2026-12-10)
- Configured workspace repository structure, moving Dashtreme HTML/CSS reference template into `design-reference/dashtreme-master/` and adding `.gitignore` exclusions for `INSTRUCTION_PROMPTS.md` and `design-reference/`.
- Authored master planning suite:
  - `README.md`
  - `FINORA_PRODUCT_VISION.md`
  - `FINORA_MASTER_MODULES.md`
  - `FINORA_IMPLEMENTATION_ROADMAP.md`
  - `FINORA_DEPENDENCY_MAP.md`
  - `FINORA_TECHNICAL_REQUIREMENTS.md`
  - `FINORA_FINANCIAL_DOMAIN_MODEL.md`
  - `FINORA_PROJECT_GLOSSARY.md`
  - `docs/IMPLEMENTATION_STATUS.md`
- Generated private master execution manual `INSTRUCTION_PROMPTS.md` covering all 25 phases (`FIN-P01-S01` through `FIN-P25-S10`).
