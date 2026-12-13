<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinDatePicker from '@/components/ui/FinDatePicker.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import FinProgressiveSection from '@/components/ui/FinProgressiveSection.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { apiClient } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useToastStore } from '@/stores/toast';
import type { FinancialAccount } from '@/types/accounts';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';

interface Props {
  open: boolean;
  defaultFromAccountId?: number | null;
}

const props = withDefaults(defineProps<Props>(), {
  defaultFromAccountId: null,
});

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
  (e: 'transferred'): void;
}>();

const accountsStore = useAccountsStore();
const toastStore = useToastStore();

const todayIso = new Date().toISOString().slice(0, 10);

const form = reactive({
  from_account_id: '',
  to_account_id: '',
  source_amount: '',
  destination_amount: '',
  fx_rate: '',
  fee_amount: '',
  entry_date: todayIso,
  description: '',
  memo: '',
});

const submitting = ref<boolean>(false);
const resolvingFx = ref<boolean>(false);
const fxWarning = ref<string | null>(null);
const errorMessage = ref<string | null>(null);
const fieldErrors = ref<Record<string, string>>({});

const activeAccounts = computed<FinancialAccount[]>(() => accountsStore.activeAccounts);

const fromOptions = computed<SelectOption[]>(() =>
  activeAccounts.value.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code} · ${a.current_balance})`,
  })),
);

const toOptions = computed<SelectOption[]>(() =>
  activeAccounts.value
    .filter((a) => String(a.id) !== form.from_account_id)
    .map((a) => ({
      value: String(a.id),
      label: `${a.name} (${a.currency_code} · ${a.current_balance})`,
    })),
);

const fromAccount = computed<FinancialAccount | null>(
  () => activeAccounts.value.find((a) => String(a.id) === form.from_account_id) ?? null,
);

const toAccount = computed<FinancialAccount | null>(
  () => activeAccounts.value.find((a) => String(a.id) === form.to_account_id) ?? null,
);

const isCrossCurrency = computed<boolean>(
  () =>
    fromAccount.value !== null &&
    toAccount.value !== null &&
    fromAccount.value.currency_code !== toAccount.value.currency_code,
);

const isCreditCardPayment = computed<boolean>(
  () => toAccount.value?.account_type === 'credit_card',
);

function resetForm(): void {
  errorMessage.value = null;
  fieldErrors.value = {};
  fxWarning.value = null;

  const first =
    (props.defaultFromAccountId
      ? activeAccounts.value.find((a) => a.id === props.defaultFromAccountId)
      : null) ?? activeAccounts.value[0];
  const second = activeAccounts.value.find((a) => a.id !== first?.id);

  form.from_account_id = first ? String(first.id) : '';
  form.to_account_id = second ? String(second.id) : '';
  form.source_amount = '';
  form.destination_amount = '';
  form.fx_rate = '';
  form.fee_amount = '';
  form.entry_date = todayIso;
  form.description = '';
  form.memo = '';
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      resetForm();
    }
  },
  { immediate: true },
);

watch(
  () => form.from_account_id,
  (nextFrom) => {
    if (form.to_account_id === nextFrom) {
      const alt = activeAccounts.value.find((a) => String(a.id) !== nextFrom);
      form.to_account_id = alt ? String(alt.id) : '';
    }
  },
);

async function resolveFxRate(): Promise<void> {
  if (!isCrossCurrency.value || !fromAccount.value || !toAccount.value) {
    form.fx_rate = '';
    fxWarning.value = null;
    return;
  }

  resolvingFx.value = true;
  fxWarning.value = null;
  try {
    const res = await apiClient.get<ApiSuccessResponse<{ rate: string }>>('/exchange-rates/resolve', {
      params: {
        from: fromAccount.value.currency_code,
        to: toAccount.value.currency_code,
        date: form.entry_date,
      },
    });
    form.fx_rate = res.data.data.rate;
  } catch {
    form.fx_rate = '';
    fxWarning.value = `No stored FX rate found for ${fromAccount.value.currency_code} -> ${toAccount.value.currency_code}. Enter the exact received amount or exchange rate manually.`;
  } finally {
    resolvingFx.value = false;
  }
}

watch(
  () => [form.from_account_id, form.to_account_id, form.entry_date, props.open] as const,
  ([, , , isOpen]) => {
    if (isOpen && isCrossCurrency.value) {
      void resolveFxRate();
    } else if (!isCrossCurrency.value) {
      form.fx_rate = '';
      form.destination_amount = '';
      fxWarning.value = null;
    }
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  errorMessage.value = null;
  fieldErrors.value = {};

  if (!form.from_account_id || !form.to_account_id) {
    errorMessage.value = 'Please select both source and destination accounts.';
    return;
  }
  if (!form.source_amount.trim()) {
    fieldErrors.value.source_amount = 'Transfer amount is required.';
    return;
  }

  submitting.value = true;
  try {
    await accountsStore.transferFunds({
      from_account_id: Number(form.from_account_id),
      to_account_id: Number(form.to_account_id),
      source_amount: form.source_amount.trim(),
      destination_amount:
        isCrossCurrency.value && form.destination_amount.trim() !== ''
          ? form.destination_amount.trim()
          : null,
      fx_rate:
        isCrossCurrency.value &&
        form.destination_amount.trim() === '' &&
        form.fx_rate.trim() !== ''
          ? form.fx_rate.trim()
          : null,
      fee_amount: form.fee_amount.trim() !== '' ? form.fee_amount.trim() : null,
      entry_date: form.entry_date,
      description: form.description.trim() || null,
      memo: form.memo.trim() || null,
    });

    toastStore.success('Transfer posted', 'Account balances and ledger entries have been updated.');
    emit('transferred');
    emit('update:open', false);
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      errorMessage.value = err.message;
      const mapped: Record<string, string> = {};
      for (const [k, msgs] of Object.entries(err.validationErrors)) {
        if (msgs[0]) mapped[k] = msgs[0];
      }
      fieldErrors.value = mapped;
    } else {
      errorMessage.value = err instanceof Error ? err.message : 'Unable to complete transfer.';
    }
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Transfer Between Accounts"
    size="lg"
    @update:open="emit('update:open', $event)"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <div
        v-if="isCreditCardPayment"
        class="flex items-center gap-2 rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] px-3 py-2 text-xs text-[var(--fin-text-secondary)]"
      >
        <FinBadge
          label="Pay Credit Card Bill"
          tone="transfer"
        />
        <span>This transfer will reduce your credit card balance without counting as a duplicate expense.</span>
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <FinSelect
          v-model="form.from_account_id"
          label="From Account"
          :options="fromOptions"
          :error="fieldErrors.from_account_id"
          required
        />

        <FinSelect
          v-model="form.to_account_id"
          label="To Account"
          :options="toOptions"
          :error="fieldErrors.to_account_id"
          required
        />
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="form.source_amount"
          :label="`Amount Sent (${fromAccount?.currency_code ?? 'USD'})`"
          :currency-code="fromAccount?.currency_code ?? 'USD'"
          :error="fieldErrors.source_amount"
          required
        />

        <FinDatePicker
          v-model="form.entry_date"
          label="Transfer Date"
          :error="fieldErrors.entry_date"
          required
        />
      </div>

      <div
        v-if="isCrossCurrency && toAccount && fromAccount"
        class="space-y-3 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4"
      >
        <div class="flex items-center justify-between">
          <h4 class="text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]">
            Cross-Currency Conversion ({{ fromAccount.currency_code }} → {{ toAccount.currency_code }})
          </h4>
          <span
            v-if="resolvingFx"
            class="text-xs text-[var(--fin-text-muted)]"
          >
            Resolving rate…
          </span>
        </div>

        <p
          v-if="fxWarning"
          class="text-xs text-amber-300"
        >
          {{ fxWarning }}
        </p>

        <div class="grid gap-3 sm:grid-cols-2">
          <FinMoneyInput
            v-model="form.destination_amount"
            :label="`Exact Amount Received (${toAccount.currency_code})`"
            :currency-code="toAccount.currency_code"
            hint="Leave blank to calculate from exchange rate"
            :error="fieldErrors.destination_amount"
          />

          <FinInput
            v-model="form.fx_rate"
            label="Exchange Rate"
            placeholder="e.g., 300.0000"
            :error="fieldErrors.fx_rate"
          />
        </div>
      </div>

      <FinInput
        v-model="form.description"
        label="Description"
        placeholder="e.g., Monthly savings sweep or credit card payment"
        :error="fieldErrors.description"
      />

      <FinProgressiveSection
        section-key="account-transfer-fee"
        label="Transfer Fee & Memo"
        description="Record bank transfer fees separately from the principal moved"
        min-tier="intermediate"
      >
        <div class="grid gap-3 pt-2 sm:grid-cols-2">
          <FinMoneyInput
            v-model="form.fee_amount"
            :label="`Transfer Fee (${fromAccount?.currency_code ?? 'USD'})`"
            :currency-code="fromAccount?.currency_code ?? 'USD'"
            :error="fieldErrors.fee_amount"
          />

          <FinInput
            v-model="form.memo"
            label="Line Memo"
            placeholder="Optional ledger note"
          />
        </div>
      </FinProgressiveSection>

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
        <FinButton
          variant="ghost"
          type="button"
          :disabled="submitting"
          @click="emit('update:open', false)"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="submitting"
        >
          Post Transfer
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
