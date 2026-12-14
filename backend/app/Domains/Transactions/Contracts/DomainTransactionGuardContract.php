<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Contracts;

use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;

interface DomainTransactionGuardContract
{
    /**
     * Returns true if this guard owns transactions for the given source_module.
     */
    public function supportsModule(string $sourceModule): bool;

    /**
     * Called before a domain-linked transaction is edited or voided via the generic API.
     * Implementations may throw a FinoraDomainException if mutation must happen from the owning module.
     */
    public function assertMutable(User $user, Transaction $transaction, string $action): void;
}
