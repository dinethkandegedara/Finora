<?php

declare(strict_types=1);

namespace App\Domains\Automation\Services;

use App\Domains\Automation\Models\AutomationExecutionLog;
use App\Domains\Automation\Models\AutomationRule;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Models\Transaction;
use Brick\Math\BigDecimal;

class AutomationRuleEngineService
{
    /**
     * @return list<int> Matched rule IDs
     */
    public function evaluateTransaction(User $user, Transaction $transaction): array
    {
        $rules = AutomationRule::query()
            ->withoutTenantScope()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('priority')
            ->get();

        $matchedRuleIds = [];

        foreach ($rules as $rule) {
            if (! $this->matchesAllConditions($rule->conditions_json, $transaction)) {
                continue;
            }

            $applied = [];
            foreach ($rule->actions_json as $action) {
                $type = (string) ($action['type'] ?? '');
                if ($type === 'set_category' && ! empty($action['category_id'])) {
                    $transaction->update(['category_id' => (int) $action['category_id']]);
                    $applied[] = ['type' => 'set_category', 'category_id' => (int) $action['category_id']];
                } elseif ($type === 'add_tag' && ! empty($action['tag_id'])) {
                    $existing = $transaction->tags()->pluck('tags.id')->map(intval(...))->all();
                    $tagId = (int) $action['tag_id'];
                    if (! in_array($tagId, $existing, true)) {
                        $existing[] = $tagId;
                        $transaction->syncUserTags($user, $existing);
                    }
                    $applied[] = ['type' => 'add_tag', 'tag_id' => $tagId];
                }
            }

            AutomationExecutionLog::query()->create([
                'user_id' => $user->id,
                'automation_rule_id' => $rule->id,
                'transaction_id' => $transaction->id,
                'status' => 'applied',
                'applied_actions_json' => $applied,
            ]);

            $rule->increment('execution_count');
            $rule->update(['last_executed_at' => now()]);
            $matchedRuleIds[] = $rule->id;
        }

        return $matchedRuleIds;
    }

    /**
     * @param  array<int, array<string, mixed>>  $conditions
     */
    private function matchesAllConditions(array $conditions, Transaction $tx): bool
    {
        if ($conditions === []) {
            return false;
        }

        foreach ($conditions as $cond) {
            $field = (string) ($cond['field'] ?? '');
            $op = (string) ($cond['op'] ?? 'contains');
            $expected = (string) ($cond['value'] ?? '');

            $passed = match ($field) {
                'description' => $this->matchString((string) $tx->description, $op, $expected),
                'amount' => $this->matchAmount((string) $tx->amount, $op, $expected),
                default => false,
            };

            if (! $passed) {
                return false;
            }
        }

        return true;
    }

    private function matchString(string $actual, string $op, string $expected): bool
    {
        $a = mb_strtolower($actual);
        $e = mb_strtolower($expected);

        return match ($op) {
            'equals' => $a === $e,
            'starts_with' => str_starts_with($a, $e),
            default => $e !== '' && str_contains($a, $e),
        };
    }

    private function matchAmount(string $actual, string $op, string $expected): bool
    {
        if (! is_numeric($expected)) {
            return false;
        }
        $a = BigDecimal::of($actual);
        $e = BigDecimal::of($expected);

        return match ($op) {
            'gt' => $a->isGreaterThan($e),
            'gte' => $a->isGreaterThanOrEqualTo($e),
            'lt' => $a->isLessThan($e),
            'lte' => $a->isLessThanOrEqualTo($e),
            'equals' => $a->isEqualTo($e),
            default => false,
        };
    }
}
