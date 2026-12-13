<?php

declare(strict_types=1);

namespace App\Domains\Categories\Http\Controllers;

use App\Domains\Categories\DTOs\CategorizationCandidateDto;
use App\Domains\Categories\Models\CategorizationRule;
use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Models\Tag;
use App\Domains\Categories\Services\CategorizationRuleMatcherService;
use App\Domains\Identity\Models\User;
use App\Shared\Enums\ErrorCode;
use App\Shared\Exceptions\FinoraDomainException;
use App\Shared\Http\ApiResponder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CategorizationRuleController
{
    public function __construct(
        private readonly CategorizationRuleMatcherService $matcher,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rules = CategorizationRule::query()
            ->withoutTenantScope()
            ->with('assignCategory')
            ->where('user_id', $user->id)
            ->orderBy('priority')
            ->orderBy('id')
            ->get();

        $payload = [];
        foreach ($rules as $rule) {
            $payload[] = $this->serialize($rule);
        }

        return ApiResponder::ok($payload);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $this->validateRulePayload($request, $user, false);

        $rule = CategorizationRule::query()->withoutTenantScope()->create([
            'user_id' => $user->id,
            'name' => trim((string) $validated['name']),
            'priority' => isset($validated['priority']) ? (int) $validated['priority'] : 100,
            'match_logic' => isset($validated['match_logic']) ? (string) $validated['match_logic'] : 'all',
            'conditions_json' => $validated['conditions_json'],
            'assign_category_id' => isset($validated['assign_category_id']) ? (int) $validated['assign_category_id'] : null,
            'assign_tag_ids' => isset($validated['assign_tag_ids']) && is_array($validated['assign_tag_ids'])
                ? array_values(array_unique(array_map(intval(...), $validated['assign_tag_ids'])))
                : null,
            'stop_on_match' => array_key_exists('stop_on_match', $validated) ? (bool) $validated['stop_on_match'] : true,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return ApiResponder::created($this->serialize($rule->load('assignCategory')));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        /** @var CategorizationRule|null $rule */
        $rule = CategorizationRule::query()->withoutTenantScope()->find($id);
        if ($rule === null || Gate::denies('update', $rule)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested categorization rule was not found.', 404);
        }

        /** @var User $user */
        $user = $request->user();
        $validated = $this->validateRulePayload($request, $user, true);

        if (isset($validated['assign_tag_ids']) && is_array($validated['assign_tag_ids'])) {
            $validated['assign_tag_ids'] = array_values(array_unique(array_map(intval(...), $validated['assign_tag_ids'])));
        }

        $rule->fill($validated)->save();

        return ApiResponder::ok($this->serialize($rule->refresh()->load('assignCategory')));
    }

    public function destroy(int $id): JsonResponse
    {
        /** @var CategorizationRule|null $rule */
        $rule = CategorizationRule::query()->withoutTenantScope()->find($id);
        if ($rule === null || Gate::denies('delete', $rule)) {
            return ApiResponder::error(ErrorCode::NOT_FOUND, 'The requested categorization rule was not found.', 404);
        }

        $rule->delete();

        return ApiResponder::ok(['deleted' => true]);
    }

    public function dryRun(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'description' => ['nullable', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:120'],
            'amount' => ['nullable', 'string', 'regex:/^-?\d{1,15}(\.\d{1,4})?$/'],
            'financial_account_id' => ['nullable', 'integer', 'min:1'],
            'transaction_type' => ['nullable', 'string', 'in:income,expense'],
        ]);

        $result = $this->matcher->match(
            $user,
            new CategorizationCandidateDto(
                description: isset($validated['description']) ? (string) $validated['description'] : '',
                payee: isset($validated['payee']) ? (string) $validated['payee'] : null,
                amount: isset($validated['amount']) ? (string) $validated['amount'] : null,
                financialAccountId: isset($validated['financial_account_id']) ? (int) $validated['financial_account_id'] : null,
                transactionType: isset($validated['transaction_type']) ? (string) $validated['transaction_type'] : null,
            ),
            recordHits: false,
        );

        if ($result === null) {
            return ApiResponder::ok([
                'matched' => false,
                'matched_rule_ids' => [],
                'matched_rule_names' => [],
                'assign_category_id' => null,
                'assign_category_name' => null,
                'assign_tag_ids' => [],
            ]);
        }

        $catName = $result->assignCategoryId !== null
            ? Category::query()->withoutTenantScope()->where('id', $result->assignCategoryId)->value('name')
            : null;

        return ApiResponder::ok([
            'matched' => true,
            'matched_rule_ids' => $result->matchedRuleIds,
            'matched_rule_names' => $result->matchedRuleNames,
            'assign_category_id' => $result->assignCategoryId,
            'assign_category_name' => is_string($catName) ? $catName : null,
            'assign_tag_ids' => $result->assignTagIds,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRulePayload(Request $request, User $user, bool $isUpdate): array
    {
        $req = $isUpdate ? 'sometimes' : 'required';

        /** @var array<string, mixed> $validated */
        $validated = $request->validate([
            'name' => [$req, 'string', 'max:120'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'match_logic' => ['sometimes', 'string', 'in:all,any'],
            'conditions_json' => [$req, 'array', 'min:1', 'max:20'],
            'conditions_json.*.field' => ['required', 'string', 'in:description,payee,amount,financial_account_id,transaction_type'],
            'conditions_json.*.operator' => ['required', 'string', 'in:contains,not_contains,starts_with,ends_with,equals,gt,gte,lt,lte,between,in'],
            'conditions_json.*.value' => ['required'],
            'conditions_json.*.value_max' => ['nullable'],
            'assign_category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where('user_id', $user->id)],
            'assign_tag_ids' => ['nullable', 'array'],
            'assign_tag_ids.*' => ['integer', 'min:1'],
            'stop_on_match' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['assign_tag_ids']) && is_array($validated['assign_tag_ids']) && $validated['assign_tag_ids'] !== []) {
            $tagIds = array_values(array_unique(array_map(intval(...), $validated['assign_tag_ids'])));
            $owned = Tag::query()
                ->withoutTenantScope()
                ->where('user_id', $user->id)
                ->whereIn('id', $tagIds)
                ->count();

            if ($owned !== count($tagIds)) {
                throw new FinoraDomainException(
                    ErrorCode::CROSS_TENANT_FORBIDDEN,
                    'One or more assigned tags do not belong to the authenticated user.',
                    422,
                    ['assign_tag_ids' => ['Invalid tag selection.']],
                );
            }
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(CategorizationRule $rule): array
    {
        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'priority' => $rule->priority,
            'match_logic' => $rule->match_logic,
            'conditions_json' => $rule->conditions_json,
            'assign_category_id' => $rule->assign_category_id,
            'assign_category_name' => $rule->assignCategory?->name,
            'assign_tag_ids' => $rule->assign_tag_ids ?? [],
            'stop_on_match' => $rule->stop_on_match,
            'is_active' => $rule->is_active,
            'hit_count' => $rule->hit_count,
            'last_matched_at' => $rule->last_matched_at?->toIso8601String(),
        ];
    }
}
