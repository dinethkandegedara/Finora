<?php

declare(strict_types=1);

namespace App\Domains\Categories\Services;

use App\Domains\Categories\DTOs\CategorizationCandidateDto;
use App\Domains\Categories\DTOs\CategorizationMatchResult;
use App\Domains\Categories\Models\CategorizationRule;
use App\Domains\Identity\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\NumberFormatException;

class CategorizationRuleMatcherService
{
    public function match(
        User $user,
        CategorizationCandidateDto $candidate,
        bool $recordHits = false,
    ): ?CategorizationMatchResult {
        $rules = CategorizationRule::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $matchedRuleIds = [];
        $matchedRuleNames = [];
        $assignedCategoryId = null;
        $assignedTagIds = [];

        foreach ($rules as $rule) {
            if (! $this->evaluateRule($rule, $candidate)) {
                continue;
            }

            $matchedRuleIds[] = $rule->id;
            $matchedRuleNames[] = $rule->name;

            if ($assignedCategoryId === null && $rule->assign_category_id !== null) {
                $assignedCategoryId = $rule->assign_category_id;
            }

            if (is_array($rule->assign_tag_ids)) {
                foreach ($rule->assign_tag_ids as $tagId) {
                    $intId = (int) $tagId;
                    if (! in_array($intId, $assignedTagIds, true)) {
                        $assignedTagIds[] = $intId;
                    }
                }
            }

            if ($recordHits) {
                $rule->increment('hit_count');
                $rule->forceFill(['last_matched_at' => now()])->save();
            }

            if ($rule->stop_on_match) {
                break;
            }
        }

        if ($matchedRuleIds === []) {
            return null;
        }

        return new CategorizationMatchResult(
            matchedRuleIds: $matchedRuleIds,
            matchedRuleNames: $matchedRuleNames,
            assignCategoryId: $assignedCategoryId,
            assignTagIds: $assignedTagIds,
        );
    }

    private function evaluateRule(CategorizationRule $rule, CategorizationCandidateDto $candidate): bool
    {
        $conditions = $rule->conditions_json;
        if ($conditions === []) {
            return false;
        }

        $isAny = $rule->match_logic === 'any';

        foreach ($conditions as $condition) {
            $matched = $this->evaluateCondition($condition, $candidate);
            if ($isAny && $matched) {
                return true;
            }
            if (! $isAny && ! $matched) {
                return false;
            }
        }

        return ! $isAny;
    }

    /**
     * @param  array<string, mixed>  $condition
     */
    private function evaluateCondition(array $condition, CategorizationCandidateDto $candidate): bool
    {
        $field = isset($condition['field']) && is_string($condition['field']) ? $condition['field'] : '';
        $operator = isset($condition['operator']) && is_string($condition['operator']) ? $condition['operator'] : '';
        $value = $condition['value'] ?? null;

        return match ($field) {
            'description' => $this->matchString($candidate->description, $operator, $value),
            'payee' => $this->matchString($candidate->payee ?? '', $operator, $value),
            'amount' => $this->matchAmount($candidate->amount, $operator, $value, $condition['value_max'] ?? null),
            'financial_account_id' => $this->matchAccountId($candidate->financialAccountId, $operator, $value),
            'transaction_type' => $candidate->transactionType !== null
                && $operator === 'equals'
                && is_string($value)
                && mb_strtolower($candidate->transactionType) === mb_strtolower($value),
            default => false,
        };
    }

    private function matchString(string $haystack, string $operator, mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        $h = mb_strtolower(trim($haystack));
        $v = mb_strtolower(trim($value));

        return match ($operator) {
            'contains' => $v !== '' && str_contains($h, $v),
            'not_contains' => $v !== '' && ! str_contains($h, $v),
            'starts_with' => $v !== '' && str_starts_with($h, $v),
            'ends_with' => $v !== '' && str_ends_with($h, $v),
            'equals' => $h === $v,
            default => false,
        };
    }

    private function matchAmount(?string $candidateAmount, string $operator, mixed $value, mixed $valueMax): bool
    {
        if ($candidateAmount === null || trim($candidateAmount) === '') {
            return false;
        }
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return false;
        }

        try {
            $amt = BigDecimal::of(trim($candidateAmount));
            $target = BigDecimal::of(trim((string) $value));

            if ($operator === 'between') {
                if (! is_string($valueMax) && ! is_int($valueMax) && ! is_float($valueMax)) {
                    return false;
                }
                $max = BigDecimal::of(trim((string) $valueMax));

                return $amt->compareTo($target) >= 0 && $amt->compareTo($max) <= 0;
            }

            $cmp = $amt->compareTo($target);

            return match ($operator) {
                'equals' => $cmp === 0,
                'gt' => $cmp > 0,
                'gte' => $cmp >= 0,
                'lt' => $cmp < 0,
                'lte' => $cmp <= 0,
                default => false,
            };
        } catch (NumberFormatException) {
            return false;
        }
    }

    private function matchAccountId(?int $accountId, string $operator, mixed $value): bool
    {
        if ($accountId === null) {
            return false;
        }

        if ($operator === 'equals') {
            return $accountId === (int) $value;
        }

        if ($operator === 'in' && is_array($value)) {
            $ids = array_map(intval(...), $value);

            return in_array($accountId, $ids, true);
        }

        return false;
    }
}
