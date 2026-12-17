<?php

declare(strict_types=1);

namespace App\Domains\Reports\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Reports\Models\ReportExport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReportExportService
{
    public function __construct(
        private readonly ReportFilterResolver $filterResolver,
        private readonly IncomeExpenseReportService $incomeExpenseService,
        private readonly CashFlowAndNetWorthReportService $cashFlowNetWorthService,
        private readonly PortfolioReportsService $portfolioReportsService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function generate(User $user, string $reportType, string $format, array $filters = []): ReportExport
    {
        $filter = $this->filterResolver->resolve($user, $filters);

        $payload = match ($reportType) {
            'income_statement' => $this->incomeExpenseService->incomeStatement($user, $filter),
            'expense_breakdown' => $this->incomeExpenseService->expenseBreakdown($user, $filter),
            'cash_flow' => $this->cashFlowNetWorthService->cashFlowStatement($user, $filter),
            'net_worth' => $this->cashFlowNetWorthService->netWorthStatement($user, $filter),
            'debt' => $this->portfolioReportsService->debtReport($user, $filter),
            'assets' => $this->portfolioReportsService->assetReport($user, $filter),
            default => $this->incomeExpenseService->incomeStatement($user, $filter),
        };

        $ext = $format === 'pdf' ? 'pdf' : 'csv';
        $content = $format === 'pdf'
            ? $this->renderMinimalPdf($reportType, $payload)
            : $this->renderCsv($reportType, $payload);

        $uuid = (string) Str::uuid();
        $path = sprintf('report_exports/%d/%s.%s', $user->id, $uuid, $ext);
        Storage::disk('private')->put($path, $content);

        return ReportExport::query()->create([
            'user_id' => $user->id,
            'report_type' => $reportType,
            'format' => $ext,
            'status' => 'completed',
            'filters_json' => $filter->toMetaArray(),
            'storage_path' => $path,
            'file_size_bytes' => strlen($content),
            'completed_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderCsv(string $reportType, array $payload): string
    {
        $lines = [
            'Report,Generated At',
            sprintf('%s,%s', $reportType, now()->toIso8601String()),
            '',
            'Key,Value',
        ];

        $summary = is_array($payload['summary'] ?? null) ? $payload['summary'] : [];
        foreach ($summary as $k => $v) {
            $lines[] = sprintf('"%s","%s"', str_replace('"', '""', (string) $k), str_replace('"', '""', (string) $v));
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function renderMinimalPdf(string $reportType, array $payload): string
    {
        $title = strtoupper(str_replace('_', ' ', $reportType));

        return "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] >> endobj\n% Finora Report: {$title}\ntrailer << /Root 1 0 R >>\n%%EOF\n";
    }
}
