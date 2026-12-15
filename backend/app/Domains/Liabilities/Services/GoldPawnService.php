<?php

declare(strict_types=1);

namespace App\Domains\Liabilities\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\DTOs\LiabilityTermsDto;
use App\Domains\Liabilities\Enums\DayCountBasis;
use App\Domains\Liabilities\Enums\InterestConvention;
use App\Domains\Liabilities\Enums\LiabilityStatus;
use App\Domains\Liabilities\Enums\LiabilityType;
use App\Domains\Liabilities\Enums\PawnRedemptionStatus;
use App\Domains\Liabilities\Enums\PaymentFrequency;
use App\Domains\Liabilities\Enums\PaymentType;
use App\Domains\Liabilities\Events\GoldPawnCreated;
use App\Domains\Liabilities\Events\GoldPawnRedeemed;
use App\Domains\Liabilities\Events\GoldPawnRenewed;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\PawnItem;
use App\Domains\Liabilities\Models\PawnPledge;
use App\Domains\Liabilities\Models\PawnRenewal;
use App\Domains\Liabilities\Strategies\InterestStrategyFactory;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GoldPawnService
{
    public function __construct(
        private readonly LiabilityManagementService $liabilityService,
        private readonly InterestStrategyFactory $strategyFactory,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summaryAndList(User $user, ?string $status = null): array
    {
        $query = PawnPledge::query()
            ->withoutTenantScope()
            ->with(['liability', 'items', 'renewals'])
            ->where('user_id', $user->id)
            ->orderBy('maturity_date');

        if ($status !== null && $status !== '') {
            $query->where('redemption_status', $status);
        }

        $pledges = $query->get();
        $today = Carbon::today();
        $todayStr = $today->toDateString();

        $activeCount = 0;
        $maturing30 = 0;
        $totalNetGold = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalPrincipal = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
        $totalAccrued = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);

        $serialized = [];
        foreach ($pledges as $p) {
            if ($p->redemption_status === PawnRedemptionStatus::ACTIVE) {
                $quote = $this->redemptionQuote($p, $todayStr);
                $activeCount++;
                $totalNetGold = $totalNetGold->plus($p->total_net_gold_weight_grams)->toScale(4, RoundingMode::HalfUp);
                $totalPrincipal = $totalPrincipal->plus($p->liability->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
                $totalAccrued = $totalAccrued->plus((string) $quote['accrued_interest'])->toScale(4, RoundingMode::HalfUp);
                if ((int) $quote['days_until_maturity'] <= 30) {
                    $maturing30++;
                }
            } else {
                $quote = null;
            }

            $serialized[] = $this->serializePledge($p, $quote);
        }

        return [
            'summary' => [
                'active_pledges_count' => $activeCount,
                'total_pledged_net_gold_grams' => $totalNetGold->__toString(),
                'total_pawn_principal_base' => $totalPrincipal->__toString(),
                'total_accrued_interest_base' => $totalAccrued->__toString(),
                'maturing_within_30_days_count' => $maturing30,
            ],
            'pledges' => $serialized,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): PawnPledge
    {
        return DB::transaction(function () use ($user, $data): PawnPledge {
            /** @var list<array<string, mixed>> $items */
            $items = is_array($data['items']) ? array_values($data['items']) : [];
            if ($items === []) {
                throw new FinoraDomainException(ErrorCode::VALIDATION_FAILED, 'At least one pledged gold item is required.', 422);
            }

            $totalGross = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $totalNet = BigDecimal::zero()->toScale(4, RoundingMode::HalfUp);
            $preparedItems = [];

            foreach ($items as $item) {
                $gross = BigDecimal::of((string) $item['gross_weight_grams'])->toScale(4, RoundingMode::HalfUp);
                $stone = BigDecimal::of((string) ($item['stone_deduction_grams'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
                $net = $gross->minus($stone)->toScale(4, RoundingMode::HalfUp);

                if (! $net->isPositive()) {
                    throw new FinoraDomainException(
                        ErrorCode::VALIDATION_FAILED,
                        'Net gold weight (gross - stone deduction) must be strictly positive.',
                        422,
                    );
                }

                $totalGross = $totalGross->plus($gross)->toScale(4, RoundingMode::HalfUp);
                $totalNet = $totalNet->plus($net)->toScale(4, RoundingMode::HalfUp);

                $preparedItems[] = [
                    'item_description' => trim((string) $item['item_description']),
                    'quantity' => isset($item['quantity']) ? (int) $item['quantity'] : 1,
                    'karat_purity' => BigDecimal::of((string) $item['karat_purity'])->toScale(2, RoundingMode::HalfUp)->__toString(),
                    'gross_weight_grams' => $gross->__toString(),
                    'stone_deduction_grams' => $stone->__toString(),
                    'net_gold_weight_grams' => $net->__toString(),
                    'assessed_value' => isset($item['assessed_value']) ? BigDecimal::of((string) $item['assessed_value'])->toScale(4, RoundingMode::HalfUp)->__toString() : null,
                    'linked_asset_id' => isset($item['linked_asset_id']) ? (int) $item['linked_asset_id'] : null,
                ];
            }

            $minDays = isset($data['minimum_interest_days']) ? (int) $data['minimum_interest_days'] : 0;
            /** @var array<string, mixed> $customConfig */
            $customConfig = isset($data['custom_rule_config']) && is_array($data['custom_rule_config'])
                ? $data['custom_rule_config']
                : [];
            if ($minDays > 0 && ! isset($customConfig['minimum_interest_days'])) {
                $customConfig['minimum_interest_days'] = $minDays;
            }
            if (isset($data['ticket_fee'])) {
                $customConfig['ticket_fee'] = (string) $data['ticket_fee'];
            }

            $liability = $this->liabilityService->create($user, [
                'name' => (string) ($data['name'] ?? ('Gold Pawn — '.$data['ticket_number'])),
                'liability_type' => LiabilityType::GOLD_PAWN->value,
                'lender_name' => (string) $data['lender_name'],
                'account_reference' => (string) $data['ticket_number'],
                'currency_code' => $data['currency_code'] ?? null,
                'principal_original' => (string) $data['principal_amount'],
                'interest_convention' => (string) ($data['interest_convention'] ?? InterestConvention::CUSTOM_TIERED->value),
                'day_count_basis' => (string) ($data['day_count_basis'] ?? DayCountBasis::ACT_365->value),
                'interest_rate' => (string) $data['interest_rate'],
                'payment_frequency' => PaymentFrequency::MATURITY_BULLET->value,
                'term_periods' => null,
                'start_date' => (string) $data['pawn_date'],
                'maturity_date' => (string) $data['maturity_date'],
                'custom_rule_config' => $customConfig !== [] ? $customConfig : null,
                'is_existing_liability' => (bool) ($data['is_existing_pawn'] ?? true),
                'disbursement_account_id' => $data['disbursement_account_id'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $pledge = PawnPledge::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'liability_id' => $liability->id,
                'lender_name' => trim((string) $data['lender_name']),
                'branch_name' => isset($data['branch_name']) ? trim((string) $data['branch_name']) : null,
                'ticket_number' => trim((string) $data['ticket_number']),
                'pawn_date' => (string) $data['pawn_date'],
                'renewal_due_date' => isset($data['renewal_due_date']) ? (string) $data['renewal_due_date'] : null,
                'maturity_date' => (string) $data['maturity_date'],
                'total_gross_weight_grams' => $totalGross->__toString(),
                'total_net_gold_weight_grams' => $totalNet->__toString(),
                'assessed_gold_value' => isset($data['assessed_gold_value']) ? BigDecimal::of((string) $data['assessed_gold_value'])->toScale(4, RoundingMode::HalfUp)->__toString() : null,
                'minimum_interest_days' => $minDays,
                'redemption_status' => PawnRedemptionStatus::ACTIVE,
                'receipt_reference' => isset($data['receipt_reference']) ? trim((string) $data['receipt_reference']) : null,
                'linked_asset_id' => isset($data['linked_asset_id']) ? (int) $data['linked_asset_id'] : null,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            foreach ($preparedItems as $itemData) {
                PawnItem::query()->withoutTenantScope()->create([
                    'user_id' => $user->id,
                    'pawn_pledge_id' => $pledge->id,
                    ...$itemData,
                ]);
            }

            GoldPawnCreated::dispatch($user->id, $pledge->id, $liability->id, $pledge->linked_asset_id);

            return $pledge->refresh()->load(['liability', 'items', 'renewals']);
        });
    }

    /**
     * Pure read-only redemption payoff quote for any target date.
     *
     * @return array<string, mixed>
     */
    public function redemptionQuote(PawnPledge $pledge, string $redemptionDate): array
    {
        $pledge->loadMissing('liability');
        $liability = $pledge->liability;
        $principal = BigDecimal::of($liability->principal_outstanding)->toScale(4, RoundingMode::HalfUp);
        $unpaidFees = BigDecimal::of($liability->unpaid_fees)->toScale(4, RoundingMode::HalfUp);
        $existingAccrued = BigDecimal::of($liability->accrued_interest_unpaid)->toScale(4, RoundingMode::HalfUp);

        $terms = LiabilityTermsDto::fromModel($liability);
        $strategy = $this->strategyFactory->make($liability->interest_convention);
        $accrual = $strategy->accrueInterest(
            $terms,
            $principal->__toString(),
            $liability->last_accrual_date->toDateString(),
            $redemptionDate,
        );

        $accruedInterest = $existingAccrued->plus($accrual->interestAmount)->toScale(4, RoundingMode::HalfUp);
        $ticketFee = BigDecimal::of($accrual->feesAmount)->toScale(4, RoundingMode::HalfUp);
        $totalRedemption = $principal->plus($accruedInterest)->plus($unpaidFees)->plus($ticketFee)->toScale(4, RoundingMode::HalfUp);

        $target = Carbon::parse($redemptionDate)->startOfDay();
        $maturity = $pledge->maturity_date->copy()->startOfDay();
        $daysUntilMaturity = (int) $target->diffInDays($maturity, false);

        return [
            'pledge_id' => $pledge->id,
            'currency_code' => $liability->currency_code,
            'redemption_date' => $redemptionDate,
            'principal_outstanding' => $principal->__toString(),
            'days_elapsed' => $accrual->actualDays,
            'billable_days' => $accrual->effectiveDays,
            'accrued_interest' => $accruedInterest->__toString(),
            'unpaid_fees' => $unpaidFees->__toString(),
            'ticket_fee' => $ticketFee->__toString(),
            'total_redemption_amount' => $totalRedemption->__toString(),
            'days_until_maturity' => $daysUntilMaturity,
            'is_overdue_maturity' => $daysUntilMaturity < 0,
        ];
    }

    /**
     * Renews a gold pawn (interest-only OR partial principal reduction) and resets accrual clock.
     *
     * @param  array<string, mixed>  $data
     */
    public function renew(User $user, PawnPledge $pledge, array $data): PawnPledge
    {
        return DB::transaction(function () use ($user, $pledge, $data): PawnPledge {
            /** @var PawnPledge $lockedPledge */
            $lockedPledge = PawnPledge::query()->withoutTenantScope()->lockForUpdate()->with('liability')->findOrFail($pledge->id);

            if (in_array($lockedPledge->redemption_status, [PawnRedemptionStatus::REDEEMED, PawnRedemptionStatus::FORFEITED], true)) {
                throw new FinoraDomainException(
                    ErrorCode::PAWN_ALREADY_REDEEMED,
                    'Cannot renew an already redeemed or forfeited gold pawn pledge.',
                    409,
                );
            }

            $renewalDate = (string) $data['renewal_date'];
            $quote = $this->redemptionQuote($lockedPledge, $renewalDate);

            $interestPaid = isset($data['interest_paid'])
                ? BigDecimal::of((string) $data['interest_paid'])->toScale(4, RoundingMode::HalfUp)
                : BigDecimal::of((string) $quote['accrued_interest'])->toScale(4, RoundingMode::HalfUp);
            $principalReduced = BigDecimal::of((string) ($data['principal_reduced'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $renewalFeePaid = BigDecimal::of((string) ($data['renewal_fee_paid'] ?? '0'))->toScale(4, RoundingMode::HalfUp);
            $totalCash = $interestPaid->plus($principalReduced)->plus($renewalFeePaid)->toScale(4, RoundingMode::HalfUp);

            $payment = null;
            if ($totalCash->isPositive()) {
                $payment = $this->liabilityService->recordRepayment($user, $lockedPledge->liability, [
                    'financial_account_id' => (int) $data['financial_account_id'],
                    'payment_date' => $renewalDate,
                    'payment_type' => $principalReduced->isPositive() ? PaymentType::REGULAR->value : PaymentType::INTEREST_ONLY->value,
                    'total_paid' => $totalCash->__toString(),
                    'principal_component' => $principalReduced->__toString(),
                    'interest_component' => $interestPaid->__toString(),
                    'fee_component' => $renewalFeePaid->__toString(),
                    'notes' => isset($data['notes']) ? (string) $data['notes'] : 'Gold pawn renewal',
                ]);
            }

            /** @var Liability $freshLiability */
            $freshLiability = $lockedPledge->liability->refresh();
            $freshLiability->update([
                'last_accrual_date' => $renewalDate,
                'maturity_date' => (string) $data['new_maturity_date'],
            ]);

            $newTicket = trim((string) ($data['new_ticket_number'] ?? $lockedPledge->ticket_number));
            $renewal = PawnRenewal::query()->withoutTenantScope()->create([
                'user_id' => $user->id,
                'pawn_pledge_id' => $lockedPledge->id,
                'liability_payment_id' => $payment?->id,
                'renewal_date' => $renewalDate,
                'previous_ticket_number' => $lockedPledge->ticket_number,
                'new_ticket_number' => $newTicket,
                'previous_maturity_date' => $lockedPledge->maturity_date->toDateString(),
                'new_maturity_date' => (string) $data['new_maturity_date'],
                'interest_paid' => $interestPaid->__toString(),
                'principal_reduced' => $principalReduced->__toString(),
                'renewal_fee_paid' => $renewalFeePaid->__toString(),
                'new_principal_balance' => $freshLiability->principal_outstanding,
                'receipt_reference' => isset($data['receipt_reference']) ? trim((string) $data['receipt_reference']) : null,
                'notes' => isset($data['notes']) ? (string) $data['notes'] : null,
            ]);

            $lockedPledge->update([
                'ticket_number' => $newTicket,
                'maturity_date' => (string) $data['new_maturity_date'],
                'renewal_due_date' => isset($data['new_renewal_due_date']) ? (string) $data['new_renewal_due_date'] : null,
                'receipt_reference' => isset($data['receipt_reference']) ? trim((string) $data['receipt_reference']) : $lockedPledge->receipt_reference,
                'redemption_status' => PawnRedemptionStatus::ACTIVE,
            ]);

            $this->auditLogger->record(
                eventType: 'gold_pawn.renewed',
                userId: $user->id,
                auditableType: PawnPledge::class,
                auditableId: $lockedPledge->id,
                newValues: [
                    'renewal_id' => $renewal->id,
                    'interest_paid' => $interestPaid->__toString(),
                    'principal_reduced' => $principalReduced->__toString(),
                    'new_principal_balance' => $freshLiability->principal_outstanding,
                ],
            );

            GoldPawnRenewed::dispatch($user->id, $lockedPledge->id, $renewal->id, $freshLiability->principal_outstanding);

            return $lockedPledge->refresh()->load(['liability', 'items', 'renewals']);
        });
    }

    /**
     * Redeems a gold pawn pledge in full, zeroes liability, and dispatches GoldPawnRedeemed.
     *
     * @param  array<string, mixed>  $data
     */
    public function redeem(User $user, PawnPledge $pledge, array $data): PawnPledge
    {
        return DB::transaction(function () use ($user, $pledge, $data): PawnPledge {
            /** @var PawnPledge $lockedPledge */
            $lockedPledge = PawnPledge::query()->withoutTenantScope()->lockForUpdate()->with('liability')->findOrFail($pledge->id);

            if (in_array($lockedPledge->redemption_status, [PawnRedemptionStatus::REDEEMED, PawnRedemptionStatus::FORFEITED], true)) {
                throw new FinoraDomainException(
                    ErrorCode::PAWN_ALREADY_REDEEMED,
                    'Gold pawn pledge is already redeemed or forfeited.',
                    409,
                );
            }

            $redemptionDate = (string) $data['redemption_date'];
            $quote = $this->redemptionQuote($lockedPledge, $redemptionDate);

            $principalComp = BigDecimal::of((string) $quote['principal_outstanding'])->toScale(4, RoundingMode::HalfUp);
            $interestComp = isset($data['interest_paid'])
                ? BigDecimal::of((string) $data['interest_paid'])->toScale(4, RoundingMode::HalfUp)
                : BigDecimal::of((string) $quote['accrued_interest'])->toScale(4, RoundingMode::HalfUp);
            $feeComp = isset($data['fee_paid'])
                ? BigDecimal::of((string) $data['fee_paid'])->toScale(4, RoundingMode::HalfUp)
                : BigDecimal::of((string) $quote['unpaid_fees'])->plus((string) $quote['ticket_fee'])->toScale(4, RoundingMode::HalfUp);
            $totalPaid = $principalComp->plus($interestComp)->plus($feeComp)->toScale(4, RoundingMode::HalfUp);

            $this->liabilityService->recordRepayment($user, $lockedPledge->liability, [
                'financial_account_id' => (int) $data['financial_account_id'],
                'payment_date' => $redemptionDate,
                'payment_type' => PaymentType::EARLY_SETTLEMENT->value,
                'total_paid' => $totalPaid->__toString(),
                'principal_component' => $principalComp->__toString(),
                'interest_component' => $interestComp->__toString(),
                'fee_component' => $feeComp->__toString(),
                'notes' => isset($data['notes']) ? (string) $data['notes'] : 'Gold pawn full redemption',
            ]);

            $lockedPledge->liability->update([
                'principal_outstanding' => '0.0000',
                'accrued_interest_unpaid' => '0.0000',
                'unpaid_fees' => '0.0000',
                'status' => LiabilityStatus::PAID_OFF,
            ]);

            $lockedPledge->update([
                'redemption_status' => PawnRedemptionStatus::REDEEMED,
                'redeemed_at' => $redemptionDate,
                'receipt_reference' => isset($data['receipt_reference']) ? trim((string) $data['receipt_reference']) : $lockedPledge->receipt_reference,
            ]);

            $this->auditLogger->record(
                eventType: 'gold_pawn.redeemed',
                userId: $user->id,
                auditableType: PawnPledge::class,
                auditableId: $lockedPledge->id,
                newValues: [
                    'redemption_date' => $redemptionDate,
                    'total_paid' => $totalPaid->__toString(),
                ],
            );

            GoldPawnRedeemed::dispatch(
                $user->id,
                $lockedPledge->id,
                $lockedPledge->liability_id,
                $lockedPledge->linked_asset_id,
                $redemptionDate,
            );

            return $lockedPledge->refresh()->load(['liability', 'items', 'renewals']);
        });
    }

    /**
     * @param  array<string, mixed>|null  $quote
     * @return array<string, mixed>
     */
    public function serializePledge(PawnPledge $p, ?array $quote = null): array
    {
        return [
            'id' => $p->id,
            'liability_id' => $p->liability_id,
            'lender_name' => $p->lender_name,
            'branch_name' => $p->branch_name,
            'ticket_number' => $p->ticket_number,
            'pawn_date' => $p->pawn_date->toDateString(),
            'renewal_due_date' => $p->renewal_due_date?->toDateString(),
            'maturity_date' => $p->maturity_date->toDateString(),
            'total_gross_weight_grams' => $p->total_gross_weight_grams,
            'total_net_gold_weight_grams' => $p->total_net_gold_weight_grams,
            'assessed_gold_value' => $p->assessed_gold_value,
            'minimum_interest_days' => $p->minimum_interest_days,
            'redemption_status' => $p->redemption_status->value,
            'redeemed_at' => $p->redeemed_at?->toDateString(),
            'receipt_reference' => $p->receipt_reference,
            'notes' => $p->notes,
            'liability' => [
                'id' => $p->liability->id,
                'currency_code' => $p->liability->currency_code,
                'principal_original' => $p->liability->principal_original,
                'principal_outstanding' => $p->liability->principal_outstanding,
                'interest_rate' => $p->liability->interest_rate,
                'interest_convention' => $p->liability->interest_convention->value,
                'last_accrual_date' => $p->liability->last_accrual_date->toDateString(),
                'status' => $p->liability->status->value,
            ],
            'items' => $p->items->map(static fn (PawnItem $i): array => [
                'id' => $i->id,
                'item_description' => $i->item_description,
                'quantity' => $i->quantity,
                'karat_purity' => $i->karat_purity,
                'gross_weight_grams' => $i->gross_weight_grams,
                'stone_deduction_grams' => $i->stone_deduction_grams,
                'net_gold_weight_grams' => $i->net_gold_weight_grams,
                'assessed_value' => $i->assessed_value,
            ])->values()->all(),
            'renewals' => $p->renewals->sortByDesc('renewal_date')->map(static fn (PawnRenewal $r): array => [
                'id' => $r->id,
                'renewal_date' => $r->renewal_date->toDateString(),
                'previous_ticket_number' => $r->previous_ticket_number,
                'new_ticket_number' => $r->new_ticket_number,
                'previous_maturity_date' => $r->previous_maturity_date->toDateString(),
                'new_maturity_date' => $r->new_maturity_date->toDateString(),
                'interest_paid' => $r->interest_paid,
                'principal_reduced' => $r->principal_reduced,
                'renewal_fee_paid' => $r->renewal_fee_paid,
                'new_principal_balance' => $r->new_principal_balance,
                'receipt_reference' => $r->receipt_reference,
            ])->values()->all(),
            'live_quote' => $quote,
        ];
    }
}
