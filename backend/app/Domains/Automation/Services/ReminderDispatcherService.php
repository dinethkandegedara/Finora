<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Automation\Enums\AlertSeverity;
use App\Domains\Automation\Models\FinancialAlert;
use App\Domains\Documents\Services\DocumentQueryService;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\PawnPledge;
use Carbon\CarbonImmutable;

class ReminderDispatcherService
{
    public function __construct(
        private readonly DocumentQueryService $documentQueryService,
    ) {}

    public function dispatchForUser(User $user, int $daysAhead = 30): int
    {
        $created = 0;
        $today = CarbonImmutable::today();

        // 1. Expiring documents
        $expiringDocs = $this->documentQueryService->expiring($user, $daysAhead);
        foreach ($expiringDocs as $doc) {
            if ($doc->expires_at === null) {
                continue;
            }
            $isExpired = $doc->expires_at->isPast();
            $dedupKey = sprintf('doc_expiry:%d:%s', $doc->id, $doc->expires_at->format('Y-m-d'));

            $alert = FinancialAlert::query()->withoutTenantScope()->firstOrCreate(
                ['user_id' => $user->id, 'dedup_key' => $dedupKey],
                [
                    'alert_type' => 'document_expiring',
                    'severity' => $isExpired ? AlertSeverity::Critical : AlertSeverity::Warning,
                    'title' => $isExpired ? "Document Expired: {$doc->title}" : "Document Expiring Soon: {$doc->title}",
                    'body' => sprintf('"%s" expires on %s.', $doc->title, $doc->expires_at->format('Y-m-d')),
                    'entity_type' => 'financial_document',
                    'entity_id' => $doc->id,
                    'action_url' => '/documents',
                ],
            );
            if ($alert->wasRecentlyCreated) {
                $created++;
            }
        }

        // 2. Gold pawn maturities
        $cutoff = $today->addDays($daysAhead)->format('Y-m-d');
        $pawns = PawnPledge::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('redemption_status', 'active')
            ->whereDate('maturity_date', '<=', $cutoff)
            ->get();

        foreach ($pawns as $pawn) {
            $dedupKey = sprintf('pawn_maturity:%d:%s', $pawn->id, $pawn->maturity_date->format('Y-m-d'));
            $alert = FinancialAlert::query()->withoutTenantScope()->firstOrCreate(
                ['user_id' => $user->id, 'dedup_key' => $dedupKey],
                [
                    'alert_type' => 'pawn_maturity',
                    'severity' => AlertSeverity::Critical,
                    'title' => "Gold Pawn Maturity Approaching: Ticket #{$pawn->ticket_number}",
                    'body' => sprintf('Pawn ticket #%s at %s matures on %s.', $pawn->ticket_number, $pawn->lender_name, $pawn->maturity_date->format('Y-m-d')),
                    'entity_type' => 'pawn_pledge',
                    'entity_id' => $pawn->id,
                    'action_url' => '/liabilities',
                ],
            );
            if ($alert->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }
}
