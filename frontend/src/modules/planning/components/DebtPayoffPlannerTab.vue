<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { FinBadge, FinButton, FinCard, FinEmptyState, FinMoneyDisplay, FinMoneyInput } from '@/components/ui';
import { usePlanningStore } from '@/stores/planning';

defineProps<{
  defaultCurrency: string;
}>();

const planningStore = usePlanningStore();
const extraPayment = ref('200');
const running = ref(false);

async function runSimulation(): Promise<void> {
  running.value = true;
  try {
    await planningStore.simulateDebtPayoff(extraPayment.value || '0');
  } finally {
    running.value = false;
  }
}

onMounted(async () => {
  if (!planningStore.debtPayoff) {
    await runSimulation();
  }
});
</script>

<template>
  <div class="space-y-5">
    <FinCard title="Extra Monthly Debt Payment Simulator">
      <form
        class="flex flex-wrap items-end gap-3"
        @submit.prevent="runSimulation"
      >
        <div class="w-64">
          <FinMoneyInput
            v-model="extraPayment"
            label="Extra Monthly Payment"
            :currency-code="defaultCurrency"
          />
        </div>
        <FinButton
          type="submit"
          variant="primary"
          size="sm"
          :loading="running"
        >
          Compare Avalanche vs Snowball
        </FinButton>
      </form>
    </FinCard>

    <div
      v-if="planningStore.debtPayoff && planningStore.debtPayoff.active_debt_count > 0"
      class="space-y-4"
    >
      <div class="rounded-lg border border-emerald-400/30 bg-emerald-500/10 px-4 py-3 text-xs text-emerald-200">
        <i class="zmdi zmdi-trending-down mr-1.5" />
        <strong>Avalanche Interest Advantage:</strong>
        Saves
        <FinMoneyDisplay
          :amount="planningStore.debtPayoff.interest_saved_by_avalanche"
          :currency-code="planningStore.debtPayoff.base_currency_code"
          color-mode="income"
        />
        in total interest compared to Snowball ({{ planningStore.debtPayoff.months_saved_by_avalanche }} months faster).
      </div>

      <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <FinCard title="Avalanche Strategy (Highest APR First)">
          <div class="space-y-3 text-xs">
            <div class="flex items-center justify-between">
              <span class="text-white/60">Debt-Free Date</span>
              <span class="font-semibold text-white">{{ planningStore.debtPayoff.avalanche.debt_free_date }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-white/60">Months to Debt-Free</span>
              <FinBadge
                :label="`${planningStore.debtPayoff.avalanche.months_to_debt_free} months`"
                tone="income"
              />
            </div>
            <div class="flex items-center justify-between">
              <span class="text-white/60">Total Interest Paid</span>
              <FinMoneyDisplay
                :amount="planningStore.debtPayoff.avalanche.total_interest_paid"
                :currency-code="planningStore.debtPayoff.base_currency_code"
                color-mode="expense"
              />
            </div>
          </div>
        </FinCard>

        <FinCard title="Snowball Strategy (Smallest Balance First)">
          <div class="space-y-3 text-xs">
            <div class="flex items-center justify-between">
              <span class="text-white/60">Debt-Free Date</span>
              <span class="font-semibold text-white">{{ planningStore.debtPayoff.snowball.debt_free_date }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-white/60">Months to Debt-Free</span>
              <FinBadge
                :label="`${planningStore.debtPayoff.snowball.months_to_debt_free} months`"
                tone="transfer"
              />
            </div>
            <div class="flex items-center justify-between">
              <span class="text-white/60">Total Interest Paid</span>
              <FinMoneyDisplay
                :amount="planningStore.debtPayoff.snowball.total_interest_paid"
                :currency-code="planningStore.debtPayoff.base_currency_code"
                color-mode="expense"
              />
            </div>
          </div>
        </FinCard>
      </div>
    </div>

    <FinEmptyState
      v-else-if="planningStore.debtPayoff"
      icon="zmdi zmdi-check-all"
      title="No active debts to simulate"
      description="You currently have zero active liabilities with an outstanding balance."
    />
  </div>
</template>
