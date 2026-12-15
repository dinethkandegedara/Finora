<?php

declare(strict_types=1);

namespace App\Domains\Assets\Enums;

enum AssetType: string
{
    case VEHICLE = 'vehicle';
    case PROPERTY = 'property';
    case GOLD_JEWELLERY = 'gold_jewellery';
    case STOCK = 'stock';
    case BOND = 'bond';
    case MUTUAL_FUND = 'mutual_fund';
    case CRYPTOCURRENCY = 'cryptocurrency';
    case BUSINESS_OWNERSHIP = 'business_ownership';
    case EQUIPMENT = 'equipment';
    case OTHER_VALUABLE = 'other_valuable';

    public function isInvestmentSecurity(): bool
    {
        return in_array($this, [self::STOCK, self::BOND, self::MUTUAL_FUND, self::CRYPTOCURRENCY], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
