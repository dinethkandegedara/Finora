<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import {
  FinButton,
  FinCheckbox,
  FinCurrencySelect,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinModal,
  FinMoneyInput,
  FinProgressiveSection,
  FinSelect,
} from '@/components/ui';
import { useAccountsStore } from '@/stores/accounts';
import { useAssetsStore } from '@/stores/assets';
import { useToastStore } from '@/stores/toast';
import type { AssetType, DepreciationMethod } from '@/types/assets';

const props = defineProps<{
  open: boolean;
  defaultCurrency: string;
}>();

const emit = defineEmits<{
  close: [];
  created: [];
}>();

const accountsStore = useAccountsStore();
const assetsStore = useAssetsStore();
const toastStore = useToastStore();

const typeOptions = [
  { value: 'property', label: 'Property / Real Estate' },
  { value: 'vehicle', label: 'Vehicle' },
  { value: 'gold_jewellery', label: 'Gold & Jewellery' },
  { value: 'business_ownership', label: 'Business Ownership' },
  { value: 'equipment', label: 'Equipment / Electronics' },
  { value: 'other_valuable', label: 'Other Valuable' },
];

const acquisitionModeOptions = [
  { value: 'existing_owned', label: 'Already Owned (Opening Equity)' },
  { value: 'cash_purchase', label: 'New Cash Purchase (Deduct from Account)' },
];

const depreciationOptions = [
  { value: 'none', label: 'None (Manual / Appreciating)' },
  { value: 'straight_line', label: 'Straight-Line Depreciation' },
  { value: 'declining_balance', label: 'Declining Balance Depreciation' },
];

const today = new Date().toISOString().slice(0, 10);

const form = reactive({
  name: '',
  asset_type: 'property' as AssetType,
  currency_code: props.defaultCurrency || 'USD',
  acquisition_date: today,
  acquisition_cost: '',
  ownership_percentage: '100',
  acquisition_mode: 'existing_owned',
  payment_account_id: '',
  depreciation_method: 'none' as DepreciationMethod,
  useful_life_months: '',
  salvage_value: '0',
  is_liquid: false,
});

const saving = ref(false);
const errorMessage = ref<string | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.currency_code = props.defaultCurrency || 'USD';
      errorMessage.value = null;
    }
  },
);

async function handleSubmit(): Promise<void> {
  if (!form.name.trim() || !form.acquisition_cost) {
    errorMessage.value = 'Asset name and acquisition cost are required.';
    return;
  }
  saving.value = true;
  errorMessage.value = null;
  try {
    await assetsStore.createAsset({
      name: form.name.trim(),
      asset_type: form.asset_type,
      currency_code: form.currency_code,
      acquisition_date: form.acquisition_date,
      acquisition_cost: form.acquisition_cost,
      ownership_percentage: form.ownership_percentage || '100',
      acquisition_mode: form.acquisition_mode,
      payment_account_id:
        form.acquisition_mode === 'cash_purchase' && form.payment_account_id
          ? Number(form.payment_account_id)
          : null,
      depreciation_method: form.depreciation_method,
      useful_life_months: form.useful_life_months ? Number(form.useful_life_months) : null,
      salvage_value: form.salvage_value || '0',
      is_liquid: form.is_liquid,
    });
    toastStore.push({ tone: 'success', message: `Asset "${form.name.trim()}" added.` });
    emit('created');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to create asset.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Add / Acquire Asset"
    subtitle="Record physical assets, vehicles, property, gold, or valuables without double-counting bank cash."
    size="lg"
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

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinInput
          v-model="form.name"
          label="Asset Name"
          placeholder="e.g., Family Home or 22K Gold Chain"
          required
        />
        <FinSelect
          v-model="form.asset_type"
          label="Asset Type"
          :options="typeOptions"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency"
          required
        />
        <FinMoneyInput
          v-model="form.acquisition_cost"
          label="Acquisition Cost"
          :currency-code="form.currency_code"
          required
        />
        <FinDatePicker
          v-model="form.acquisition_date"
          label="Acquisition Date"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="form.acquisition_mode"
          label="Acquisition Mode"
          :options="acquisitionModeOptions"
          required
        />
        <FinInput
          v-model="form.ownership_percentage"
          label="Ownership Share (%)"
          type="number"
          placeholder="100"
        />
      </div>

      <FinSelect
        v-if="form.acquisition_mode === 'cash_purchase'"
        v-model="form.payment_account_id"
        label="Paid From Account"
        :options="accountOptions"
        required
      />

      <FinCheckbox
        v-model="form.is_liquid"
        label="Count as Liquid Asset"
        description="Unpledged liquid assets are included in Liquid Net Worth."
      />

      <FinProgressiveSection
        section-key="asset-depreciation"
        label="Depreciation Rules (Optional)"
        description="Configure straight-line or declining-balance depreciation for vehicles and equipment."
        :has-populated-data="form.depreciation_method !== 'none'"
      >
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FinSelect
            v-model="form.depreciation_method"
            label="Method"
            :options="depreciationOptions"
          />
          <FinInput
            v-model="form.useful_life_months"
            label="Useful Life (Months)"
            type="number"
            placeholder="60"
          />
          <FinMoneyInput
            v-model="form.salvage_value"
            label="Salvage Floor"
            :currency-code="form.currency_code"
          />
        </div>
      </FinProgressiveSection>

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
          Save Asset
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
