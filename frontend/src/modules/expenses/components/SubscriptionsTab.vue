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
import PaySubscriptionModal from '@/modules/expenses/components/PaySubscriptionModal.vue';
import SubscriptionFormModal from '@/modules/expenses/components/SubscriptionFormModal.vue';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { SubscriptionItem, SubscriptionStatus } from '@/types/expenses';

const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const statusFilter = ref<'all' | SubscriptionStatus>('all');
const formModalOpen = ref(false);
const editingSub = ref<SubscriptionItem | null>(null);
const payModalOpen = ref(false);
const payingSub = ref<SubscriptionItem | null>(null);
const cancellingSub = ref<SubscriptionItem | null>(null);
const cancelDialogOpen = ref(false);
const busy = ref(false);

const baseCurrency = computed(() => expensesStore.subscriptionSummary?.base_currency_code ?? 'USD');

const filteredSubs = computed(() => {
  if (statusFilter.value === 'all') {
    return expensesStore.subscriptions;
  }
  return expensesStore.subscriptions.filter((s) => s.status === statusFilter.value);
});

function statusTone(status: SubscriptionStatus): BadgeTone {
  if (status === 'active') {
    return 'income';
  }
  if (status === 'paused') {
    return 'warning';
  }
  return 'neutral';
}

function openCreate(): void {
  editingSub.value = null;
  formModalOpen.value = true;
}

function openEdit(sub: SubscriptionItem): void {
  editingSub.value = sub;
  formModalOpen.value = true;
}

function openPay(sub: SubscriptionItem): void {
  payingSub.value = sub;
  payModalOpen.value = true;
}

function promptCancel(sub: SubscriptionItem): void {
  cancellingSub.value = sub;
  cancelDialogOpen.value = true;
}

async function confirmCancel(): Promise<void> {
  if (!cancellingSub.value) {
    return;
  }
  busy.value = true;
  try {
    await expensesStore.cancelSubscription(cancellingSub.value.id);
    toastStore.push({ tone: 'info', message: 'Subscription cancelled (historical payments preserved).' });
    cancelDialogOpen.value = false;
    cancellingSub.value = null;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="space-y-6">
    <!-- Run-Rate Summary Strip -->
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3">
        <p class="text-[11px] text-[var(--fin-text-muted)]">
          Monthly Run-Rate
        </p>
        <p class="mt-1 font-mono text-base font-bold text-[var(--fin-text-primary)]">
          <FinMoneyDisplay
            :amount="expensesStore.subscriptionSummary?.monthly_equivalent_base ?? '0.0000'"
            :currency-code="baseCurrency"
            color-mode="expense"
          />
        </p>
      </div>
      <div class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3">
        <p class="text-[11px] text-[var(--fin-text-muted)]">
          Annual Run-Rate
        </p>
        <p class="mt-1 font-mono text-base font-bold text-[var(--fin-text-primary)]">
          <FinMoneyDisplay
            :amount="expensesStore.subscriptionSummary?.annual_equivalent_base ?? '0.0000'"
            :currency-code="baseCurrency"
            color-mode="expense"
          />
        </p>
      </div>
      <div class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3">
        <p class="text-[11px] text-[var(--fin-text-muted)]">
          Active Subscriptions
        </p>
        <p class="mt-1 font-mono text-base font-bold text-[var(--fin-text-primary)]">
          {{ expensesStore.subscriptionSummary?.active_count ?? 0 }}
        </p>
      </div>
      <div class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3">
        <p class="text-[11px] text-[var(--fin-text-muted)]">
          Due Next 30 Days
        </p>
        <p class="mt-1 font-mono text-base font-bold text-amber-300">
          {{ expensesStore.subscriptionSummary?.due_next_30_days_count ?? 0 }}
        </p>
      </div>
    </div>

    <FinCard title="Subscriptions Registry">
      <template #actions>
        <FinButton
          variant="primary"
          size="sm"
          data-testid="add-subscription-btn"
          @click="openCreate"
        >
          <i class="zmdi zmdi-plus" /> Add Subscription
        </FinButton>
      </template>

      <div class="space-y-4">
        <div class="flex flex-wrap gap-2">
          <button
            v-for="chip in (['all', 'active', 'paused', 'cancelled'] as const)"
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
          v-if="filteredSubs.length === 0"
          title="No subscriptions found"
          description="Track streaming, cloud storage, software, gym, and telecom subscriptions to spot price hikes and annual run-rates."
          action-label="Add Subscription"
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
                  Subscription
                </th>
                <th class="px-3 py-2 font-semibold">
                  Cycle
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Amount
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Monthly Eq.
                </th>
                <th class="px-3 py-2 font-semibold">
                  Next Billing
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
                v-for="sub in filteredSubs"
                :key="sub.id"
              >
                <td class="px-3 py-2.5">
                  <div class="flex flex-wrap items-center gap-1.5 font-medium text-[var(--fin-text-primary)]">
                    <span>{{ sub.name }}</span>
                    <FinBadge
                      v-if="sub.price_hiked"
                      label="Price Hike"
                      tone="warning"
                    />
                    <FinBadge
                      v-if="sub.trial_ends_at"
                      :label="`Trial ends ${sub.trial_ends_at}`"
                      tone="transfer"
                    />
                  </div>
                  <div class="text-[11px] text-[var(--fin-text-muted)]">
                    {{ sub.category?.name ?? 'Uncategorized' }}
                    <span v-if="sub.financial_account"> · {{ sub.financial_account.name }}</span>
                  </div>
                </td>
                <td class="px-3 py-2.5 capitalize text-[var(--fin-text-secondary)]">
                  {{ sub.billing_cycle.replace('_', ' ') }}
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono">
                  <FinMoneyDisplay
                    :amount="sub.amount"
                    :currency-code="sub.currency_code"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right font-mono text-[var(--fin-text-secondary)]">
                  <FinMoneyDisplay
                    :amount="sub.monthly_equivalent"
                    :currency-code="sub.currency_code"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 font-mono">
                  {{ sub.next_billing_date }}
                </td>
                <td class="px-3 py-2.5">
                  <FinBadge
                    :label="sub.status"
                    :tone="statusTone(sub.status)"
                  />
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <FinButton
                      v-if="sub.status === 'active'"
                      variant="secondary"
                      size="sm"
                      :data-testid="`pay-sub-${sub.id}`"
                      @click="openPay(sub)"
                    >
                      Pay
                    </FinButton>
                    <FinButton
                      variant="ghost"
                      size="sm"
                      @click="openEdit(sub)"
                    >
                      Edit
                    </FinButton>
                    <FinButton
                      v-if="sub.status !== 'cancelled'"
                      variant="ghost"
                      size="sm"
                      @click="promptCancel(sub)"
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
    </FinCard>

    <SubscriptionFormModal
      :open="formModalOpen"
      :editing-sub="editingSub"
      @close="formModalOpen = false"
    />

    <PaySubscriptionModal
      :open="payModalOpen"
      :subscription="payingSub"
      @close="payModalOpen = false"
    />

    <FinConfirmDialog
      :open="cancelDialogOpen"
      title="Cancel Subscription"
      impact-summary="Cancelling removes this subscription from your active monthly and annual run-rates. All past posted transactions remain intact."
      confirm-label="Cancel Subscription"
      tier="standard"
      :loading="busy"
      @confirm="confirmCancel"
      @cancel="cancelDialogOpen = false"
    />
  </div>
</template>
