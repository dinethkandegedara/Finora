<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinConfirmDialog,
  FinEmptyState,
  FinMoneyDisplay,
  FinProgressBar,
  type BadgeTone,
} from '@/components/ui';
import ExpectedIncomeFormModal from '@/modules/income/components/ExpectedIncomeFormModal.vue';
import ReceiveOrMatchIncomeModal from '@/modules/income/components/ReceiveOrMatchIncomeModal.vue';
import { useIncomeStore } from '@/stores/income';
import { useToastStore } from '@/stores/toast';
import type { ExpectedIncomeItem, ExpectedIncomeStatus } from '@/types/income';

const incomeStore = useIncomeStore();
const toastStore = useToastStore();

const statusFilter = ref<'all' | ExpectedIncomeStatus>('all');
const formModalOpen = ref(false);
const editingItem = ref<ExpectedIncomeItem | null>(null);
const receiveModalOpen = ref(false);
const receivingItem = ref<ExpectedIncomeItem | null>(null);
const cancellingItem = ref<ExpectedIncomeItem | null>(null);
const cancelDialogOpen = ref(false);
const busy = ref(false);

const filterChips: Array<{ id: 'all' | ExpectedIncomeStatus; label: string }> = [
  { id: 'all', label: 'All' },
  { id: 'expected', label: 'Expected' },
  { id: 'partially_received', label: 'Partially Received' },
  { id: 'overdue', label: 'Overdue' },
  { id: 'received', label: 'Received' },
];

const filteredItems = computed(() => {
  if (statusFilter.value === 'all') {
    return incomeStore.expectedIncomes;
  }
  if (statusFilter.value === 'overdue') {
    return incomeStore.expectedIncomes.filter((i) => i.is_overdue);
  }
  return incomeStore.expectedIncomes.filter((i) => i.status === statusFilter.value);
});

function statusTone(status: ExpectedIncomeStatus): BadgeTone {
  switch (status) {
    case 'received':
      return 'income';
    case 'partially_received':
      return 'transfer';
    case 'overdue':
      return 'danger';
    case 'cancelled':
      return 'neutral';
    default:
      return 'warning';
  }
}

function openCreate(): void {
  editingItem.value = null;
  formModalOpen.value = true;
}

function openEdit(item: ExpectedIncomeItem): void {
  editingItem.value = item;
  formModalOpen.value = true;
}

function openReceiveOrMatch(item: ExpectedIncomeItem): void {
  receivingItem.value = item;
  receiveModalOpen.value = true;
}

function promptCancel(item: ExpectedIncomeItem): void {
  cancellingItem.value = item;
  cancelDialogOpen.value = true;
}

async function confirmCancel(): Promise<void> {
  if (!cancellingItem.value) {
    return;
  }
  busy.value = true;
  try {
    await incomeStore.updateExpectedIncome(cancellingItem.value.id, { status: 'cancelled' });
    toastStore.push({ tone: 'info', message: 'Expected income cancelled.' });
    cancelDialogOpen.value = false;
    cancellingItem.value = null;
    await incomeStore.fetchForecast(6);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinCard title="Expected vs Received Income Pipeline">
    <template #actions>
      <FinButton
        variant="primary"
        size="sm"
        :disabled="incomeStore.activeSources.length === 0"
        data-testid="add-expected-income-btn"
        @click="openCreate"
      >
        <i class="zmdi zmdi-plus" /> Add Expected Income
      </FinButton>
    </template>

    <div class="space-y-4">
      <p class="rounded-lg border border-sky-400/30 bg-sky-500/10 px-3 py-2 text-xs text-sky-200">
        Expected invoices and upcoming paychecks are tracked here separately and <strong>never inflate real account balances</strong> until you record a receipt or link an existing deposit.
      </p>

      <div class="flex flex-wrap gap-2">
        <button
          v-for="chip in filterChips"
          :key="chip.id"
          type="button"
          :class="[
            'rounded-full border px-3 py-1 text-xs font-medium transition-colors',
            statusFilter === chip.id
              ? 'border-[var(--fin-accent)] bg-[var(--fin-accent)]/20 text-[var(--fin-text-primary)]'
              : 'border-[var(--fin-border)] text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
          ]"
          @click="statusFilter = chip.id"
        >
          {{ chip.label }}
        </button>
      </div>

      <FinEmptyState
        v-if="filteredItems.length === 0"
        title="No expected income items"
        description="Add expected client invoices, rental receipts, or upcoming bonuses to track receivables and feed your cash-flow forecast."
        action-label="Add Expected Income"
        @action="openCreate"
      />

      <div
        v-else
        class="overflow-x-auto"
      >
        <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
          <thead class="text-[var(--fin-text-secondary)]">
            <tr>
              <th class="px-3 py-2 font-semibold">
                Title &amp; Source
              </th>
              <th class="px-3 py-2 font-semibold">
                Expected Date
              </th>
              <th class="px-3 py-2 text-right font-semibold">
                Prob.
              </th>
              <th class="px-3 py-2 text-right font-semibold">
                Expected Net
              </th>
              <th class="min-w-[160px] px-3 py-2 font-semibold">
                Received Progress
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
              v-for="item in filteredItems"
              :key="item.id"
            >
              <td class="px-3 py-2.5">
                <div class="font-medium text-[var(--fin-text-primary)]">
                  {{ item.title }}
                </div>
                <div class="text-[11px] text-[var(--fin-text-muted)]">
                  {{ item.income_source?.name ?? `Source #${item.income_source_id}` }}
                </div>
              </td>
              <td
                :class="[
                  'whitespace-nowrap px-3 py-2.5 font-mono',
                  item.is_overdue ? 'font-semibold text-rose-400' : 'text-[var(--fin-text-primary)]',
                ]"
              >
                <i
                  v-if="item.is_overdue"
                  class="zmdi zmdi-alert-circle me-1"
                />
                {{ item.expected_date }}
              </td>
              <td class="px-3 py-2.5 text-right font-mono text-[var(--fin-text-secondary)]">
                {{ item.probability_percent }}%
              </td>
              <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono">
                <FinMoneyDisplay
                  :amount="item.expected_net_amount"
                  :currency-code="item.currency_code"
                />
              </td>
              <td class="px-3 py-2.5">
                <div class="mb-1 flex items-center justify-between text-[11px]">
                  <FinMoneyDisplay
                    :amount="item.received_net_amount"
                    :currency-code="item.currency_code"
                    color-mode="income"
                  />
                  <span class="font-mono text-[var(--fin-text-muted)]">{{ item.progress_percent }}%</span>
                </div>
                <FinProgressBar :value-pct="item.progress_percent" />
              </td>
              <td class="px-3 py-2.5">
                <FinBadge
                  :label="item.effective_status.replace('_', ' ')"
                  :tone="statusTone(item.effective_status)"
                />
              </td>
              <td class="whitespace-nowrap px-3 py-2.5 text-right">
                <div class="inline-flex items-center gap-1.5">
                  <FinButton
                    v-if="item.status !== 'received' && item.status !== 'cancelled'"
                    variant="secondary"
                    size="sm"
                    :data-testid="`receive-expected-${item.id}`"
                    @click="openReceiveOrMatch(item)"
                  >
                    Receive / Match
                  </FinButton>
                  <FinButton
                    v-if="item.status !== 'cancelled'"
                    variant="ghost"
                    size="sm"
                    @click="openEdit(item)"
                  >
                    Edit
                  </FinButton>
                  <FinButton
                    v-if="item.status === 'expected'"
                    variant="ghost"
                    size="sm"
                    @click="promptCancel(item)"
                  >
                    <span class="text-rose-400">Cancel</span>
                  </FinButton>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <ExpectedIncomeFormModal
      :open="formModalOpen"
      :editing-item="editingItem"
      @close="formModalOpen = false"
    />

    <ReceiveOrMatchIncomeModal
      :open="receiveModalOpen"
      :expected-item="receivingItem"
      @close="receiveModalOpen = false"
    />

    <FinConfirmDialog
      :open="cancelDialogOpen"
      title="Cancel Expected Income"
      impact-summary="Cancelling removes this projected item from your active expected pipeline and future forecast. No ledger entries are affected."
      confirm-label="Cancel Item"
      tier="standard"
      :loading="busy"
      @confirm="confirmCancel"
      @cancel="cancelDialogOpen = false"
    />
  </FinCard>
</template>
