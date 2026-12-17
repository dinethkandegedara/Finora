<?php

declare(strict_types=1);

namespace App\Domains\Documents\Traits;

use App\Domains\Documents\Models\DocumentAttachment;
use App\Domains\Documents\Models\FinancialDocument;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

trait HasFinancialDocuments
{
    /**
     * @return HasManyThrough<FinancialDocument, DocumentAttachment, $this>
     */
    public function financialDocuments(): HasManyThrough
    {
        return $this->hasManyThrough(
            FinancialDocument::class,
            DocumentAttachment::class,
            'attachable_id',
            'id',
            'id',
            'financial_document_id',
        );
    }
}
