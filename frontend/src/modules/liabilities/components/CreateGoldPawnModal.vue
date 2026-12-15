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
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';

const props = defineProps<{
  open: boolean;
  defaultCurrency: string;
}>();

const emit = defineEmits<{
  close: [];
  created: [];
}>();

const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

interface GoldItemDraft {
  localId: number;
  item_description: string;
  quantity: string;
  karat_purity: string;
  gross_weight_grams: string;
  stone_deduction_grams: string;
}

const today = new Date().toISOString().slice(0, 10);
let nextItemId = 1;

const form = reactive({
  lender_name: '',
  branch_name: '',
  ticket_number: '',
  currency_code: props.defaultCurrency || 'LKR',
  principal_amount: '',
  interest_rate: '18',
  pawn_date: today,
  maturity_date: '',
  minimum_interest_days: '15',
  ticket_fee: '0',
  is_existing_pawn: true,
  disbursement_account_id: '',
});

const items = ref<GoldItemDraft[]>([
  {
    localId: nextItemId++,
    item_description: '',
    quantity: '1',
    karat_purity: '22',
    gross_weight_grams: '',
    stone_deduction_grams: '0',
  },
]);

const saving = ref(false);
const errorMessage = ref<string | null>(null);

const accountOptions = computed(() => [
  { value: '', label: 'Select account...' },
  ...accountsStore.activeAccounts.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
]);

function netGrams(item: GoldItemDraft): number {
  const gross = Number(item.gross_weight_grams) || 0;
  const stone = Number(item.stone_deduction_grams) || 0;
  return Math.max(0, Number((gross - stone).toFixed(4)));
}

const totalNetGrams = computed(() =>
  items.value.reduce((acc, i) => acc + netGrams(i), 0).toFixed(4),
);

function addItem(): void {
  items.value.push({
    localId: nextItemId++,
    item_description: '',
    quantity: '1',
    karat_purity: '22',
    gross_weight_grams: '',
    stone_deduction_grams: '0',
  });
}

function removeItem(localId: number): void {
  if (items.value.length <= 1) return;
  items.value = items.value.filter((i) => i.localId !== localId);
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      form.currency_code = props.defaultCurrency || 'LKR';
      errorMessage.value = null;
    }
  },
);

async function handleSubmit(): Promise<void> {
  if (!form.lender_name.trim() || !form.ticket_number.trim() || !form.maturity_date) {
    errorMessage.value = 'Lender, ticket number, and maturity date are required.';
    return;
  }
  for (const item of items.value) {
    const karat = Number(item.karat_purity);
    const gross = Number(item.gross_weight_grams);
    const stone = Number(item.stone_deduction_grams) || 0;
    if (!item.item_description.trim()) {
      errorMessage.value = 'Every pledged gold item needs a description.';
      return;
    }
    if (!Number.isFinite(karat) || karat < 1 || karat > 24) {
      errorMessage.value = 'Karat purity must be between 1 and 24.';
      return;
    }
    if (!Number.isFinite(gross) || gross <= 0 || stone >= gross) {
      errorMessage.value = 'Stone deduction must be less than gross weight (net gold > 0g).';
      return;
    }
  }

  saving.value = true;
  errorMessage.value = null;
  try {
    await liabilitiesStore.createGoldPawn({
      lender_name: form.lender_name.trim(),
      branch_name: form.branch_name.trim() || null,
      ticket_number: form.ticket_number.trim(),
      currency_code: form.currency_code,
      principal_amount: form.principal_amount,
      interest_rate: form.interest_rate || '0',
      pawn_date: form.pawn_date,
      maturity_date: form.maturity_date,
      minimum_interest_days: Number(form.minimum_interest_days) || 0,
      ticket_fee: form.ticket_fee && Number(form.ticket_fee) > 0 ? form.ticket_fee : null,
      is_existing_pawn: form.is_existing_pawn,
      disbursement_account_id:
        !form.is_existing_pawn && form.disbursement_account_id
          ? Number(form.disbursement_account_id)
          : null,
      items: items.value.map((i) => ({
        item_description: i.item_description.trim(),
        quantity: Number(i.quantity) || 1,
        karat_purity: i.karat_purity,
        gross_weight_grams: i.gross_weight_grams,
        stone_deduction_grams: i.stone_deduction_grams || '0',
      })),
    });
    toastStore.push({ tone: 'success', message: `Gold pawn ticket "${form.ticket_number}" added to vault.` });
    emit('created');
    emit('close');
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to create gold pawn pledge.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Add Gold Pawn Pledge"
    subtitle="Record ticket details, itemized gold jewellery weights, and lender accrual rules."
    size="xl"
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

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <FinInput
          v-model="form.lender_name"
          label="Lender / Bank / Jeweller"
          placeholder="e.g., People's Bank"
          required
        />
        <FinInput
          v-model="form.branch_name"
          label="Branch"
          placeholder="e.g., Kandy"
        />
        <FinInput
          v-model="form.ticket_number"
          label="Pawn Ticket #"
          placeholder="e.g., GP-2026-001"
          required
        />
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
        <FinCurrencySelect
          v-model="form.currency_code"
          label="Currency"
          required
        />
        <FinMoneyInput
          v-model="form.principal_amount"
          label="Pawn Principal"
          :currency-code="form.currency_code"
          required
        />
        <FinDatePicker
          v-model="form.pawn_date"
          label="Pawn Date"
          required
        />
        <FinDatePicker
          v-model="form.maturity_date"
          label="Maturity Date"
          required
        />
      </div>

      <FinProgressiveSection
        section-key="gold-pawn-rules"
        label="Interest Rate & Minimum-Tenure Rules"
        description="Configure annual rate, minimum interest floor days, and ticket fee."
        :has-populated-data="true"
      >
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <FinInput
            v-model="form.interest_rate"
            label="Annual Interest Rate (%)"
            type="number"
            required
          />
          <FinInput
            v-model="form.minimum_interest_days"
            label="Minimum Interest Floor (Days)"
            type="number"
          />
          <FinMoneyInput
            v-model="form.ticket_fee"
            label="Ticket / Documentation Fee"
            :currency-code="form.currency_code"
          />
        </div>
      </FinProgressiveSection>

      <!-- Pledged Gold Items -->
      <div class="space-y-3 rounded-lg border border-amber-400/25 bg-amber-500/5 p-3.5">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold text-amber-200">
            Pledged Gold Items (Total Net Gold: {{ totalNetGrams }}g)
          </span>
          <FinButton
            variant="secondary"
            type="button"
            size="sm"
            @click="addItem"
          >
            + Add Item
          </FinButton>
        </div>

        <div
          v-for="item in items"
          :key="item.localId"
          class="grid grid-cols-1 items-end gap-2.5 sm:grid-cols-12"
        >
          <div class="sm:col-span-4">
            <FinInput
              v-model="item.item_description"
              label="Item Description"
              placeholder="e.g., 22K Gold Chain"
              required
            />
          </div>
          <div class="sm:col-span-2">
            <FinInput
              v-model="item.karat_purity"
              label="Karat (1–24)"
              type="number"
              required
            />
          </div>
          <div class="sm:col-span-2">
            <FinInput
              v-model="item.gross_weight_grams"
              label="Gross (g)"
              type="number"
              required
            />
          </div>
          <div class="sm:col-span-2">
            <FinInput
              v-model="item.stone_deduction_grams"
              label="Stone (g)"
              type="number"
            />
          </div>
          <div class="sm:col-span-1 text-right text-xs text-amber-200">
            <span class="block text-[10px] text-white/50">Net (g)</span>
            <strong>{{ netGrams(item).toFixed(2) }}g</strong>
          </div>
          <div class="flex justify-end sm:col-span-1">
            <button
              type="button"
              class="rounded p-1.5 text-rose-300 hover:bg-rose-500/15 disabled:opacity-40"
              :disabled="items.length <= 1"
              aria-label="Remove gold item"
              @click="removeItem(item.localId)"
            >
              <i class="zmdi zmdi-delete" />
            </button>
          </div>
        </div>
      </div>

      <FinCheckbox
        v-model="form.is_existing_pawn"
        label="Existing Gold Pawn (Already pledged before Finora)"
        description="Uncheck to record cash proceeds into one of your accounts."
      />

      <FinSelect
        v-if="!form.is_existing_pawn"
        v-model="form.disbursement_account_id"
        label="Deposit Pawn Proceeds Into Account"
        :options="accountOptions"
        required
      />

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
          Save Gold Pawn Pledge
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
