<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinConfirmDialog,
  FinEmptyState,
  FinMoneyDisplay,
  type BadgeTone,
} from '@/components/ui';
import CreateSharedExpenseModal from '@/modules/expenses/components/CreateSharedExpenseModal.vue';
import RecordReimbursementModal from '@/modules/expenses/components/RecordReimbursementModal.vue';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { SharedExpenseSplitItem, SharedSplitStatus } from '@/types/expenses';

const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const statusFilter = ref<'all' | SharedSplitStatus>('all');
const createModalOpen = ref(false);
const reimburseModalOpen = ref(false);
const activeSplit = ref<SharedExpenseSplitItem | null>(null);
const forgivingSplit = ref<SharedExpenseSplitItem | null>(null);
const forgiveDialogOpen = ref(false);
const busy = ref(false);

const baseCurrency = computed(() => expensesStore.receivablesSummary?.base_currency_code ?? 'USD');

const filteredSplits = computed(() => {
  if (statusFilter.value === 'all') {
    return expensesStore.sharedSplits;
  }
  return expensesStore.sharedSplits.filter((s) => s.status === statusFilter.value);
});

function statusTone(status: SharedSplitStatus): BadgeTone {
  switch (status) {
    case 'settled':
      return 'income';
    case 'partial':
      return 'transfer';
    case 'pending':
      return 'warning';
    default:
      return 'neutral';
  }
}

function openReimburse(split: SharedExpenseSplitItem | null = null): void {
  activeSplit.value = split;
  reimburseModalOpen.value = true;
}

function promptForgive(split: SharedExpenseSplitItem): void {
  forgivingSplit.value = split;
  forgiveDialogOpen.value = true;
}

async function confirmForgive(): Promise<void> {
  if (!forgivingSplit.value) {
    return;
  }
  busy.value = true;
  try {
    await expensesStore.forgiveSplit(forgivingSplit.value.id, 'Forgiven by user');
    toastStore.push({ tone: 'info', message: 'Remaining share forgiven and reclassified to personal expense.' });
    forgiveDialogOpen.value = false;
    forgivingSplit.value = null;
    await expensesStore.fetchAnalytics();
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="space-y-6">
    <!-- Outstanding Receivables Banner + Contact Cards -->
    <FinCard title="Outstanding Reimbursements & Receivables">
      <template #actions>
        <div class="flex flex-wrap gap-2">
          <FinButton
            variant="secondary"
            size="sm"
            :disabled="(expensesStore.receivablesSummary?.open_splits_count ?? 0) === 0"
            data-testid="open-reimbursement-btn"
            @click="openReimburse(null)"
          >
            Record Reimbursement
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            data-testid="add-shared-expense-btn"
            @click="createModalOpen = true"
          >
            <i class="zmdi zmdi-plus" /> Add Shared Expense
          </FinButton>
        </div>
      </template>

      <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-emerald-400/30 bg-emerald-500/10 p-3 text-xs">
          <span class="text-emerald-200">
            Total Owed to You (SharedExpenseReceivable):
          </span>
          <span class="font-mono text-base font-bold">
            <FinMoneyDisplay
              :amount="expensesStore.receivablesSummary?.total_outstanding_base ?? '0.0000'"
              :currency-code="baseCurrency"
              color-mode="income"
            />
          </span>
        </div>

        <div
          v-if="(expensesStore.receivablesSummary?.by_contact ?? []).length > 0"
          class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
        >
          <div
            v-for="c in expensesStore.receivablesSummary?.by_contact ?? []"
            :key="`${c.participant_name}-${c.currency_code}`"
            class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3 text-xs"
          >
            <div class="font-semibold text-[var(--fin-text-primary)]">
              {{ c.participant_name }}
            </div>
            <div class="mt-1 flex items-center justify-between">
              <span class="text-[var(--fin-text-muted)]">{{ c.open_splits_count }} open split(s)</span>
              <FinMoneyDisplay
                :amount="c.outstanding_amount"
                :currency-code="c.currency_code"
                color-mode="income"
              />
            </div>
          </div>
        </div>
      </div>
    </FinCard>

    <!-- Splits Table -->
    <FinCard title="Shared Expense Splits">
      <div class="space-y-4">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="chip in (['all', 'pending', 'partial', 'settled', 'forgiven'] as const)"
            :key="chip"
            type="button"
            :class="[
              'rounded-full border px-3 py-1 text-xs font-medium capitalize transition-colors',
              statusFilter === chip
                ? 'border-[var(--fin-accent)] bg-[var(--fin-accent)]/20 text-[var(--fin-text-primary)]'
                : 'border-[var(--fin-border)] text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
            ]"
            @click="statusFilter = chip"
          >
            {{ chip }}
          </button>
        </div>

        <FinEmptyState
          v-if="filteredSplits.length === 0"
          title="No shared expense splits"
          description="Split a group dinner or record a 100% work-reimbursable expense without distorting your personal budget."
          action-label="Add Shared Expense"
          @action="createModalOpen = true"
        />

        <div
          v-else
          class="overflow-x-auto"
        >
          <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
            <thead class="text-[var(--fin-text-secondary)]">
              <tr>
                <th class="px-3 py-2 font-semibold">
                  Participant &amp; Expense
                </th>
                <th class="px-3 py-2 font-semibold">
                  Date
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Share
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Remaining
                </th>
                <th class="px-3 py-2 font-semibold">
                  Status
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--fin-border)]">
              <tr
                v-for="split in filteredSplits"
                :key="split.id"
              >
                <td class="px-3 py-2.5">
                  <div class="font-medium text-[var(--fin-text-primary)]">
                    {{ split.participant_name }}
                  </div>
                  <div class="text-[11px] text-[var(--fin-text-muted)]">
                    {{ split.description ?? 'Shared Expense' }}
                    <span v-if="split.category_name"> · {{ split.category_name }}</span>
                  </div>
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 font-mono">
                  {{ split.transaction_date ?? '—' }}
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono">
                  <FinMoneyDisplay
                    :amount="split.share_amount"
                    :currency-code="split.currency_code ?? baseCurrency"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono font-semibold">
                  <FinMoneyDisplay
                    :amount="split.remaining_amount"
                    :currency-code="split.currency_code ?? baseCurrency"
                    color-mode="income"
                  />
                </td>
                <td class="px-3 py-2.5">
                  <FinBadge
                    :label="split.status"
                    :tone="statusTone(split.status)"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <FinButton
                      v-if="split.status === 'pending' || split.status === 'partial'"
                      variant="secondary"
                      size="sm"
                      :data-testid="`settle-split-${split.id}`"
                      @click="openReimburse(split)"
                    >
                      Settle
                    </FinButton>
                    <FinButton
                      v-if="split.status === 'pending' || split.status === 'partial'"
                      variant="ghost"
                      size="sm"
                      :data-testid="`forgive-split-${split.id}`"
                      @click="promptForgive(split)"
                    >
                      <span class="text-rose-400">Forgive</span>
                    </FinButton>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </FinCard>

    <CreateSharedExpenseModal
      :open="createModalOpen"
      @close="createModalOpen = false"
    />

    <RecordReimbursementModal
      :open="reimburseModalOpen"
      :initial-split="activeSplit"
      @close="reimburseModalOpen = false"
    />

    <FinConfirmDialog
      :open="forgiveDialogOpen"
      title="Forgive Unpaid Shared Balance"
      impact-summary="Forgiving this split will reclassify the remaining unpaid balance into the original personal expense category and clear the receivable."
      confirm-label="Forgive Balance"
      tier="standard"
      :loading="busy"
      @confirm="confirmForgive"
      @cancel="forgiveDialogOpen = false"
    />
  </div>
</template>
