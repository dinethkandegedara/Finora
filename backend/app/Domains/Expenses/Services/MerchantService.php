<?php

declare(strict_types=1);

namespace App\Domains\Expenses\Services;

use App\Domains\Expenses\Models\ExpenseDetail;
use App\Domains\Expenses\Models\Merchant;
use App\Domains\Expenses\Models\SpendingLimit;
use App\Domains\Expenses\Models\Subscription;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionStatus;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class MerchantService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function list(User $user, ?string $search = null): array
    {
        $query = Merchant::query()
            ->withoutTenantScope()
            ->with('defaultCategory')
            ->where('user_id', $user->id)
            ->orderBy('name');

        if ($search !== null && trim($search) !== '') {
            $term = '%'.mb_strtolower(trim($search)).'%';
            $query->where('normalized_name', 'like', $term);
        }

        $merchants = $query->get();

        $stats = DB::table('expense_details as ed')
            ->join('transactions as t', 't.id', '=', 'ed.transaction_id')
            ->where('ed.user_id', $user->id)
            ->whereNotNull('ed.merchant_id')
            ->where('t.status', TransactionStatus::POSTED->value)
            ->groupBy('ed.merchant_id')
            ->selectRaw('ed.merchant_id, COUNT(*) as txn_count, COALESCE(SUM(ed.personal_share_amount * t.fx_rate_to_base), 0) as total_spend_base')
            ->get()
            ->keyBy('merchant_id');

        $out = [];
        foreach ($merchants as $m) {
            $st = $stats->get($m->id);
            $out[] = [
                'id' => $m->id,
                'name' => $m->name,
                'normalized_name' => $m->normalized_name,
                'default_category_id' => $m->default_category_id,
                'default_category_name' => $m->defaultCategory !== null ? $m->defaultCategory->name : null,
                'website_url' => $m->website_url,
                'notes' => $m->notes,
                'transaction_count' => $st !== null ? (int) $st->txn_count : 0,
                'total_spend_base' => $st !== null
                    ? BigDecimal::of((string) $st->total_spend_base)->toScale(4, RoundingMode::HalfUp)->__toString()
                    : '0.0000',
            ];
        }

        return $out;
    }

    public function merge(User $user, Merchant $source, Merchant $target): Merchant
    {
        if ($source->id === $target->id) {
            throw new FinoraDomainException(
                ErrorCode::VALIDATION_FAILED,
                'Cannot merge a merchant into itself.',
                422,
            );
        }

        DB::transaction(static function () use ($user, $source, $target): void {
            ExpenseDetail::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('merchant_id', $source->id)
                ->update(['merchant_id' => $target->id]);

            Subscription::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('merchant_id', $source->id)
                ->update(['merchant_id' => $target->id]);

            SpendingLimit::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->where('merchant_id', $source->id)
                ->update(['merchant_id' => $target->id]);

            $source->delete();
        });

        return $target->refresh();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function topMerchants(User $user, ?string $dateFrom = null, ?string $dateTo = null, int $limit = 10): array
    {
        $limit = min(max($limit, 1), 25);

        $query = DB::table('expense_details as ed')
            ->join('transactions as t', 't.id', '=', 'ed.transaction_id')
            ->join('merchants as m', 'm.id', '=', 'ed.merchant_id')
            ->where('ed.user_id', $user->id)
            ->where('t.status', TransactionStatus::POSTED->value);

        if ($dateFrom !== null && $dateFrom !== '') {
            $query->whereDate('t.transaction_date', '>=', $dateFrom);
        }
        if ($dateTo !== null && $dateTo !== '') {
            $query->whereDate('t.transaction_date', '<=', $dateTo);
        }

        $rows = $query
            ->groupBy('m.id', 'm.name')
            ->selectRaw('m.id as merchant_id, m.name, COUNT(*) as transaction_count, COALESCE(SUM(ed.personal_share_amount * t.fx_rate_to_base), 0) as total_spend_base')
            ->orderByDesc('total_spend_base')
            ->limit($limit)
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'merchant_id' => (int) $row->merchant_id,
                'name' => (string) $row->name,
                'transaction_count' => (int) $row->transaction_count,
                'total_spend_base' => BigDecimal::of((string) $row->total_spend_base)->toScale(4, RoundingMode::HalfUp)->__toString(),
            ];
        }

        return $out;
    }
}
