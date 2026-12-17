<?php

declare(strict_types=1);

namespace App\Domains\Documents\Enums;

use App\Domains\Accounts\Models\AccountReconciliation;
use App\Domains\Activities\Models\Vehicle;
use App\Domains\Activities\Models\VehicleServiceRecord;
use App\Domains\Assets\Models\Asset;
use App\Domains\Income\Models\IncomeRecord;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Liabilities\Models\PawnPledge;
use App\Domains\Liabilities\Models\PawnRenewal;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Database\Eloquent\Model;

enum AttachableEntityType: string
{
    case Transaction = 'transaction';
    case AccountReconciliation = 'account_reconciliation';
    case Liability = 'liability';
    case PawnPledge = 'pawn_pledge';
    case PawnRenewal = 'pawn_renewal';
    case Asset = 'asset';
    case Vehicle = 'vehicle';
    case VehicleServiceRecord = 'vehicle_service_record';
    case IncomeRecord = 'income_record';

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string
    {
        return match ($this) {
            self::Transaction => Transaction::class,
            self::AccountReconciliation => AccountReconciliation::class,
            self::Liability => Liability::class,
            self::PawnPledge => PawnPledge::class,
            self::PawnRenewal => PawnRenewal::class,
            self::Asset => Asset::class,
            self::Vehicle => Vehicle::class,
            self::VehicleServiceRecord => VehicleServiceRecord::class,
            self::IncomeRecord => IncomeRecord::class,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
