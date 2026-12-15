<script setup lang="ts">
import { reactive, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinInput,
  FinMoneyDisplay,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { usePlanningStore } from '@/stores/planning';

defineProps<{
  defaultCurrency: string;
}>();

const planningStore = usePlanningStore();
const analyzing = ref(false);

const form = reactive({
  item_name: '',
  purchase_price: '',
  payment_mode: 'cash' as 'cash' | 'financed',
  down_payment: '0',
  monthly_installment: '0',
  term_months: '12',
});

const modeOptions = [
  { value: 'cash', label: 'Pay Upfront in Cash' },
  { value: 'financed', label: 'Financed / Monthly Installments' },
];

async function submit(): Promise<void> {
  if (!form.item_name.trim() || !form.purchase_price) return;
  analyzing.value = true;
  try {
    await planningStore.analyzeAffordability({
      item_name: form.item_name.trim(),
      purchase_price: form.purchase_price,
      payment_mode: form.payment_mode,
      down_payment: form.payment_mode === 'financed' ? form.down_payment : null,
      monthly_installment: form.payment_mode === 'financed' ? form.monthly_installment : null,
      term_months: form.payment_mode === 'financed' ? Number(form.term_months) : null,
    });
  } finally {
    analyzing.value = false;
  }
}
</script>

<template>
  <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
    <FinCard title="Can I Afford This Purchase?">
      <form
        class="space-y-4"
        @submit.prevent="submit"
      >
        <FinInput
          v-model="form.item_name"
          label="Item / Purchase Name *"
          placeholder="e.g., MacBook Pro or Used Scooter"
          required
        />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <FinMoneyInput
            v-model="form.purchase_price"
            label="Total Price *"
            :currency-code="defaultCurrency"
          />
          <FinSelect
            v-model="form.payment_mode"
            label="Payment Mode *"
            :options="modeOptions"
          />
        </div>

        <div
          v-if="form.payment_mode === 'financed'"
          class="grid grid-cols-1 gap-4 sm:grid-cols-3"
        >
          <FinMoneyInput
            v-model="form.down_payment"
            label="Down Payment"
            :currency-code="defaultCurrency"
          />
          <FinMoneyInput
            v-model="form.monthly_installment"
            label="Monthly Installment"
            :currency-code="defaultCurrency"
          />
          <FinInput
            v-model="form.term_months"
            type="number"
            label="Term (Months)"
          />
        </div>

        <FinButton
          type="submit"
          variant="primary"
          :loading="analyzing"
        >
          Analyze Affordability
        </FinButton>
      </form>
    </FinCard>

    <FinCard
      v-if="planningStore.affordability"
      title="Affordability Verdict"
    >
      <div class="space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-semibold text-white">{{ planningStore.affordability.item_name }}</h3>
          <FinBadge
            :label="planningStore.affordability.verdict.replace(/_/g, ' ').toUpperCase()"
            :tone="
              planningStore.affordability.verdict === 'affordable'
                ? 'income'
                : planningStore.affordability.verdict === 'tight_margin'
                  ? 'warning'
                  : 'expense'
            "
          />
        </div>

        <p class="text-xs text-white/75">{{ planningStore.affordability.recommendation }}</p>

        <div class="space-y-2 border-t border-white/10 pt-3 text-xs">
          <div class="flex justify-between">
            <span class="text-white/55">Baseline 90-Day Lowest Balance</span>
            <FinMoneyDisplay
              :amount="planningStore.affordability.baseline_lowest_balance_base"
              :currency-code="planningStore.affordability.base_currency_code"
              color-mode="neutral"
            />
          </div>
          <div class="flex justify-between">
            <span class="text-white/55">Post-Purchase Lowest Balance</span>
            <FinMoneyDisplay
              :amount="planningStore.affordability.post_purchase_lowest_balance_base"
              :currency-code="planningStore.affordability.base_currency_code"
              :color-mode="planningStore.affordability.causes_negative_balance ? 'expense' : 'income'"
            />
          </div>
          <div class="flex justify-between">
            <span class="text-white/55">Minimum Safety Floor</span>
            <FinMoneyDisplay
              :amount="planningStore.affordability.safety_floor_base"
              :currency-code="planningStore.affordability.base_currency_code"
              color-mode="neutral"
            />
          </div>
        </div>
      </div>
    </FinCard>
  </div>
</template>
