<?php

declare(strict_types=1);

use App\Domains\Accounts\Http\Controllers\AccountReconciliationController;
use App\Domains\Accounts\Http\Controllers\AccountTransferController;
use App\Domains\Accounts\Http\Controllers\FinancialAccountController;
use App\Domains\Activities\Http\Controllers\ActivityController;
use App\Domains\Activities\Http\Controllers\VehicleController;
use App\Domains\Assets\Http\Controllers\AssetController;
use App\Domains\Assets\Http\Controllers\AssetValuationController;
use App\Domains\Assets\Http\Controllers\InvestmentController;
use App\Domains\Assets\Http\Controllers\NetWorthController;
use App\Domains\Automation\Http\Controllers\AutomationRuleController;
use App\Domains\Automation\Http\Controllers\NotificationController;
use App\Domains\Budgets\Http\Controllers\BudgetController;
use App\Domains\Budgets\Http\Controllers\BudgetEnvelopeController;
use App\Domains\Budgets\Http\Controllers\BudgetPeriodController;
use App\Domains\Calendar\Http\Controllers\CalendarController;
use App\Domains\Calendar\Http\Controllers\RecurringScheduleController;
use App\Domains\Calendar\Http\Controllers\ScheduleOccurrenceController;
use App\Domains\Categories\Http\Controllers\CategorizationRuleController;
use App\Domains\Categories\Http\Controllers\CategoryController;
use App\Domains\Categories\Http\Controllers\TagController;
use App\Domains\Documents\Http\Controllers\DocumentAttachmentController;
use App\Domains\Documents\Http\Controllers\DocumentController;
use App\Domains\Documents\Http\Controllers\DocumentStreamController;
use App\Domains\Education\Http\Controllers\EducationStateController;
use App\Domains\Expenses\Http\Controllers\ExpenseAnalyticsController;
use App\Domains\Expenses\Http\Controllers\MerchantController;
use App\Domains\Expenses\Http\Controllers\SharedExpenseController;
use App\Domains\Expenses\Http\Controllers\SpendingLimitController;
use App\Domains\Expenses\Http\Controllers\SubscriptionController;
use App\Domains\Goals\Http\Controllers\GoalContributionController;
use App\Domains\Goals\Http\Controllers\GoalController;
use App\Domains\Identity\Http\Controllers\AuditLogController;
use App\Domains\Identity\Http\Controllers\AuthController;
use App\Domains\Identity\Http\Controllers\EmailVerificationController;
use App\Domains\Identity\Http\Controllers\FinancialProfileController;
use App\Domains\Identity\Http\Controllers\OnboardingController;
use App\Domains\Identity\Http\Controllers\PasswordController;
use App\Domains\Identity\Http\Controllers\ProfileController;
use App\Domains\Identity\Http\Controllers\SessionController;
use App\Domains\Identity\Http\Controllers\SettingsController;
use App\Domains\Identity\Http\Controllers\ThemeBackgroundController;
use App\Domains\Identity\Http\Middleware\TrackAndVerifyUserSession;
use App\Domains\Income\Http\Controllers\ExpectedIncomeController;
use App\Domains\Income\Http\Controllers\IncomeAnalyticsController;
use App\Domains\Income\Http\Controllers\IncomeRecordController;
use App\Domains\Income\Http\Controllers\IncomeSourceController;
use App\Domains\Intelligence\Http\Controllers\IntelligenceController;
use App\Domains\Ledger\Http\Controllers\ExchangeRateController;
use App\Domains\Ledger\Http\Controllers\LedgerController;
use App\Domains\Liabilities\Http\Controllers\DebtReceivableController;
use App\Domains\Liabilities\Http\Controllers\GoldPawnController;
use App\Domains\Liabilities\Http\Controllers\LiabilityController;
use App\Domains\Liabilities\Http\Controllers\LiabilityPaymentController;
use App\Domains\Planning\Http\Controllers\PlanningController;
use App\Domains\Planning\Http\Controllers\ScenarioController;
use App\Domains\Portability\Http\Controllers\DataPortabilityController;
use App\Domains\Reference\Http\Controllers\ReferenceController;
use App\Domains\Reports\Http\Controllers\ReportController;
use App\Domains\Reports\Http\Controllers\ReportPresetAndExportController;
use App\Domains\Transactions\Http\Controllers\TransactionBulkController;
use App\Domains\Transactions\Http\Controllers\TransactionController;
use App\Domains\Transactions\Http\Controllers\TransactionImportController;
use App\Domains\Transactions\Http\Controllers\TransactionTemplateController;
use App\Shared\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');

    Route::prefix('reference')
        ->middleware('throttle:60,1')
        ->group(function (): void {
            Route::get('/currencies', [ReferenceController::class, 'currencies'])
                ->name('api.v1.reference.currencies');
            Route::get('/countries', [ReferenceController::class, 'countries'])
                ->name('api.v1.reference.countries');
            Route::get('/timezones', [ReferenceController::class, 'timezones'])
                ->name('api.v1.reference.timezones');
        });

    Route::prefix('auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])
            ->middleware('throttle:5,1')
            ->name('api.v1.auth.register');
        Route::post('/login', [AuthController::class, 'login'])
            ->name('api.v1.auth.login');

        Route::post('/forgot-password', [PasswordController::class, 'forgot'])
            ->middleware('throttle:3,1')
            ->name('api.v1.auth.password.forgot');
        Route::post('/reset-password', [PasswordController::class, 'reset'])
            ->middleware('throttle:5,1')
            ->name('api.v1.auth.password.reset');

        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware(['signed', 'throttle:6,1'])
            ->whereNumber('id')
            ->name('api.v1.auth.verification.verify');

        Route::middleware(['auth:sanctum', TrackAndVerifyUserSession::class])->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])
                ->name('api.v1.auth.logout');
            Route::get('/me', [AuthController::class, 'me'])
                ->name('api.v1.auth.me');
            Route::put('/password', [PasswordController::class, 'update'])
                ->name('api.v1.auth.password.update');
            Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
                ->middleware('throttle:3,1')
                ->name('api.v1.auth.verification.send');

            Route::get('/sessions', [SessionController::class, 'index'])
                ->name('api.v1.auth.sessions.index');
            Route::delete('/sessions/others', [SessionController::class, 'destroyOthers'])
                ->name('api.v1.auth.sessions.destroy-others');
            Route::delete('/sessions/{id}', [SessionController::class, 'destroy'])
                ->whereNumber('id')
                ->name('api.v1.auth.sessions.destroy');
        });
    });

    Route::middleware(['auth:sanctum', TrackAndVerifyUserSession::class])->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show'])->name('api.v1.profile.show');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('api.v1.profile.update');

        Route::get('/financial-profile', [FinancialProfileController::class, 'show'])->name('api.v1.financial-profile.show');
        Route::patch('/financial-profile', [FinancialProfileController::class, 'update'])->name('api.v1.financial-profile.update');

        Route::get('/settings', [SettingsController::class, 'show'])->name('api.v1.settings.show');
        Route::patch('/settings', [SettingsController::class, 'update'])->name('api.v1.settings.update');

        Route::get('/profile/theme-background', [ThemeBackgroundController::class, 'show'])
            ->name('api.v1.profile.theme-background.show');
        Route::post('/profile/theme-background', [ThemeBackgroundController::class, 'upload'])
            ->middleware('throttle:20,1')
            ->name('api.v1.profile.theme-background.upload');
        Route::delete('/profile/theme-background', [ThemeBackgroundController::class, 'destroy'])
            ->name('api.v1.profile.theme-background.destroy');

        Route::prefix('onboarding')->group(function (): void {
            Route::get('/', [OnboardingController::class, 'show'])->name('api.v1.onboarding.show');
            Route::patch('/step', [OnboardingController::class, 'saveStep'])->name('api.v1.onboarding.step');
            Route::post('/complete', [OnboardingController::class, 'complete'])->name('api.v1.onboarding.complete');
            Route::post('/skip', [OnboardingController::class, 'skip'])->name('api.v1.onboarding.skip');
        });

        Route::prefix('education')->group(function (): void {
            Route::get('/state', [EducationStateController::class, 'show'])->name('api.v1.education.state.show');
            Route::patch('/state', [EducationStateController::class, 'update'])->name('api.v1.education.state.update');
            Route::post('/reset', [EducationStateController::class, 'reset'])->name('api.v1.education.reset');
        });

        Route::get('/audit-logs', [AuditLogController::class, 'index'])
            ->name('api.v1.audit-logs.index');

        Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('api.v1.exchange-rates.index');
        Route::post('/exchange-rates', [ExchangeRateController::class, 'store'])->name('api.v1.exchange-rates.store');
        Route::get('/exchange-rates/resolve', [ExchangeRateController::class, 'resolve'])->name('api.v1.exchange-rates.resolve');

        Route::get('/ledger/entries', [LedgerController::class, 'index'])->name('api.v1.ledger.entries.index');
        Route::get('/ledger/entries/{id}', [LedgerController::class, 'show'])->whereNumber('id')->name('api.v1.ledger.entries.show');

        Route::prefix('financial-accounts')->group(function (): void {
            Route::get('/', [FinancialAccountController::class, 'index'])->name('api.v1.financial-accounts.index');
            Route::get('/summary', [FinancialAccountController::class, 'summary'])->name('api.v1.financial-accounts.summary');
            Route::post('/', [FinancialAccountController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.financial-accounts.store');
            Route::post('/transfers', [AccountTransferController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.financial-accounts.transfers.store');
            Route::get('/{id}', [FinancialAccountController::class, 'show'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.show');
            Route::patch('/{id}', [FinancialAccountController::class, 'update'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.update');
            Route::get('/{id}/history', [FinancialAccountController::class, 'history'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.history');
            Route::get('/{id}/ledger-lines', [FinancialAccountController::class, 'ledgerLines'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.ledger-lines');
            Route::post('/{id}/archive', [FinancialAccountController::class, 'archive'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.archive');
            Route::post('/{id}/unarchive', [FinancialAccountController::class, 'unarchive'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.unarchive');
            Route::delete('/{id}', [FinancialAccountController::class, 'destroy'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.destroy');

            Route::get('/{id}/reconciliations', [AccountReconciliationController::class, 'index'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.reconciliations.index');
            Route::post('/{id}/reconciliations', [AccountReconciliationController::class, 'store'])
                ->whereNumber('id')
                ->name('api.v1.financial-accounts.reconciliations.store');
            Route::get('/{id}/reconciliations/{recId}', [AccountReconciliationController::class, 'show'])
                ->whereNumber(['id', 'recId'])
                ->name('api.v1.financial-accounts.reconciliations.show');
            Route::patch('/{id}/reconciliations/{recId}/items', [AccountReconciliationController::class, 'updateItems'])
                ->whereNumber(['id', 'recId'])
                ->name('api.v1.financial-accounts.reconciliations.items');
            Route::post('/{id}/reconciliations/{recId}/finalize', [AccountReconciliationController::class, 'finalize'])
                ->whereNumber(['id', 'recId'])
                ->middleware('idempotent')
                ->name('api.v1.financial-accounts.reconciliations.finalize');
            Route::post('/{id}/reconciliations/{recId}/cancel', [AccountReconciliationController::class, 'cancel'])
                ->whereNumber(['id', 'recId'])
                ->name('api.v1.financial-accounts.reconciliations.cancel');
        });

        Route::prefix('categories')->group(function (): void {
            Route::get('/', [CategoryController::class, 'index'])->name('api.v1.categories.index');
            Route::get('/summary', [CategoryController::class, 'summary'])->name('api.v1.categories.summary');
            Route::post('/', [CategoryController::class, 'store'])->name('api.v1.categories.store');
            Route::post('/reorder', [CategoryController::class, 'reorder'])->name('api.v1.categories.reorder');
            Route::patch('/{id}', [CategoryController::class, 'update'])->whereNumber('id')->name('api.v1.categories.update');
            Route::post('/{id}/archive', [CategoryController::class, 'archive'])->whereNumber('id')->name('api.v1.categories.archive');
            Route::post('/{id}/unarchive', [CategoryController::class, 'unarchive'])->whereNumber('id')->name('api.v1.categories.unarchive');
            Route::post('/{id}/merge', [CategoryController::class, 'merge'])->whereNumber('id')->name('api.v1.categories.merge');
        });

        Route::prefix('tags')->group(function (): void {
            Route::get('/', [TagController::class, 'index'])->name('api.v1.tags.index');
            Route::post('/', [TagController::class, 'store'])->name('api.v1.tags.store');
            Route::patch('/{id}', [TagController::class, 'update'])->whereNumber('id')->name('api.v1.tags.update');
            Route::delete('/{id}', [TagController::class, 'destroy'])->whereNumber('id')->name('api.v1.tags.destroy');
        });

        Route::prefix('categorization-rules')->group(function (): void {
            Route::get('/', [CategorizationRuleController::class, 'index'])->name('api.v1.categorization-rules.index');
            Route::post('/', [CategorizationRuleController::class, 'store'])->name('api.v1.categorization-rules.store');
            Route::post('/dry-run', [CategorizationRuleController::class, 'dryRun'])->name('api.v1.categorization-rules.dry-run');
            Route::patch('/{id}', [CategorizationRuleController::class, 'update'])->whereNumber('id')->name('api.v1.categorization-rules.update');
            Route::delete('/{id}', [CategorizationRuleController::class, 'destroy'])->whereNumber('id')->name('api.v1.categorization-rules.destroy');
        });

        Route::prefix('transactions')->group(function (): void {
            Route::get('/', [TransactionController::class, 'index'])
                ->name('api.v1.transactions.index');
            Route::post('/', [TransactionController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.transactions.store');
            Route::post('/check-duplicates', [TransactionBulkController::class, 'checkDuplicates'])
                ->name('api.v1.transactions.check-duplicates');
            Route::post('/bulk', [TransactionBulkController::class, 'bulk'])
                ->name('api.v1.transactions.bulk');
            Route::get('/{id}', [TransactionController::class, 'show'])
                ->whereNumber('id')
                ->name('api.v1.transactions.show');
            Route::patch('/{id}', [TransactionController::class, 'update'])
                ->whereNumber('id')
                ->name('api.v1.transactions.update');
            Route::post('/{id}/void', [TransactionController::class, 'void'])
                ->whereNumber('id')
                ->name('api.v1.transactions.void');
            Route::get('/{id}/revisions', [TransactionController::class, 'revisions'])
                ->whereNumber('id')
                ->name('api.v1.transactions.revisions');
        });

        Route::prefix('transaction-templates')->group(function (): void {
            Route::get('/', [TransactionTemplateController::class, 'index'])->name('api.v1.transaction-templates.index');
            Route::post('/', [TransactionTemplateController::class, 'store'])->name('api.v1.transaction-templates.store');
            Route::patch('/{id}', [TransactionTemplateController::class, 'update'])->whereNumber('id')->name('api.v1.transaction-templates.update');
            Route::delete('/{id}', [TransactionTemplateController::class, 'destroy'])->whereNumber('id')->name('api.v1.transaction-templates.destroy');
            Route::post('/{id}/apply', [TransactionTemplateController::class, 'apply'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.transaction-templates.apply');
        });

        Route::prefix('imports/transactions')->group(function (): void {
            Route::get('/', [TransactionImportController::class, 'index'])->name('api.v1.imports.transactions.index');
            Route::post('/upload', [TransactionImportController::class, 'upload'])->name('api.v1.imports.transactions.upload');
            Route::get('/{id}', [TransactionImportController::class, 'show'])->whereNumber('id')->name('api.v1.imports.transactions.show');
            Route::post('/{id}/preview', [TransactionImportController::class, 'preview'])->whereNumber('id')->name('api.v1.imports.transactions.preview');
            Route::post('/{id}/commit', [TransactionImportController::class, 'commit'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.imports.transactions.commit');
            Route::post('/{id}/rollback', [TransactionImportController::class, 'rollback'])->whereNumber('id')->name('api.v1.imports.transactions.rollback');
        });

        Route::prefix('income')->group(function (): void {
            Route::get('/forecast', [IncomeAnalyticsController::class, 'forecast'])->name('api.v1.income.forecast');
            Route::get('/analytics', [IncomeAnalyticsController::class, 'analytics'])->name('api.v1.income.analytics');
        });

        Route::prefix('income-sources')->group(function (): void {
            Route::get('/', [IncomeSourceController::class, 'index'])->name('api.v1.income-sources.index');
            Route::post('/', [IncomeSourceController::class, 'store'])->name('api.v1.income-sources.store');
            Route::get('/{id}', [IncomeSourceController::class, 'show'])->whereNumber('id')->name('api.v1.income-sources.show');
            Route::patch('/{id}', [IncomeSourceController::class, 'update'])->whereNumber('id')->name('api.v1.income-sources.update');
            Route::delete('/{id}', [IncomeSourceController::class, 'destroy'])->whereNumber('id')->name('api.v1.income-sources.destroy');
        });

        Route::prefix('income-records')->group(function (): void {
            Route::get('/', [IncomeRecordController::class, 'index'])->name('api.v1.income-records.index');
            Route::post('/', [IncomeRecordController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.income-records.store');
            Route::get('/{id}', [IncomeRecordController::class, 'show'])->whereNumber('id')->name('api.v1.income-records.show');
            Route::post('/{id}/void', [IncomeRecordController::class, 'void'])->whereNumber('id')->name('api.v1.income-records.void');
        });

        Route::prefix('expected-incomes')->group(function (): void {
            Route::get('/', [ExpectedIncomeController::class, 'index'])->name('api.v1.expected-incomes.index');
            Route::post('/', [ExpectedIncomeController::class, 'store'])->name('api.v1.expected-incomes.store');
            Route::patch('/{id}', [ExpectedIncomeController::class, 'update'])->whereNumber('id')->name('api.v1.expected-incomes.update');
            Route::delete('/{id}', [ExpectedIncomeController::class, 'destroy'])->whereNumber('id')->name('api.v1.expected-incomes.destroy');
            Route::post('/{id}/receive', [ExpectedIncomeController::class, 'receive'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.expected-incomes.receive');
            Route::post('/{id}/match-record', [ExpectedIncomeController::class, 'matchRecord'])
                ->whereNumber('id')
                ->name('api.v1.expected-incomes.match-record');
        });

        Route::prefix('subscriptions')->group(function (): void {
            Route::get('/', [SubscriptionController::class, 'index'])->name('api.v1.subscriptions.index');
            Route::get('/summary', [SubscriptionController::class, 'summary'])->name('api.v1.subscriptions.summary');
            Route::post('/', [SubscriptionController::class, 'store'])->name('api.v1.subscriptions.store');
            Route::patch('/{id}', [SubscriptionController::class, 'update'])->whereNumber('id')->name('api.v1.subscriptions.update');
            Route::delete('/{id}', [SubscriptionController::class, 'destroy'])->whereNumber('id')->name('api.v1.subscriptions.destroy');
            Route::post('/{id}/pay', [SubscriptionController::class, 'pay'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.subscriptions.pay');
        });

        Route::prefix('shared-expenses')->group(function (): void {
            Route::get('/', [SharedExpenseController::class, 'index'])->name('api.v1.shared-expenses.index');
            Route::get('/receivables-summary', [SharedExpenseController::class, 'receivablesSummary'])->name('api.v1.shared-expenses.receivables-summary');
            Route::post('/', [SharedExpenseController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.shared-expenses.store');
            Route::post('/reimbursements', [SharedExpenseController::class, 'reimburse'])
                ->middleware('idempotent')
                ->name('api.v1.shared-expenses.reimburse');
            Route::post('/splits/{id}/forgive', [SharedExpenseController::class, 'forgive'])
                ->whereNumber('id')
                ->name('api.v1.shared-expenses.forgive');
        });

        Route::get('/expenses/analytics', [ExpenseAnalyticsController::class, 'analytics'])
            ->name('api.v1.expenses.analytics');

        Route::prefix('spending-limits')->group(function (): void {
            Route::get('/', [SpendingLimitController::class, 'index'])->name('api.v1.spending-limits.index');
            Route::post('/', [SpendingLimitController::class, 'store'])->name('api.v1.spending-limits.store');
            Route::patch('/{id}', [SpendingLimitController::class, 'update'])->whereNumber('id')->name('api.v1.spending-limits.update');
            Route::delete('/{id}', [SpendingLimitController::class, 'destroy'])->whereNumber('id')->name('api.v1.spending-limits.destroy');
        });

        Route::prefix('merchants')->group(function (): void {
            Route::get('/', [MerchantController::class, 'index'])->name('api.v1.merchants.index');
            Route::get('/top', [MerchantController::class, 'top'])->name('api.v1.merchants.top');
            Route::post('/', [MerchantController::class, 'store'])->name('api.v1.merchants.store');
            Route::patch('/{id}', [MerchantController::class, 'update'])->whereNumber('id')->name('api.v1.merchants.update');
            Route::delete('/{id}', [MerchantController::class, 'destroy'])->whereNumber('id')->name('api.v1.merchants.destroy');
            Route::post('/{id}/merge', [MerchantController::class, 'merge'])->whereNumber('id')->name('api.v1.merchants.merge');
        });

        Route::prefix('budgets')->group(function (): void {
            Route::get('/', [BudgetController::class, 'index'])->name('api.v1.budgets.index');
            Route::get('/unallocated-funds', [BudgetController::class, 'unallocatedFunds'])->name('api.v1.budgets.unallocated-funds');
            Route::post('/', [BudgetController::class, 'store'])->name('api.v1.budgets.store');
            Route::patch('/{id}', [BudgetController::class, 'update'])->whereNumber('id')->name('api.v1.budgets.update');
            Route::delete('/{id}', [BudgetController::class, 'destroy'])->whereNumber('id')->name('api.v1.budgets.destroy');
            Route::get('/{id}/periods', [BudgetPeriodController::class, 'index'])->whereNumber('id')->name('api.v1.budgets.periods.index');
            Route::post('/{id}/periods/generate', [BudgetPeriodController::class, 'generate'])->whereNumber('id')->name('api.v1.budgets.periods.generate');
            Route::get('/{id}/envelopes', [BudgetEnvelopeController::class, 'index'])->whereNumber('id')->name('api.v1.budgets.envelopes.index');
            Route::post('/{id}/envelopes', [BudgetEnvelopeController::class, 'store'])->whereNumber('id')->name('api.v1.budgets.envelopes.store');
        });

        Route::prefix('budget-envelopes')->group(function (): void {
            Route::post('/reallocate', [BudgetEnvelopeController::class, 'reallocate'])->name('api.v1.budget-envelopes.reallocate');
            Route::patch('/{id}', [BudgetEnvelopeController::class, 'update'])->whereNumber('id')->name('api.v1.budget-envelopes.update');
            Route::delete('/{id}', [BudgetEnvelopeController::class, 'destroy'])->whereNumber('id')->name('api.v1.budget-envelopes.destroy');
            Route::post('/{id}/fund', [BudgetEnvelopeController::class, 'fund'])->whereNumber('id')->name('api.v1.budget-envelopes.fund');
            Route::post('/{id}/release', [BudgetEnvelopeController::class, 'release'])->whereNumber('id')->name('api.v1.budget-envelopes.release');
        });

        Route::prefix('budget-periods')->group(function (): void {
            Route::put('/{id}/allocations', [BudgetPeriodController::class, 'upsertAllocations'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.allocations.upsert');
            Route::get('/{id}/variance', [BudgetPeriodController::class, 'variance'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.variance');
            Route::get('/{id}/strategy-summary', [BudgetPeriodController::class, 'strategySummary'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.strategy-summary');
            Route::post('/{id}/auto-assign-zbb-remainder', [BudgetPeriodController::class, 'autoAssignZbbRemainder'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.auto-assign-zbb-remainder');
            Route::post('/{id}/apply-percentage-targets', [BudgetPeriodController::class, 'applyPercentageTargets'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.apply-percentage-targets');
            Route::get('/{id}/preview-close', [BudgetPeriodController::class, 'previewClose'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.preview-close');
            Route::post('/{id}/close', [BudgetPeriodController::class, 'close'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.close');
            Route::get('/{id}/alerts', [BudgetPeriodController::class, 'alerts'])
                ->whereNumber('id')
                ->name('api.v1.budget-periods.alerts');
        });

        Route::prefix('liabilities')->group(function (): void {
            Route::get('/', [LiabilityController::class, 'index'])->name('api.v1.liabilities.index');
            Route::post('/preview-schedule', [LiabilityController::class, 'previewSchedule'])
                ->name('api.v1.liabilities.preview-schedule');
            Route::post('/', [LiabilityController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.liabilities.store');
            Route::get('/{id}', [LiabilityController::class, 'show'])->whereNumber('id')->name('api.v1.liabilities.show');
            Route::patch('/{id}', [LiabilityController::class, 'update'])->whereNumber('id')->name('api.v1.liabilities.update');
            Route::post('/{id}/repayments', [LiabilityPaymentController::class, 'store'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.liabilities.repayments.store');
            Route::post('/{id}/payments/{paymentId}/void', [LiabilityPaymentController::class, 'void'])
                ->whereNumber(['id', 'paymentId'])
                ->name('api.v1.liabilities.payments.void');
            Route::post('/{id}/late-fees', [LiabilityController::class, 'recordLateFee'])
                ->whereNumber('id')
                ->name('api.v1.liabilities.late-fees.store');
            Route::get('/{id}/settlement-quote', [LiabilityController::class, 'settlementQuote'])
                ->whereNumber('id')
                ->name('api.v1.liabilities.settlement-quote');
            Route::post('/{id}/settle', [LiabilityController::class, 'settle'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.liabilities.settle');
        });

        Route::prefix('gold-pawns')->group(function (): void {
            Route::get('/', [GoldPawnController::class, 'index'])->name('api.v1.gold-pawns.index');
            Route::post('/', [GoldPawnController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.gold-pawns.store');
            Route::get('/{id}', [GoldPawnController::class, 'show'])->whereNumber('id')->name('api.v1.gold-pawns.show');
            Route::get('/{id}/redemption-quote', [GoldPawnController::class, 'redemptionQuote'])
                ->whereNumber('id')
                ->name('api.v1.gold-pawns.redemption-quote');
            Route::post('/{id}/renew', [GoldPawnController::class, 'renew'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.gold-pawns.renew');
            Route::post('/{id}/redeem', [GoldPawnController::class, 'redeem'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.gold-pawns.redeem');
        });

        Route::prefix('debt-receivables')->group(function (): void {
            Route::get('/', [DebtReceivableController::class, 'index'])->name('api.v1.debt-receivables.index');
            Route::post('/', [DebtReceivableController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.debt-receivables.store');
            Route::post('/{id}/repayments', [DebtReceivableController::class, 'recordRepayment'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.debt-receivables.repayments.store');
            Route::post('/{id}/write-off', [DebtReceivableController::class, 'writeOff'])
                ->whereNumber('id')
                ->name('api.v1.debt-receivables.write-off');
        });

        Route::prefix('assets')->group(function (): void {
            Route::get('/', [AssetController::class, 'index'])->name('api.v1.assets.index');
            Route::post('/', [AssetController::class, 'store'])
                ->middleware('idempotent')
                ->name('api.v1.assets.store');
            Route::get('/{id}', [AssetController::class, 'show'])->whereNumber('id')->name('api.v1.assets.show');
            Route::patch('/{id}', [AssetController::class, 'update'])->whereNumber('id')->name('api.v1.assets.update');
            Route::get('/{id}/equity', [AssetController::class, 'equity'])->whereNumber('id')->name('api.v1.assets.equity');
            Route::post('/{id}/link-liability', [AssetController::class, 'linkLiability'])->whereNumber('id')->name('api.v1.assets.link-liability');
            Route::delete('/{id}/link-liability/{liabilityId}', [AssetController::class, 'unlinkLiability'])
                ->whereNumber(['id', 'liabilityId'])
                ->name('api.v1.assets.unlink-liability');
            Route::post('/{id}/dispose', [AssetController::class, 'dispose'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.assets.dispose');
            Route::get('/{id}/costs', [AssetController::class, 'costs'])
                ->whereNumber('id')
                ->name('api.v1.assets.costs');
            Route::get('/{id}/valuations', [AssetValuationController::class, 'index'])->whereNumber('id')->name('api.v1.assets.valuations.index');
            Route::post('/{id}/valuations', [AssetValuationController::class, 'store'])->whereNumber('id')->name('api.v1.assets.valuations.store');
            Route::post('/{id}/valuations/apply-depreciation', [AssetValuationController::class, 'applyDepreciation'])
                ->whereNumber('id')
                ->name('api.v1.assets.valuations.apply-depreciation');
            Route::get('/{id}/depreciation-schedule', [AssetValuationController::class, 'depreciationSchedule'])
                ->whereNumber('id')
                ->name('api.v1.assets.depreciation-schedule');
        });

        Route::prefix('investments')->group(function (): void {
            Route::get('/', [InvestmentController::class, 'index'])->name('api.v1.investments.index');
            Route::post('/buy', [InvestmentController::class, 'buy'])
                ->middleware('idempotent')
                ->name('api.v1.investments.buy');
            Route::post('/sell', [InvestmentController::class, 'sell'])
                ->middleware('idempotent')
                ->name('api.v1.investments.sell');
            Route::post('/{id}/price', [InvestmentController::class, 'updatePrice'])
                ->whereNumber('id')
                ->name('api.v1.investments.price');
            Route::post('/{id}/income', [InvestmentController::class, 'recordIncome'])
                ->whereNumber('id')
                ->middleware('idempotent')
                ->name('api.v1.investments.income');
        });

        Route::prefix('net-worth')->group(function (): void {
            Route::get('/current', [NetWorthController::class, 'current'])->name('api.v1.net-worth.current');
            Route::get('/history', [NetWorthController::class, 'history'])->name('api.v1.net-worth.history');
            Route::post('/snapshots', [NetWorthController::class, 'captureSnapshot'])->name('api.v1.net-worth.snapshots.store');
        });

        Route::prefix('vehicles')->group(function (): void {
            Route::get('/', [VehicleController::class, 'index'])->name('api.v1.vehicles.index');
            Route::post('/', [VehicleController::class, 'store'])->name('api.v1.vehicles.store');
            Route::get('/{vehicle}', [VehicleController::class, 'show'])->whereNumber('vehicle')->name('api.v1.vehicles.show');
            Route::post('/{vehicle}/odometer', [VehicleController::class, 'logOdometer'])->whereNumber('vehicle')->name('api.v1.vehicles.odometer.store');
            Route::post('/{vehicle}/fuel', [VehicleController::class, 'logFuel'])->whereNumber('vehicle')->name('api.v1.vehicles.fuel.store');
            Route::post('/{vehicle}/component-rules', [VehicleController::class, 'upsertComponentRule'])->whereNumber('vehicle')->name('api.v1.vehicles.component-rules.store');
            Route::post('/{vehicle}/services', [VehicleController::class, 'recordService'])
                ->whereNumber('vehicle')
                ->middleware('idempotent')
                ->name('api.v1.vehicles.services.store');
            Route::get('/{vehicle}/component-health', [VehicleController::class, 'componentHealth'])->whereNumber('vehicle')->name('api.v1.vehicles.component-health');
            Route::get('/{vehicle}/reserve-calculator', [VehicleController::class, 'reserveCalculator'])->whereNumber('vehicle')->name('api.v1.vehicles.reserve-calculator');
        });

        Route::prefix('activities')->group(function (): void {
            Route::get('/', [ActivityController::class, 'index'])->name('api.v1.activities.index');
            Route::post('/', [ActivityController::class, 'store'])->name('api.v1.activities.store');
            Route::get('/{activity}', [ActivityController::class, 'show'])->whereNumber('activity')->name('api.v1.activities.show');
            Route::get('/{activity}/unit-economics', [ActivityController::class, 'unitEconomics'])->whereNumber('activity')->name('api.v1.activities.unit-economics');
            Route::patch('/{activity}', [ActivityController::class, 'update'])->whereNumber('activity')->name('api.v1.activities.update');
            Route::post('/{activity}/summaries', [ActivityController::class, 'logSummary'])
                ->whereNumber('activity')
                ->middleware('idempotent')
                ->name('api.v1.activities.summaries.store');
        });

        Route::prefix('planning')->group(function (): void {
            Route::get('/cash-flow', [PlanningController::class, 'cashFlow'])->name('api.v1.planning.cash-flow');
            Route::get('/safety-rules', [PlanningController::class, 'getSafetyRules'])->name('api.v1.planning.safety-rules.show');
            Route::put('/safety-rules', [PlanningController::class, 'updateSafetyRules'])->name('api.v1.planning.safety-rules.update');
            Route::post('/debt-payoff', [PlanningController::class, 'debtPayoff'])->name('api.v1.planning.debt-payoff');
            Route::post('/affordability', [PlanningController::class, 'affordability'])->name('api.v1.planning.affordability');
            Route::get('/scenarios', [ScenarioController::class, 'index'])->name('api.v1.planning.scenarios.index');
            Route::post('/scenarios', [ScenarioController::class, 'store'])->name('api.v1.planning.scenarios.store');
            Route::post('/scenarios/compare', [ScenarioController::class, 'compare'])->name('api.v1.planning.scenarios.compare');
            Route::get('/scenarios/{scenario}', [ScenarioController::class, 'show'])->whereNumber('scenario')->name('api.v1.planning.scenarios.show');
            Route::delete('/scenarios/{scenario}', [ScenarioController::class, 'destroy'])->whereNumber('scenario')->name('api.v1.planning.scenarios.destroy');
        });

        Route::prefix('goals')->group(function (): void {
            Route::get('/emergency-fund/readiness', [GoalController::class, 'emergencyReadiness'])->name('api.v1.goals.emergency-readiness');
            Route::get('/', [GoalController::class, 'index'])->name('api.v1.goals.index');
            Route::post('/', [GoalController::class, 'store'])->name('api.v1.goals.store');
            Route::get('/{goal}', [GoalController::class, 'show'])->whereNumber('goal')->name('api.v1.goals.show');
            Route::get('/{goal}/projection', [GoalController::class, 'projection'])->whereNumber('goal')->name('api.v1.goals.projection');
            Route::post('/{goal}/adjust', [GoalController::class, 'adjust'])->whereNumber('goal')->name('api.v1.goals.adjust');
            Route::post('/{goal}/milestones', [GoalController::class, 'storeMilestone'])->whereNumber('goal')->name('api.v1.goals.milestones.store');
            Route::delete('/{goal}/milestones/{milestone}', [GoalController::class, 'destroyMilestone'])
                ->whereNumber('goal')
                ->whereNumber('milestone')
                ->name('api.v1.goals.milestones.destroy');
            Route::patch('/{goal}', [GoalController::class, 'update'])->whereNumber('goal')->name('api.v1.goals.update');
            Route::delete('/{goal}', [GoalController::class, 'destroy'])->whereNumber('goal')->name('api.v1.goals.destroy');
            Route::get('/{goal}/contributions', [GoalContributionController::class, 'index'])->whereNumber('goal')->name('api.v1.goals.contributions.index');
            Route::post('/{goal}/contributions', [GoalContributionController::class, 'store'])
                ->whereNumber('goal')
                ->middleware('idempotent')
                ->name('api.v1.goals.contributions.store');
            Route::post('/{goal}/withdraw', [GoalContributionController::class, 'withdraw'])
                ->whereNumber('goal')
                ->middleware('idempotent')
                ->name('api.v1.goals.withdraw');
        });

        Route::get('/financial-accounts/{account}/earmark-availability', [GoalController::class, 'earmarkAvailability'])
            ->whereNumber('account')
            ->name('api.v1.financial-accounts.earmark-availability');

        Route::prefix('calendar')->group(function (): void {
            Route::get('/events', [CalendarController::class, 'events'])->name('api.v1.calendar.events');
            Route::get('/upcoming', [CalendarController::class, 'upcoming'])->name('api.v1.calendar.upcoming');
            Route::get('/balance-overlay', [CalendarController::class, 'balanceOverlay'])->name('api.v1.calendar.balance-overlay');
        });

        Route::prefix('recurring-schedules')->group(function (): void {
            Route::get('/', [RecurringScheduleController::class, 'index'])->name('api.v1.recurring-schedules.index');
            Route::post('/', [RecurringScheduleController::class, 'store'])->name('api.v1.recurring-schedules.store');
            Route::get('/{schedule}', [RecurringScheduleController::class, 'show'])->whereNumber('schedule')->name('api.v1.recurring-schedules.show');
            Route::patch('/{schedule}', [RecurringScheduleController::class, 'update'])->whereNumber('schedule')->name('api.v1.recurring-schedules.update');
            Route::post('/{schedule}/pause', [RecurringScheduleController::class, 'pause'])->whereNumber('schedule')->name('api.v1.recurring-schedules.pause');
            Route::post('/{schedule}/resume', [RecurringScheduleController::class, 'resume'])->whereNumber('schedule')->name('api.v1.recurring-schedules.resume');
            Route::post('/{schedule}/cancel', [RecurringScheduleController::class, 'cancel'])->whereNumber('schedule')->name('api.v1.recurring-schedules.cancel');
        });

        Route::prefix('schedule-occurrences')->group(function (): void {
            Route::patch('/{occurrence}', [RecurringScheduleController::class, 'overrideOccurrence'])
                ->whereNumber('occurrence')
                ->name('api.v1.schedule-occurrences.override');
            Route::post('/{occurrence}/pay', [ScheduleOccurrenceController::class, 'pay'])
                ->whereNumber('occurrence')
                ->middleware('idempotent')
                ->name('api.v1.schedule-occurrences.pay');
            Route::post('/{occurrence}/match', [ScheduleOccurrenceController::class, 'match'])
                ->whereNumber('occurrence')
                ->name('api.v1.schedule-occurrences.match');
            Route::post('/{occurrence}/skip', [ScheduleOccurrenceController::class, 'skip'])
                ->whereNumber('occurrence')
                ->name('api.v1.schedule-occurrences.skip');
            Route::post('/{occurrence}/snooze', [ScheduleOccurrenceController::class, 'snooze'])
                ->whereNumber('occurrence')
                ->name('api.v1.schedule-occurrences.snooze');
        });

        Route::prefix('documents')->group(function (): void {
            Route::get('/', [DocumentController::class, 'index'])
                ->name('api.v1.documents.index');
            Route::get('/expiring', [DocumentController::class, 'expiring'])
                ->name('api.v1.documents.expiring');
            Route::get('/storage-usage', [DocumentStreamController::class, 'storageUsage'])
                ->name('api.v1.documents.storage-usage');
            Route::post('/', [DocumentController::class, 'store'])
                ->name('api.v1.documents.store');
            Route::patch('/{document}', [DocumentController::class, 'update'])
                ->whereNumber('document')
                ->name('api.v1.documents.update');
            Route::get('/{document}/download', [DocumentStreamController::class, 'download'])
                ->whereNumber('document')
                ->name('api.v1.documents.download');
            Route::get('/{document}/preview', [DocumentStreamController::class, 'preview'])
                ->whereNumber('document')
                ->name('api.v1.documents.preview');
            Route::delete('/{document}', [DocumentController::class, 'destroy'])
                ->whereNumber('document')
                ->name('api.v1.documents.destroy');
            Route::post('/{document}/attachments', [DocumentAttachmentController::class, 'store'])
                ->whereNumber('document')
                ->name('api.v1.documents.attachments.store');
            Route::delete('/{document}/attachments', [DocumentAttachmentController::class, 'destroy'])
                ->whereNumber('document')
                ->name('api.v1.documents.attachments.destroy');
        });

        Route::get('/attachments', [DocumentAttachmentController::class, 'index'])
            ->name('api.v1.attachments.index');

        Route::prefix('reports')->group(function (): void {
            Route::get('/income-statement', [ReportController::class, 'incomeStatement'])
                ->name('api.v1.reports.income-statement');
            Route::get('/expense-breakdown', [ReportController::class, 'expenseBreakdown'])
                ->name('api.v1.reports.expense-breakdown');
            Route::get('/cash-flow-statement', [ReportController::class, 'cashFlowStatement'])
                ->name('api.v1.reports.cash-flow-statement');
            Route::get('/net-worth-statement', [ReportController::class, 'netWorthStatement'])
                ->name('api.v1.reports.net-worth-statement');
            Route::get('/debt', [ReportController::class, 'debtReport'])
                ->name('api.v1.reports.debt');
            Route::get('/assets', [ReportController::class, 'assetReport'])
                ->name('api.v1.reports.assets');
            Route::get('/budgets', [ReportController::class, 'budgetPerformance'])
                ->name('api.v1.reports.budgets');
            Route::get('/goals', [ReportController::class, 'goalProgress'])
                ->name('api.v1.reports.goals');
            Route::get('/trends', [ReportController::class, 'comparativeTrends'])
                ->name('api.v1.reports.trends');
            Route::get('/recurring-obligations', [ReportController::class, 'recurringObligations'])
                ->name('api.v1.reports.recurring-obligations');
            Route::get('/activity-profitability', [ReportController::class, 'activityProfitability'])
                ->name('api.v1.reports.activity-profitability');
            Route::get('/financial-ratios', [ReportController::class, 'financialRatios'])
                ->name('api.v1.reports.financial-ratios');
            Route::get('/presets', [ReportPresetAndExportController::class, 'listPresets'])
                ->name('api.v1.reports.presets.index');
            Route::post('/presets', [ReportPresetAndExportController::class, 'storePreset'])
                ->name('api.v1.reports.presets.store');
            Route::delete('/presets/{preset}', [ReportPresetAndExportController::class, 'destroyPreset'])
                ->whereNumber('preset')
                ->name('api.v1.reports.presets.destroy');
            Route::get('/exports', [ReportPresetAndExportController::class, 'listExports'])
                ->name('api.v1.reports.exports.index');
            Route::post('/exports', [ReportPresetAndExportController::class, 'storeExport'])
                ->name('api.v1.reports.exports.store');
            Route::get('/exports/{export}/download', [ReportPresetAndExportController::class, 'downloadExport'])
                ->whereNumber('export')
                ->name('api.v1.reports.exports.download');
        });

        Route::prefix('notifications')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])
                ->name('api.v1.notifications.index');
            Route::post('/read-all', [NotificationController::class, 'markAllRead'])
                ->name('api.v1.notifications.read-all');
            Route::post('/dispatch-reminders', [NotificationController::class, 'dispatchReminders'])
                ->name('api.v1.notifications.dispatch-reminders');
            Route::post('/{alert}/read', [NotificationController::class, 'markRead'])
                ->whereNumber('alert')
                ->name('api.v1.notifications.read');
            Route::get('/preferences', [NotificationController::class, 'getPreferences'])
                ->name('api.v1.notifications.preferences.index');
            Route::put('/preferences', [NotificationController::class, 'upsertPreference'])
                ->name('api.v1.notifications.preferences.upsert');
        });

        Route::prefix('automation-rules')->group(function (): void {
            Route::get('/', [AutomationRuleController::class, 'index'])
                ->name('api.v1.automation-rules.index');
            Route::post('/', [AutomationRuleController::class, 'store'])
                ->name('api.v1.automation-rules.store');
            Route::get('/logs', [AutomationRuleController::class, 'logs'])
                ->name('api.v1.automation-rules.logs');
            Route::patch('/{rule}', [AutomationRuleController::class, 'update'])
                ->whereNumber('rule')
                ->name('api.v1.automation-rules.update');
            Route::delete('/{rule}', [AutomationRuleController::class, 'destroy'])
                ->whereNumber('rule')
                ->name('api.v1.automation-rules.destroy');
        });

        Route::prefix('report-subscriptions')->group(function (): void {
            Route::get('/', [AutomationRuleController::class, 'listSubscriptions'])
                ->name('api.v1.report-subscriptions.index');
            Route::post('/', [AutomationRuleController::class, 'storeSubscription'])
                ->name('api.v1.report-subscriptions.store');
            Route::delete('/{subscription}', [AutomationRuleController::class, 'destroySubscription'])
                ->whereNumber('subscription')
                ->name('api.v1.report-subscriptions.destroy');
        });

        Route::prefix('intelligence')->group(function (): void {
            Route::get('/insights', [IntelligenceController::class, 'listInsights'])
                ->name('api.v1.intelligence.insights.index');
            Route::post('/insights/generate', [IntelligenceController::class, 'generateInsights'])
                ->name('api.v1.intelligence.insights.generate');
            Route::post('/explain', [IntelligenceController::class, 'explainContext'])
                ->name('api.v1.intelligence.explain');
            Route::get('/conversations', [IntelligenceController::class, 'listConversations'])
                ->name('api.v1.intelligence.conversations.index');
            Route::post('/conversations/messages', [IntelligenceController::class, 'sendMessage'])
                ->name('api.v1.intelligence.conversations.messages.store');
        });

        Route::prefix('portability')->group(function (): void {
            Route::get('/summary', [DataPortabilityController::class, 'summary'])
                ->name('api.v1.portability.summary');
            Route::get('/download', [DataPortabilityController::class, 'download'])
                ->name('api.v1.portability.download');
        });
    });
});
