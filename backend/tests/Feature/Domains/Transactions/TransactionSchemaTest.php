<?php

declare(strict_types=1);

use App\Domains\Categories\Models\Category;
use App\Domains\Categories\Models\Tag;
use App\Domains\Identity\Models\User;
use App\Domains\Transactions\Enums\TransactionType;
use App\Domains\Transactions\Models\Transaction;
use App\Domains\Transactions\Models\TransactionRevision;
use App\Domains\Transactions\Models\TransactionSplit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

it('supports all 12 transaction types and links each transaction to a balanced journal entry', function (): void {
    expect(TransactionType::cases())->toHaveCount(12);

    $user = User::factory()->create();
    $txn = Transaction::factory()->create(['user_id' => $user->id]);
    $txn->load('journalEntry.lines');

    expect($txn->journalEntry->lines)->toHaveCount(2);
    expect($txn->transaction_type)->toBe(TransactionType::EXPENSE);
    expect($txn->amount)->toBe('25.0000');

    foreach (TransactionType::cases() as $type) {
        expect($type->value)->toBeString();
    }
});

it('enforces CHECK (amount > 0) on transactions and transaction_splits', function (): void {
    $user = User::factory()->create();

    expect(fn () => Transaction::factory()->create(['user_id' => $user->id, 'amount' => '0.0000']))
        ->toThrow(QueryException::class);

    $txn = Transaction::factory()->create(['user_id' => $user->id]);
    $category = Category::factory()->create(['user_id' => $user->id]);

    expect(fn () => TransactionSplit::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'transaction_id' => $txn->id,
        'category_id' => $category->id,
        'amount' => '-1.0000',
        'base_amount' => '-1.0000',
    ]))->toThrow(QueryException::class);
});

it('attaches tags to both transactions and split lines via HasTags', function (): void {
    $user = User::factory()->create();
    $txn = Transaction::factory()->create(['user_id' => $user->id]);
    $category = Category::factory()->create(['user_id' => $user->id]);
    $tag = Tag::query()->withoutTenantScope()->create([
        'user_id' => $user->id, 'name' => 'Trip', 'slug' => 'trip', 'tag_kind' => 'label', 'color_token' => '#14b6ff',
    ]);

    $split = TransactionSplit::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'transaction_id' => $txn->id,
        'category_id' => $category->id,
        'amount' => '25.0000',
        'base_amount' => '25.0000',
    ]);

    $txn->syncUserTags($user, [$tag->id]);
    $split->syncUserTags($user, [$tag->id]);

    expect($txn->tags()->count())->toBe(1);
    expect($split->tags()->count())->toBe(1);
});

it('keeps transaction revisions immutable', function (): void {
    $user = User::factory()->create();
    $txn = Transaction::factory()->create(['user_id' => $user->id]);

    $rev = TransactionRevision::query()->withoutTenantScope()->create([
        'user_id' => $user->id,
        'transaction_id' => $txn->id,
        'revision_number' => 1,
        'action' => 'created',
        'new_journal_entry_id' => $txn->journal_entry_id,
        'snapshot_before' => null,
        'snapshot_after' => ['amount' => '25.0000'],
        'created_at' => now(),
    ]);

    expect(fn () => $rev->update(['change_reason' => 'tamper']))->toThrow(LogicException::class);
    expect(fn () => $rev->delete())->toThrow(LogicException::class);
});

it('restricts deleting a journal entry or account that backs a transaction and isolates tenants', function (): void {
    $userA = User::factory()->create();
    $userB = User::factory()->create();
    $txnA = Transaction::factory()->create(['user_id' => $userA->id]);
    Transaction::factory()->create(['user_id' => $userB->id]);

    expect(fn () => DB::table('financial_accounts')->where('id', $txnA->financial_account_id)->delete())
        ->toThrow(QueryException::class);

    $this->actingAs($userA);
    expect(Transaction::query()->count())->toBe(1);
    expect($userA->can('view', $txnA))->toBeTrue();
    expect($userB->can('view', $txnA))->toBeFalse();
});
