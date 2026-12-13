<?php

declare(strict_types=1);

namespace App\Domains\Ledger\Contracts;

interface FxFeedProviderContract
{
    /**
     * Fetch exchange rates for a base currency on a given ISO date (YYYY-MM-DD).
     *
     * @return array<string, string> Map of target currency code => 10-decimal rate string
     */
    public function fetchRates(string $baseCurrencyCode, string $date): array;
}
