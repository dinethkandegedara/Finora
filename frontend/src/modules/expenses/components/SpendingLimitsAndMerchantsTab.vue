<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  FinBadge,
  FinBarChart,
  FinButton,
  FinCard,
  FinConfirmDialog,
  FinEmptyState,
  FinInput,
  FinMoneyDisplay,
  FinProgressBar,
  type BadgeTone,
  type BarChartSeries,
} from '@/components/ui';
import MerchantMergeModal from '@/modules/expenses/components/MerchantMergeModal.vue';
import SpendingLimitModal from '@/modules/expenses/components/SpendingLimitModal.vue';
import { useAuthStore } from '@/stores/auth';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { MerchantItem, SpendingLimitItem } from '@/types/expenses';

const authStore = useAuthStore();
const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const limitModalOpen = ref(false);
const editingLimit = ref<SpendingLimitItem | null>(null);
const deletingLimit = ref<SpendingLimitItem | null>(null);
const deleteLimitDialogOpen = ref(false);

const merchantSearch = ref('');
const newMerchantName = ref('');
const mergeModalOpen = ref(false);
const mergingMerchant = ref<MerchantItem | null>(null);
const busy = ref(false);

const baseCurrency = computed(
  () => expensesStore.analytics?.summary.base_currency_code ?? authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const topMerchantLabels = computed(() => expensesStore.topMerchants.map((m) => m.name));
const topMerchantSeries = computed<BarChartSeries[]>(() => [
  {
    label: 'Net Spend',
    values: expensesStore.topMerchants.map((m) => m.total_spend_base),
    color: 'rgba(251, 113, 133, 0.8)',
  },
]);

function limitStatusTone(status: SpendingLimitItem['status']): BadgeTone {
  if (status === 'exceeded') {
    return 'danger';
  }
  if (status === 'warning') {
    return 'warning';
  }
  return 'income';
}

function utilPctNumber(val: string): number {
  const n = Number.parseFloat(val);
  return Number.isFinite(n) ? Math.min(100, Math.max(0, Math.round(n))) : 0;
}

function openCreateLimit(): void {
  editingLimit.value = null;
  limitModalOpen.value = true;
}

function openEditLimit(limit: SpendingLimitItem): void {
  editingLimit.value = limit;
  limitModalOpen.value = true;
}

function promptDeleteLimit(limit: SpendingLimitItem): void {
  deletingLimit.value = limit;
  deleteLimitDialogOpen.value = true;
}

async function confirmDeleteLimit(): Promise<void> {
  if (!deletingLimit.value) {
    return;
  }
  busy.value = true;
  try {
    await expensesStore.deleteSpendingLimit(deletingLimit.value.id);
    toastStore.push({ tone: 'info', message: 'Spending limit removed.' });
    deleteLimitDialogOpen.value = false;
    deletingLimit.value = null;
  } finally {
    busy.value = false;
  }
}

async function handleCreateMerchant(): Promise<void> {
  if (!newMerchantName.value.trim()) {
    return;
  }
  busy.value = true;
  try {
    await expensesStore.createMerchant({ name: newMerchantName.value.trim() });
    newMerchantName.value = '';
    toastStore.push({ tone: 'success', message: 'Merchant added.' });
  } finally {
    busy.value = false;
  }
}

function openMergeMerchant(merchant: MerchantItem): void {
  mergingMerchant.value = merchant;
  mergeModalOpen.value = true;
}
</script>

<template>
  <div class="space-y-6">
    <!-- Spending Limits Section -->
    <FinCard title="Spending Limits & Guardrails">
      <template #actions>
        <FinButton
          variant="primary"
          size="sm"
          data-testid="add-spending-limit-btn"
          @click="openCreateLimit"
        >
          <i class="zmdi zmdi-plus" /> Add Spending Limit
        </FinButton>
      </template>

      <FinEmptyState
        v-if="expensesStore.spendingLimits.length === 0"
        title="No spending limits configured"
        description="Set daily, weekly, or monthly caps on categories, merchants, or total discretionary spending to stay on track."
        action-label="Add Spending Limit"
        @action="openCreateLimit"
      />

      <div
        v-else
        class="grid grid-cols-1 gap-4 md:grid-cols-2"
      >
        <div
          v-for="lim in expensesStore.spendingLimits"
          :key="lim.id"
          class="space-y-2.5 rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-4 text-xs"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <h4 class="font-semibold text-[var(--fin-text-primary)]">
                {{ lim.name }}
              </h4>
              <p class="text-[11px] capitalize text-[var(--fin-text-muted)]">
                {{ lim.period_type }} · {{ lim.category_name ?? lim.merchant_name ?? 'Total Discretionary' }}
              </p>
            </div>
            <FinBadge
              :label="lim.status === 'ok' ? 'Normal' : lim.status"
              :tone="limitStatusTone(lim.status)"
            />
          </div>

          <FinProgressBar
            :value-pct="utilPctNumber(lim.utilization_percent)"
            :show-overflow="lim.status === 'exceeded'"
          />

          <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
            <span>
              Spent:
              <FinMoneyDisplay
                :amount="lim.spent_amount"
                :currency-code="lim.currency_code"
                color-mode="expense"
              />
            </span>
            <span>
              Limit:
              <FinMoneyDisplay
                :amount="lim.limit_amount"
                :currency-code="lim.currency_code"
              />
            </span>
            <span class="font-mono text-[var(--fin-text-secondary)]">
              {{ lim.utilization_percent }}%
            </span>
          </div>

          <div class="flex justify-end gap-2 border-t border-[var(--fin-border)] pt-2">
            <FinButton
              variant="ghost"
              size="sm"
              @click="openEditLimit(lim)"
            >
              Edit
            </FinButton>
            <FinButton
              variant="ghost"
              size="sm"
              @click="promptDeleteLimit(lim)"
            >
              <span class="text-rose-400">Delete</span>
            </FinButton>
          </div>
        </div>
      </div>
    </FinCard>

    <!-- Top Merchants Chart & Directory -->
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
      <FinCard title="Top Merchants by Net Spend">
        <FinEmptyState
          v-if="topMerchantLabels.length === 0"
          title="No merchant spend recorded yet"
          description="Link merchants to your expenses or subscriptions to see your top payees."
        />
        <FinBarChart
          v-else
          :labels="topMerchantLabels"
          :series="topMerchantSeries"
          :currency-code="baseCurrency"
          aria-label="Top merchants spending bar chart"
        />
      </FinCard>

      <FinCard title="Merchants Directory & Merge Cleanup">
        <div class="space-y-3">
          <div class="flex flex-wrap gap-2">
            <div class="flex-1">
              <FinInput
                v-model="newMerchantName"
                placeholder="Add merchant (e.g., Keells Super)"
                aria-label="New merchant name"
              />
            </div>
            <FinButton
              variant="secondary"
              size="sm"
              :loading="busy"
              :disabled="!newMerchantName.trim()"
              @click="handleCreateMerchant"
            >
              Add
            </FinButton>
          </div>

          <FinInput
            v-model="merchantSearch"
            placeholder="Search merchants..."
            aria-label="Search merchants"
            @update:model-value="expensesStore.fetchMerchants(merchantSearch)"
          />

          <FinEmptyState
            v-if="expensesStore.merchants.length === 0"
            title="No merchants found"
            description="Add merchants above or import transactions to populate your payee directory."
          />

          <div
            v-else
            class="max-h-[300px] overflow-y-auto rounded-lg border border-[var(--fin-border)]"
          >
            <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
              <thead class="text-[var(--fin-text-secondary)]">
                <tr>
                  <th class="px-3 py-2 font-semibold">
                    Merchant
                  </th>
                  <th class="px-3 py-2 text-right font-semibold">
                    Txns
                  </th>
                  <th class="px-3 py-2 text-right font-semibold">
                    Spend
                  </th>
                  <th class="px-3 py-2 text-right font-semibold">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--fin-border)]">
                <tr
                  v-for="m in expensesStore.merchants"
                  :key="m.id"
                >
                  <td class="px-3 py-2 font-medium text-[var(--fin-text-primary)]">
                    {{ m.name }}
                  </td>
                  <td class="px-3 py-2 text-right font-mono text-[var(--fin-text-muted)]">
                    {{ m.transaction_count }}
                  </td>
                  <td class="whitespace-nowrap px-3 py-2 text-right font-mono">
                    <FinMoneyDisplay
                      :amount="m.total_spend_base"
                      :currency-code="baseCurrency"
                    />
                  </td>
                  <td class="whitespace-nowrap px-3 py-2 text-right">
                    <FinButton
                      v-if="expensesStore.merchants.length > 1"
                      variant="ghost"
                      size="sm"
                      :data-testid="`merge-merchant-${m.id}`"
                      @click="openMergeMerchant(m)"
                    >
                      Merge
                    </FinButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </FinCard>
    </div>

    <SpendingLimitModal
      :open="limitModalOpen"
      :editing-limit="editingLimit"
      @close="limitModalOpen = false"
    />

    <MerchantMergeModal
      :open="mergeModalOpen"
      :source-merchant="mergingMerchant"
      @close="mergeModalOpen = false"
    />

    <FinConfirmDialog
      :open="deleteLimitDialogOpen"
      title="Delete Spending Limit"
      impact-summary="Removing this spending limit stops guardrail tracking. No transactions or balances are affected."
      confirm-label="Delete Limit"
      tier="standard"
      :loading="busy"
      @confirm="confirmDeleteLimit"
      @cancel="deleteLimitDialogOpen = false"
    />
  </div>
</template>
