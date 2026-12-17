<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Accounts\Listeners\SyncAccountBalanceOnLedgerPosted;
use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Accounts\Policies\FinancialAccountPolicy;
use App\Domains\Activities\Models\IncomeActivity;
use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Policies\IncomeActivityPolicy;
use App\Domains\Activities\Policies\VehiclePolicy;
use App\Domains\Assets\Listeners\SyncGoldAssetPledgeStatus;
use App\Domains\Assets\Models\Asset;
use App\Domains\Assets\Policies\AssetPolicy;
use App\Domains\Budgets\Contracts\EarmarkedGoalsTotalContract;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Budgets\Policies\BudgetPolicy;
use App\Domains\Calendar\Models\RecurringSchedule;
use App\Domains\Calendar\Models\ScheduleOccurrence;
use App\Domains\Calendar\Policies\RecurringSchedulePolicy;
use App\Domains\Categories\Listeners\ProvisionUserStarterCategories;
use App\Domains\Categories\Models\CategorizationRule;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Models\Tag;
use App\Domains\Categories\Policies\CategorizationRulePolicy;
use App\Domains\Categories\Policies\CategoryPolicy;
use App\Domains\Categories\Policies\TagPolicy;
use App\Domains\Documents\Contracts\MalwareScannerContract;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Documents\Policies\FinancialDocumentPolicy;
use App\Domains\Documents\Services\NullMalwareScanner;
use App\Domains\Intelligence\Contracts\AiGatewayContract;
use App\Domains\Intelligence\Services\DeterministicFallbackAiGateway;
use App\Domains\Expenses\Models\Merchant;
use App\Domains\Expenses\Models\SpendingLimit;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Expenses\Policies\MerchantPolicy;
use App\Domains\Expenses\Policies\SpendingLimitPolicy;
use App\Domains\Expenses\Policies\SubscriptionPolicy;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Goals\Policies\FinancialGoalPolicy;
use App\Domains\Goals\Services\GoalEarmarkService;
use App\Domains\Identity\Events\UserRegistered;
use App\Domains\Identity\Models\UserSession;
use App\Domains\Identity\Policies\UserSessionPolicy;
use App\Domains\Income\Models\ExpectedIncome;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Income\Models\IncomeSource;
use App\Domains\Income\Policies\ExpectedIncomePolicy;
use App\Domains\Income\Policies\IncomeRecordPolicy;
use App\Domains\Income\Policies\IncomeSourcePolicy;
use App\Domains\Ledger\Events\JournalEntryPosted;
use App\Domains\Ledger\Listeners\ProvisionUserSystemLedgerAccounts;
use App\Domains\Ledger\Listeners\SyncLedgerSnapshotsOnJournalPosted;
use App\Domains\Ledger\Models\JournalEntry;
use App\Domains\Ledger\Policies\JournalEntryPolicy;
use App\Domains\Liabilities\Events\GoldPawnCreated;
use App\Domains\Liabilities\Events\GoldPawnRedeemed;
use App\Domains\Liabilities\Models\DebtReceivable;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\PawnPledge;
use App\Domains\Liabilities\Policies\DebtReceivablePolicy;
use App\Domains\Liabilities\Policies\LiabilityPolicy;
use App\Domains\Liabilities\Policies\PawnPledgePolicy;
use App\Domains\Planning\Models\FinancialScenario;
use App\Domains\Planning\Policies\FinancialScenarioPolicy;
use App\Domains\Transactions\Models\ImportBatch;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionTemplate;
use App\Domains\Transactions\Policies\ImportBatchPolicy;
use App\Domains\Transactions\Policies\TransactionPolicy;
use App\Domains\Transactions\Policies\TransactionTemplatePolicy;
use App\Shared\Money\MoneyMathService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MoneyMathService::class);
        $this->app->bind(EarmarkedGoalsTotalContract::class, GoalEarmarkService::class);
        $this->app->bind(MalwareScannerContract::class, NullMalwareScanner::class);
        $this->app->bind(AiGatewayContract::class, DeterministicFallbackAiGateway::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::policy(UserSession::class, UserSessionPolicy::class);
        Gate::policy(JournalEntry::class, JournalEntryPolicy::class);
        Gate::policy(FinancialAccount::class, FinancialAccountPolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Tag::class, TagPolicy::class);
        Gate::policy(CategorizationRule::class, CategorizationRulePolicy::class);
        Gate::policy(Transaction::class, TransactionPolicy::class);
        Gate::policy(TransactionTemplate::class, TransactionTemplatePolicy::class);
        Gate::policy(ImportBatch::class, ImportBatchPolicy::class);
        Gate::policy(IncomeSource::class, IncomeSourcePolicy::class);
        Gate::policy(IncomeRecord::class, IncomeRecordPolicy::class);
        Gate::policy(ExpectedIncome::class, ExpectedIncomePolicy::class);
        Gate::policy(Merchant::class, MerchantPolicy::class);
        Gate::policy(SpendingLimit::class, SpendingLimitPolicy::class);
        Gate::policy(Subscription::class, SubscriptionPolicy::class);
        Gate::policy(RecurringSchedule::class, RecurringSchedulePolicy::class);
        Gate::policy(ScheduleOccurrence::class, RecurringSchedulePolicy::class);
        Gate::policy(FinancialGoal::class, FinancialGoalPolicy::class);
        Gate::policy(FinancialScenario::class, FinancialScenarioPolicy::class);
        Gate::policy(IncomeActivity::class, IncomeActivityPolicy::class);
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(Budget::class, BudgetPolicy::class);
        Gate::policy(Liability::class, LiabilityPolicy::class);
        Gate::policy(DebtReceivable::class, DebtReceivablePolicy::class);
        Gate::policy(PawnPledge::class, PawnPledgePolicy::class);
        Gate::policy(Asset::class, AssetPolicy::class);
        Gate::policy(FinancialDocument::class, FinancialDocumentPolicy::class);

        Event::listen(UserRegistered::class, ProvisionUserSystemLedgerAccounts::class);
        Event::listen(UserRegistered::class, ProvisionUserStarterCategories::class);
        Event::listen(JournalEntryPosted::class, SyncLedgerSnapshotsOnJournalPosted::class);
        Event::listen(JournalEntryPosted::class, SyncAccountBalanceOnLedgerPosted::class);
        Event::listen(GoldPawnCreated::class, [SyncGoldAssetPledgeStatus::class, 'handleCreated']);
        Event::listen(GoldPawnRedeemed::class, [SyncGoldAssetPledgeStatus::class, 'handleRedeemed']);
    }
}
