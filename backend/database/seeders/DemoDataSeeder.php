<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Accounts\Enums\AccountType;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Services\AccountManagementService;
use App\Domains\Activities\Enums\ActivityStatus;
use App\Domains\Activities\Enums\ActivityType;
use App\Domains\Activities\Models\FuelLog;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Activities\Models\OdometerLog;
use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Services\ActivitySummaryService;
use App\Domains\Activities\Services\VehicleMaintenanceService;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Models\InvestmentHolding;
use App\Domains\Assets\Services\AssetManagementService;
use App\Domains\Assets\Services\InvestmentPortfolioService;
use App\Domains\Assets\Services\NetWorthEngineService;
use App\Domains\Automation\Models\AutomationRule;
use App\Domains\Automation\Models\ScheduledReportSubscription;
use App\Domains\Automation\Services\ReminderDispatcherService;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Models\BudgetAllocation;
use App\Domains\Budgets\Models\BudgetEnvelope;
use App\Domains\Budgets\Models\BudgetPeriod;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Services\RecurringScheduleService;
use App\Domains\Categories\Enums\CategoryDomainType;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Models\Tag;
use App\Domains\Documents\Models\DocumentAttachment;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Expenses\Enums\SubscriptionBillingCycle;
use App\Domains\Expenses\Enums\SubscriptionStatus;
use App\Domains\Expenses\Models\Merchant;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Services\GoalContributionService;
use App\Domains\Goals\Services\GoalManagementService;
use App\Domains\Identity\Models\User;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Intelligence\Services\FinancialInsightsGeneratorService;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\PawnItem;
use App\Domains\Liabilities\Models\PawnPledge;
use App\Domains\Liabilities\Services\LiabilityManagementService;
use App\Domains\Planning\Models\FinancialScenario;
use App\Domains\Planning\Models\ScenarioAdjustment;
use App\Domains\Planning\Services\SafetyMarginService;
use App\Domains\Reports\Models\SavedReportPreset;
use App\Domains\Reports\Services\ReportExportService;
use App\Domains\Transactions\DTOs\CreateTransactionDto;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Services\TransactionPostingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CurrencySeeder::class);

        $users = User::query()->get();
        if ($users->isEmpty()) {
            $users = collect([
                User::factory()->create([
                    'name' => 'Demo User',
                    'email' => 'demo@finora.app',
                    'password' => bcrypt('password'),
                ]),
            ]);
        }

        foreach ($users as $user) {
            $this->seedForUser($user);
        }
    }

    private function seedForUser(User $user): void
    {
        $currency = $user->financialProfile?->base_currency_code ?? 'LKR';
        $today = CarbonImmutable::today();

        // 1. Financial Accounts
        $accountService = app(AccountManagementService::class);
        $checking = FinancialAccount::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('name', 'Commercial Bank Checking')
            ->first();

        if ($checking === null) {
            $checking = $accountService->create($user, [
                'name' => 'Commercial Bank Checking',
                'account_type' => AccountType::BANK->value,
                'currency_code' => $currency,
                'opening_balance' => '350000.0000',
                'opening_balance_date' => $today->subDays(30)->format('Y-m-d'),
                'institution_name' => 'Commercial Bank',
                'include_in_net_worth' => true,
                'include_in_budget_pool' => true,
            ]);
        }

        $savings = FinancialAccount::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('name', 'HNB High-Yield Savings')
            ->first();

        if ($savings === null) {
            $savings = $accountService->create($user, [
                'name' => 'HNB High-Yield Savings',
                'account_type' => AccountType::SAVINGS->value,
                'currency_code' => $currency,
                'opening_balance' => '600000.0000',
                'opening_balance_date' => $today->subDays(30)->format('Y-m-d'),
                'institution_name' => 'HNB',
                'include_in_net_worth' => true,
                'include_in_budget_pool' => true,
            ]);
        }

        $cash = FinancialAccount::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('name', 'Physical Cash Wallet')
            ->first();

        if ($cash === null) {
            $cash = $accountService->create($user, [
                'name' => 'Physical Cash Wallet',
                'account_type' => AccountType::CASH->value,
                'currency_code' => $currency,
                'opening_balance' => '25000.0000',
                'opening_balance_date' => $today->subDays(30)->format('Y-m-d'),
                'include_in_net_worth' => true,
                'include_in_budget_pool' => true,
            ]);
        }

        $fd = FinancialAccount::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('name', '12-Month Fixed Deposit')
            ->first();

        if ($fd === null) {
            $fd = $accountService->create($user, [
                'name' => '12-Month Fixed Deposit',
                'account_type' => AccountType::FIXED_DEPOSIT->value,
                'currency_code' => $currency,
                'opening_balance' => '500000.0000',
                'opening_balance_date' => $today->subDays(60)->format('Y-m-d'),
                'institution_name' => 'Sampath Bank',
                'include_in_net_worth' => true,
                'include_in_budget_pool' => false,
                'metadata' => ['maturity_date' => $today->addDays(12)->format('Y-m-d')],
            ]);
        }

        // 2. Categories & Tags (reuse user's provisioned starter categories)
        $incomeCats = Category::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', CategoryDomainType::INCOME)
            ->get();
        $expenseCats = Category::query()->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('domain_type', CategoryDomainType::EXPENSE)
            ->get();

        $salaryCat = $incomeCats->first();
        $foodCat = $expenseCats->get(0);
        $utilCat = $expenseCats->get(1) ?? $foodCat;
        $transportCat = $expenseCats->get(2) ?? $foodCat;

        if ($salaryCat === null || $foodCat === null) {
            return;
        }

        Tag::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Essential'],
            ['slug' => 'essential', 'color_token' => '#10b981'],
        );
        Tag::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Tax-Deductible'],
            ['slug' => 'tax-deductible', 'color_token' => '#3b82f6'],
        );

        // 3. Transactions (only seed if user has < 3 posted transactions)
        $txService = app(TransactionPostingService::class);
        if (Transaction::query()->withoutTenantScope()->where('user_id', $user->id)->count() < 3) {
            $txService->create($user, new CreateTransactionDto(
                transactionType: TransactionType::INCOME,
                financialAccountId: $checking->id,
                transactionDate: $today->subDays(10)->format('Y-m-d'),
                amount: '220000.0000',
                description: 'Monthly Tech Salary',
                categoryId: $salaryCat->id,
                payee: 'Acme Technologies',
            ));
            $txService->create($user, new CreateTransactionDto(
                transactionType: TransactionType::EXPENSE,
                financialAccountId: $checking->id,
                transactionDate: $today->subDays(7)->format('Y-m-d'),
                amount: '18500.0000',
                description: 'Keells Supermarket Groceries',
                categoryId: $foodCat->id,
                payee: 'Keells Super',
            ));
            $txService->create($user, new CreateTransactionDto(
                transactionType: TransactionType::EXPENSE,
                financialAccountId: $checking->id,
                transactionDate: $today->subDays(4)->format('Y-m-d'),
                amount: '9200.0000',
                description: 'CEB Electricity Bill',
                categoryId: $utilCat->id,
                payee: 'CEB',
            ));
            $txService->create($user, new CreateTransactionDto(
                transactionType: TransactionType::EXPENSE,
                financialAccountId: $cash->id,
                transactionDate: $today->subDays(2)->format('Y-m-d'),
                amount: '4500.0000',
                description: 'Petrol Refill',
                categoryId: $transportCat->id,
                payee: 'Ceypetco',
            ));
            $txService->create($user, new CreateTransactionDto(
                transactionType: TransactionType::TRANSFER,
                financialAccountId: $checking->id,
                transactionDate: $today->subDays(1)->format('Y-m-d'),
                amount: '50000.0000',
                description: 'Monthly Savings Transfer',
                counterAccountId: $savings->id,
            ));
        }

        // 4. Income Sources & Expected Incomes
        $incomeSource = IncomeSource::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Primary Software Engineering Salary'],
            [
                'income_type' => 'salary',
                'stability_type' => 'fixed',
                'pay_cadence' => 'monthly',
                'default_currency_code' => $currency,
                'payer_name' => 'Acme Technologies',
                'default_financial_account_id' => $checking->id,
                'default_category_id' => $salaryCat->id,
                'expected_gross_amount' => '250000.0000',
                'expected_net_amount' => '220000.0000',
                'expected_pay_day' => 25,
                'is_active' => true,
            ],
        );

        ExpectedIncome::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'title' => 'December Salary Payout'],
            [
                'income_source_id' => $incomeSource->id,
                'expected_date' => $today->addDays(8)->format('Y-m-d'),
                'currency_code' => $currency,
                'expected_gross_amount' => '250000.0000',
                'expected_net_amount' => '220000.0000',
                'received_net_amount' => '0.0000',
                'probability_percent' => 100,
                'status' => 'expected',
            ],
        );

        // 5. Merchants & Subscriptions
        $netflixMerchant = Merchant::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'normalized_name' => 'netflix'],
            ['name' => 'Netflix', 'default_category_id' => $utilCat->id],
        );

        Subscription::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Netflix Standard'],
            [
                'merchant_id' => $netflixMerchant->id,
                'category_id' => $utilCat->id,
                'financial_account_id' => $checking->id,
                'billing_cycle' => SubscriptionBillingCycle::MONTHLY,
                'amount' => '3200.0000',
                'currency_code' => $currency,
                'start_date' => $today->subMonths(6)->format('Y-m-d'),
                'next_billing_date' => $today->addDays(4)->format('Y-m-d'),
                'cancel_reminder_days' => 3,
                'status' => SubscriptionStatus::ACTIVE,
                'auto_renew' => true,
            ],
        );

        // 6. Budgets, Period, Allocations & Envelopes
        $budget = Budget::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Monthly Household Plan'],
            [
                'methodology' => 'category',
                'cadence' => 'monthly',
                'cycle_start_day' => 1,
                'currency_code' => $currency,
                'default_rollover_mode' => 'carry_positive',
                'is_active' => true,
            ],
        );

        $period = BudgetPeriod::query()->withoutTenantScope()->firstOrCreate(
            [
                'user_id' => $user->id,
                'budget_id' => $budget->id,
                'start_date' => $today->startOfMonth()->format('Y-m-d'),
            ],
            [
                'period_label' => $today->format('F Y'),
                'end_date' => $today->endOfMonth()->format('Y-m-d'),
                'expected_income_amount' => '220000.0000',
                'total_allocated_amount' => '70000.0000',
                'status' => 'active',
            ],
        );

        BudgetAllocation::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'budget_period_id' => $period->id, 'category_id' => $foodCat->id],
            [
                'allocation_group' => 'needs',
                'planned_amount' => '45000.0000',
                'rollover_in_amount' => '0.0000',
                'rollover_mode_override' => 'carry_positive',
                'alert_threshold_percent' => 80,
            ],
        );
        BudgetAllocation::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'budget_period_id' => $period->id, 'category_id' => $utilCat->id],
            [
                'allocation_group' => 'needs',
                'planned_amount' => '25000.0000',
                'rollover_in_amount' => '0.0000',
                'rollover_mode_override' => 'reset',
                'alert_threshold_percent' => 80,
            ],
        );

        BudgetEnvelope::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'budget_id' => $budget->id, 'name' => 'Annual Insurance Reserve'],
            [
                'target_balance' => '60000.0000',
                'current_balance' => '25000.0000',
                'is_archived' => false,
            ],
        );

        // 7. Liabilities, Gold Pawn & Money Lent
        $liabilityService = app(LiabilityManagementService::class);
        if (Liability::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            $liabilityService->create($user, [
                'name' => 'Personal Vehicle Loan',
                'liability_type' => 'vehicle_lease',
                'lender_name' => 'LB Finance',
                'currency_code' => $currency,
                'principal_original' => '800000.00',
                'interest_convention' => 'reducing_balance',
                'interest_rate' => '14.50',
                'rate_period' => 'annual',
                'day_count_basis' => 'actual_365',
                'payment_frequency' => 'monthly',
                'term_periods' => 24,
                'start_date' => $today->subMonths(6)->format('Y-m-d'),
                'maturity_date' => $today->addMonths(18)->format('Y-m-d'),
            ]);

            $pawnLiability = $liabilityService->create($user, [
                'name' => 'Gold Chain Pawn Ticket #GP-882',
                'liability_type' => 'gold_pawn',
                'lender_name' => 'People\'s Bank',
                'currency_code' => $currency,
                'principal_original' => '150000.00',
                'interest_convention' => 'daily_accrual',
                'interest_rate' => '18.00',
                'rate_period' => 'annual',
                'day_count_basis' => 'actual_365',
                'payment_frequency' => 'maturity',
                'start_date' => $today->subMonths(3)->format('Y-m-d'),
                'maturity_date' => $today->addDays(18)->format('Y-m-d'),
            ]);

            $pledge = PawnPledge::query()->withoutTenantScope()->firstOrCreate(
                ['user_id' => $user->id, 'liability_id' => $pawnLiability->id],
                [
                    'lender_name' => 'People\'s Bank',
                    'branch_name' => 'Colombo Fort',
                    'ticket_number' => 'GP-882',
                    'pawn_date' => $today->subMonths(3)->format('Y-m-d'),
                    'renewal_due_date' => $today->addDays(10)->format('Y-m-d'),
                    'maturity_date' => $today->addDays(18)->format('Y-m-d'),
                    'total_gross_weight_grams' => '16.500',
                    'total_net_gold_weight_grams' => '16.000',
                    'assessed_gold_value' => '280000.0000',
                    'minimum_interest_days' => 30,
                    'redemption_status' => 'active',
                ],
            );

            PawnItem::query()->withoutTenantScope()->firstOrCreate(
                ['user_id' => $user->id, 'pawn_pledge_id' => $pledge->id, 'description' => '22K Gold Chain (2 sovereigns)'],
                [
                    'karat' => 22,
                    'gross_weight_grams' => '16.500',
                    'net_gold_weight_grams' => '16.000',
                    'quantity' => 1,
                ],
            );
        }

        DebtReceivable::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'counterparty_name' => 'Kasun Perera'],
            [
                'currency_code' => $currency,
                'principal_lent' => '50000.0000',
                'principal_outstanding' => '35000.0000',
                'interest_rate' => '0.0000',
                'interest_convention' => 'none',
                'lent_date' => $today->subMonths(2)->format('Y-m-d'),
                'due_date' => $today->addMonths(1)->format('Y-m-d'),
                'status' => 'active',
            ],
        );

        // 8. Assets, Investments & Net Worth Snapshot
        $assetService = app(AssetManagementService::class);
        if (Asset::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            $assetService->create($user, [
                'name' => 'Honda Dio Scooter (2024)',
                'asset_type' => 'vehicle',
                'acquisition_mode' => 'existing_owned',
                'currency_code' => $currency,
                'acquisition_date' => $today->subMonths(12)->format('Y-m-d'),
                'acquisition_cost' => '650000.00',
                'current_valuation' => '580000.00',
                'depreciation_method' => 'straight_line',
                'useful_life_months' => 60,
                'salvage_value' => '150000.00',
                'is_liquid' => false,
            ]);

            $assetService->create($user, [
                'name' => '22K Gold Jewellery Set',
                'asset_type' => 'gold_jewellery',
                'acquisition_mode' => 'existing_owned',
                'currency_code' => $currency,
                'acquisition_date' => $today->subYears(2)->format('Y-m-d'),
                'acquisition_cost' => '320000.00',
                'current_valuation' => '440000.00',
                'is_liquid' => true,
            ]);
        }

        if (InvestmentHolding::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            app(InvestmentPortfolioService::class)->buy($user, [
                'name' => 'S&P 500 Index ETF',
                'ticker_symbol' => 'VOO',
                'asset_type' => 'mutual_fund',
                'currency_code' => $currency,
                'quantity' => '10',
                'unit_price' => '15000.00',
                'fees_amount' => '0',
                'trade_date' => $today->subDays(15)->format('Y-m-d'),
                'cost_basis_method' => 'fifo',
                'financial_account_id' => $savings->id,
            ]);

            app(NetWorthEngineService::class)->captureSnapshot($user, $today->format('Y-m-d'));
        }

        // 9. Recurring Schedules & Financial Calendar Events
        $schedService = app(RecurringScheduleService::class);
        if (RecurringSchedule::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            $schedService->createSchedule($user, [
                'title' => 'Apartment Rent',
                'schedule_type' => 'rent',
                'direction' => 'outflow',
                'effective_from_date' => $today->startOfMonth()->addDays(4)->format('Y-m-d'),
                'expected_amount' => '55000.00',
                'currency_code' => $currency,
                'financial_account_id' => $checking->id,
                'category_id' => $utilCat->id,
                'recurrence_frequency' => 'monthly',
                'day_of_month' => 5,
            ]);

            $schedService->createSchedule($user, [
                'title' => 'Fiber Internet Bill',
                'schedule_type' => 'utility_bill',
                'direction' => 'outflow',
                'effective_from_date' => $today->addDays(2)->format('Y-m-d'),
                'expected_amount' => '6800.00',
                'currency_code' => $currency,
                'financial_account_id' => $checking->id,
                'category_id' => $utilCat->id,
                'recurrence_frequency' => 'monthly',
                'day_of_month' => $today->addDays(2)->day,
            ]);

            $schedService->createSchedule($user, [
                'title' => 'Monthly Tech Salary',
                'schedule_type' => 'recurring_income',
                'direction' => 'inflow',
                'effective_from_date' => $today->startOfMonth()->addDays(24)->format('Y-m-d'),
                'expected_amount' => '220000.00',
                'currency_code' => $currency,
                'financial_account_id' => $checking->id,
                'category_id' => $salaryCat->id,
                'recurrence_frequency' => 'monthly',
                'day_of_month' => 25,
                'weekend_shift_rule' => 'previous_business_day',
            ]);
        }

        // 10. Savings & Financial Goals
        $goalService = app(GoalManagementService::class);
        $contribService = app(GoalContributionService::class);
        if (FinancialGoal::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            $efGoal = $goalService->createGoal($user, [
                'name' => '6-Month Emergency Fund',
                'goal_type' => 'emergency_fund',
                'currency_code' => $currency,
                'target_amount' => '600000.00',
                'target_date' => $today->addMonths(12)->format('Y-m-d'),
                'priority' => 1,
                'planned_monthly_contribution' => '35000.00',
                'funding_account_ids' => [$savings->id],
            ]);

            $contribService->contribute($user, $efGoal, [
                'contribution_type' => 'earmark',
                'financial_account_id' => $savings->id,
                'amount' => '250000.00',
                'contribution_date' => $today->subDays(5)->format('Y-m-d'),
                'notes' => 'Initial emergency reserve earmark',
            ]);

            $goalService->createGoal($user, [
                'name' => 'Pay Off Vehicle Loan',
                'goal_type' => 'debt_free',
                'currency_code' => $currency,
                'target_amount' => '800000.00',
                'target_date' => $today->addMonths(24)->format('Y-m-d'),
                'priority' => 2,
                'linked_liability_id' => $loan->id,
            ]);
        }

        // 11. Planning Safety Rules & What-If Scenario
        app(SafetyMarginService::class)->updateRule($user, [
            'min_liquid_balance_base' => '150000.00',
            'warning_buffer_days' => 14,
            'max_debt_to_income_percent' => '35.00',
            'min_emergency_months' => 6,
        ]);

        $scenario = FinancialScenario::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Weekend Freelance Retainer'],
            ['description' => 'Testing extra monthly freelance income', 'horizon_days' => 90],
        );
        ScenarioAdjustment::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'financial_scenario_id' => $scenario->id, 'title' => 'Freelance Retainer'],
            [
                'direction' => 'inflow',
                'amount' => '45000.0000',
                'frequency' => 'monthly',
                'effective_date' => $today->addDays(10)->format('Y-m-d'),
            ],
        );

        // 12. Income Activities & Vehicles
        $activity = IncomeActivity::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'PickMe Food Delivery'],
            [
                'activity_type' => ActivityType::FoodDelivery,
                'currency_code' => $currency,
                'status' => ActivityStatus::Active,
            ],
        );

        if ($activity->summaries()->count() === 0) {
            app(ActivitySummaryService::class)->logSummary($user, $activity, [
                'period_start_date' => $today->subDays(7)->format('Y-m-d'),
                'period_end_date' => $today->subDays(1)->format('Y-m-d'),
                'gross_revenue' => '28500.00',
                'operating_costs' => '6200.00',
                'distance_km' => '310',
                'working_hours' => '18',
                'trip_or_job_count' => 52,
                'notes' => 'Weekend evening shifts',
            ]);
        }

        $vehicle = Vehicle::query()->withoutTenantScope()->firstOrCreate(
            ['user_id' => $user->id, 'name' => 'Honda Dio Scooter'],
            [
                'vehicle_type' => 'scooter',
                'registration_number' => 'WP-BGT-4821',
                'make_model' => 'Honda Dio 110cc',
                'year' => 2024,
                'currency_code' => $currency,
                'current_odometer_km' => '14800.00',
                'fuel_type' => 'petrol',
            ],
        );

        if ($vehicle->odometerLogs()->count() === 0) {
            OdometerLog::query()->create([
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'recorded_date' => $today->subDays(2)->format('Y-m-d'),
                'odometer_km' => '14800.00',
                'notes' => 'Weekly check',
            ]);
            FuelLog::query()->create([
                'user_id' => $user->id,
                'vehicle_id' => $vehicle->id,
                'fill_date' => $today->subDays(2)->format('Y-m-d'),
                'odometer_km' => '14800.00',
                'liters' => '4.800',
                'total_cost' => '1850.0000',
                'is_full_tank' => true,
            ]);

            $maint = app(VehicleMaintenanceService::class);
            $maint->upsertComponentRule($user, $vehicle, [
                'component_type' => 'engine_oil',
                'interval_km' => '2500.00',
                'estimated_replacement_cost' => '3200.00',
                'last_serviced_km' => '12600.00',
                'last_serviced_date' => $today->subMonths(2)->format('Y-m-d'),
            ]);
            $maint->upsertComponentRule($user, $vehicle, [
                'component_type' => 'tyres',
                'interval_km' => '12000.00',
                'estimated_replacement_cost' => '18000.00',
                'last_serviced_km' => '6000.00',
                'last_serviced_date' => $today->subMonths(8)->format('Y-m-d'),
            ]);
        }

        // 13. Financial Documents Vault (Phase 19)
        if (FinancialDocument::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            $disk = Storage::disk('private');
            $sampleDocs = [
                [
                    'title' => 'Gold Pawn Ticket #GP-882',
                    'document_category' => 'gold_pawn_ticket',
                    'original_filename' => 'gold-pawn-gp882.pdf',
                    'document_date' => $today->subMonths(3)->format('Y-m-d'),
                    'expires_at' => $today->addDays(18)->format('Y-m-d'),
                    'reference_number' => 'GP-882',
                    'notes' => 'People\'s Bank Colombo Fort branch pawn ticket.',
                ],
                [
                    'title' => 'Honda Dio Comprehensive Insurance Policy',
                    'document_category' => 'insurance_policy',
                    'original_filename' => 'honda-dio-insurance-2026.pdf',
                    'document_date' => $today->subMonths(11)->format('Y-m-d'),
                    'expires_at' => $today->addDays(22)->format('Y-m-d'),
                    'reference_number' => 'INS-2026-4410',
                    'notes' => 'Annual third-party + comprehensive vehicle insurance.',
                ],
                [
                    'title' => 'Monthly Bank Statement — Checking',
                    'document_category' => 'bank_statement',
                    'original_filename' => 'bank-statement-latest.pdf',
                    'document_date' => $today->subDays(5)->format('Y-m-d'),
                    'expires_at' => null,
                    'reference_number' => 'STMT-2026-12',
                    'notes' => 'Primary bank checking monthly statement.',
                ],
                [
                    'title' => 'Supermarket Grocery Receipt',
                    'document_category' => 'receipt',
                    'original_filename' => 'grocery-receipt.pdf',
                    'document_date' => $today->subDays(3)->format('Y-m-d'),
                    'expires_at' => null,
                    'reference_number' => 'RCP-9012',
                    'notes' => 'Unattached inbox receipt ready to link to a transaction.',
                ],
            ];

            foreach ($sampleDocs as $idx => $meta) {
                $uuid = (string) Str::uuid();
                $pdfContent = "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
                $path = sprintf('documents/%d/%s/%s/%s.pdf', $user->id, $today->format('Y'), $today->format('m'), $uuid);
                $disk->put($path, $pdfContent);

                $doc = FinancialDocument::query()->create([
                    'user_id' => $user->id,
                    'public_uuid' => $uuid,
                    'title' => $meta['title'],
                    'document_category' => $meta['document_category'],
                    'storage_disk' => 'private',
                    'storage_path' => $path,
                    'original_filename' => $meta['original_filename'],
                    'detected_mime_type' => 'application/pdf',
                    'file_size_bytes' => strlen($pdfContent),
                    'sha256_checksum' => hash('sha256', $pdfContent.$idx),
                    'document_date' => $meta['document_date'],
                    'expires_at' => $meta['expires_at'],
                    'reference_number' => $meta['reference_number'],
                    'notes' => $meta['notes'],
                    'is_archived' => false,
                ]);

                if ($idx === 1) {
                    DocumentAttachment::query()->firstOrCreate([
                        'user_id' => $user->id,
                        'financial_document_id' => $doc->id,
                        'attachable_type' => 'vehicle',
                        'attachable_id' => $vehicle->id,
                    ]);
                }
            }
        }

        // 14. Saved Report Presets & Sample Exports (Phase 20)
        if (SavedReportPreset::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            SavedReportPreset::query()->create([
                'user_id' => $user->id,
                'name' => 'Monthly Executive P&L',
                'report_type' => 'income_statement',
                'filters_json' => ['preset' => 'this_month'],
                'is_pinned' => true,
            ]);
            SavedReportPreset::query()->create([
                'user_id' => $user->id,
                'name' => 'Annual Net Worth Review',
                'report_type' => 'net_worth',
                'filters_json' => ['preset' => 'this_financial_year'],
                'is_pinned' => false,
            ]);

            $exportSvc = app(ReportExportService::class);
            $exportSvc->generate($user, 'income_statement', 'csv', ['preset' => 'this_month']);
            $exportSvc->generate($user, 'net_worth', 'pdf', ['preset' => 'this_month']);
        }

        // 15. Notifications, Automation Rules & Scheduled Digests (Phase 21)
        app(ReminderDispatcherService::class)->dispatchForUser($user, 30);

        if (AutomationRule::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            AutomationRule::query()->create([
                'user_id' => $user->id,
                'name' => 'Flag Fuel Expenses',
                'priority' => 10,
                'is_active' => true,
                'conditions_json' => [['field' => 'description', 'op' => 'contains', 'value' => 'Fuel']],
                'actions_json' => [['type' => 'flag_alert']],
            ]);
            AutomationRule::query()->create([
                'user_id' => $user->id,
                'name' => 'Large Expense Review (> 25,000)',
                'priority' => 20,
                'is_active' => true,
                'conditions_json' => [['field' => 'amount', 'op' => 'gte', 'value' => '25000']],
                'actions_json' => [['type' => 'flag_alert']],
            ]);
        }

        if (ScheduledReportSubscription::query()->withoutTenantScope()->where('user_id', $user->id)->count() === 0) {
            ScheduledReportSubscription::query()->create([
                'user_id' => $user->id,
                'name' => 'Monthly Financial Health Digest',
                'report_type' => 'income_statement',
                'cadence' => 'monthly',
                'format' => 'pdf',
                'is_active' => true,
                'next_run_at' => $today->addDays(15),
            ]);
        }

        // 16. AI Financial Insights (Phase 22)
        app(FinancialInsightsGeneratorService::class)->generateForUser($user);
    }
}
