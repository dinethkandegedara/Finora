<?php

declare(strict_types=1);

namespace App\Domains\Transactions\Http\Resources;

use App\Domains\Transactions\Models\TransactionSplit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TransactionSplit
 */
class TransactionSplitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'category' => $this->relationLoaded('category') ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'icon_key' => $this->category->icon_key,
                'color_token' => $this->category->color_token,
            ] : null,
            'amount' => $this->amount,
            'base_amount' => $this->base_amount,
            'memo' => $this->memo,
            'sort_order' => $this->sort_order,
            'tags' => $this->relationLoaded('tags')
                ? $this->tags->map(fn ($t): array => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'color_token' => $t->color_token,
                ])->values()->all()
                : [],
        ];
    }
}
