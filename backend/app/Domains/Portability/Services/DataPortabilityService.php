<?php

declare(strict_types=1);

namespace App\Domains\Portability\Services;

use App\Domains\Accounts\Models\FinancialAccount;
use App\Domains\Assets\Models\Asset;
use App\Domains\Budgets\Models\Budget;
use App\Domains\Categories\Models\Category;
use App\Domains\Documents\Models\FinancialDocument;
use App\Domains\Goals\Models\FinancialGoal;
use App\Domains\Identity\Models\User;
use App\Domains\Liabilities\Models\Liability;
use App\Domains\Transactions\Models\Transaction;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DataPortabilityService
{
    /**
     * Generates a complete, deterministic JSON portability archive for the authenticated user
     * on Storage::disk('private') with a SHA-256 integrity checksum.
     *
     * @return array{path: string, filename: string, sha256: string, size_bytes: int, counts: array<string, int>}
     */
    public function exportUserArchive(User $user): array
    {
        $accounts = FinancialAccount::query()->withoutTenantScope()->where('user_id', $user->id)->get()->toArray();
        $categories = Category::query()->withoutTenantScope()->where('user_id', $user->id)->get()->toArray();
        $transactions = Transaction::query()->withoutTenantScope()->where('user_id', $user->id)->orderBy('transaction_date')->get()->toArray();
        $budgets = Budget::query()->withoutTenantScope()->where('user_id', $user->id)->get()->toArray();
        $liabilities = Liability::query()->withoutTenantScope()->where('user_id', $user->id)->get()->toArray();
        $assets = Asset::query()->withoutTenantScope()->where('user_id', $user->id)->get()->toArray();
        $goals = FinancialGoal::query()->withoutTenantScope()->where('user_id', $user->id)->get()->toArray();
        $documents = FinancialDocument::query()->withoutTenantScope()->where('user_id', $user->id)->get([
            'id', 'public_uuid', 'title', 'document_category', 'original_filename', 'detected_mime_type', 'file_size_bytes', 'sha256_checksum', 'document_date', 'expires_at',
        ])->toArray();

        $archive = [
            'schema_version' => '1.0.0',
            'exported_at' => now()->toIso8601String(),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'data' => [
                'accounts' => $accounts,
                'categories' => $categories,
                'transactions' => $transactions,
                'budgets' => $budgets,
                'liabilities' => $liabilities,
                'assets' => $assets,
                'goals' => $goals,
                'documents' => $documents,
            ],
        ];

        $json = (string) json_encode($archive, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $sha256 = hash('sha256', $json);
        $uuid = (string) Str::uuid();
        $path = sprintf('portability/%d/finora-archive-%s.json', $user->id, $uuid);

        Storage::disk('private')->put($path, $json);

        return [
            'path' => $path,
            'filename' => sprintf('finora-export-%s.json', now()->format('Y-m-d')),
            'sha256' => $sha256,
            'size_bytes' => strlen($json),
            'counts' => [
                'accounts' => count($accounts),
                'categories' => count($categories),
                'transactions' => count($transactions),
                'budgets' => count($budgets),
                'liabilities' => count($liabilities),
                'assets' => count($assets),
                'goals' => count($goals),
                'documents' => count($documents),
            ],
        ];
    }
}
