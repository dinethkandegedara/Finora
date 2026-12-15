<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinDatePicker,
  FinErrorBanner,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useAssetsStore } from '@/stores/assets';
import { useToastStore } from '@/stores/toast';
import type { AssetItem } from '@/types/assets';

const props = defineProps<{
  open: boolean;
  asset: AssetItem;
}>();

const emit = defineEmits<{
  close: [];
  disposed: [];
}>();

const accountsStore = useAccountsStore();
const assetsStore = useAssetsStore();
const toastStore = useToastStore();

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  disposal_date: today,
  sale_price: '',
  selling_costs: '0',
  receiving_account_id: '',
});

const saving = ref(false);
const errorMessage = ref<string | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select deposit account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

const estimatedGainLoss = computed(() => {
  const netProceeds = (Number(form.sale_price) || 0) - (Number(form.selling_costs) || 0);
  const carrying =
    (Number(props.asset.acquisition_cost) || 0) * ((Number(props.asset.ownership_percentage) || 100) / 100);
  return (netProceeds - carrying).toFixed(4);
});

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.disposal_date = today;
      form.sale_price = props.asset.current_valuation;
      form.selling_costs = '0';
      form.receiving_account_id = accountsStore.activeAccounts[0] ? String(accountsStore.activeAccounts[0].id) : '';
      errorMessage.value = null;
    }
  },
);

async function handleSubmit(): Promise<void> {
  saving.value = true;
  errorMessage.value = null;
  try {
    await assetsStore.disposeAsset(props.asset.id, {
      disposal_date: form.disposal_date,
      sale_price: form.sale_price || '0',
      selling_costs: form.selling_costs || '0',
      receiving_account_id: form.receiving_account_id ? Number(form.receiving_account_id) : null,
    });
    toastStore.push({ tone: 'success', message: 'Asset disposed and realized gain/loss posted to ledger.' });
    emit('disposed');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to dispose asset.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Dispose / Sell Asset"
    :subtitle="asset.name"
    size="md"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <FinDatePicker
        v-model="form.disposal_date"
        label="Disposal Date"
        required
      />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="form.sale_price"
          label="Sale Price"
          :currency-code="asset.currency_code"
          required
        />
        <FinMoneyInput
          v-model="form.selling_costs"
          label="Selling / Broker Costs"
          :currency-code="asset.currency_code"
        />
      </div>

      <FinSelect
        v-model="form.receiving_account_id"
        label="Deposit Proceeds Into Account"
        :options="accountOptions"
      />

      <div class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3.5 py-2.5 text-xs">
        <span class="text-white/70">Estimated Realized Gain / Loss</span>
        <FinMoneyDisplay
          :amount="estimatedGainLoss"
          :currency-code="asset.currency_code"
          :color-mode="Number(estimatedGainLoss) >= 0 ? 'income' : 'expense'"
        />
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <FinButton
          variant="ghost"
          type="button"
          @click="emit('close')"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="saving"
        >
          Confirm Disposal
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
