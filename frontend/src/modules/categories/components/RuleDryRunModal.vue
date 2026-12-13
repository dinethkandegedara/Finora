<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import type { ApiSuccessResponse } from '@/types/api';
import type { RuleDryRunResult } from '@/types/categories';

interface Props {
  open: boolean;
}

defineProps<Props>();

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
}>();

const authStore = useAuthStore();
const baseCurrency = computed<string>(
  () => authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const typeOptions: SelectOption[] = [
  { value: 'expense', label: 'Expense' },
  { value: 'income', label: 'Income' },
];

const form = reactive({
  description: '',
  payee: '',
  amount: '',
  transaction_type: 'expense',
});

const testing = ref<boolean>(false);
const errorMessage = ref<string | null>(null);
const result = ref<RuleDryRunResult | null>(null);

async function runTest(): Promise<void> {
  testing.value = true;
  errorMessage.value = null;
  try {
    const res = await apiClient.post<ApiSuccessResponse<RuleDryRunResult>>(
      '/categorization-rules/dry-run',
      {
        description: form.description.trim() || null,
        payee: form.payee.trim() || null,
        amount: form.amount.trim() || null,
        transaction_type: form.transaction_type,
      },
    );
    result.value = res.data.data;
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to run rule test.';
  } finally {
    testing.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Test Categorization Rules (Dry Run)"
    size="md"
    @update:open="emit('update:open', $event)"
  >
    <form
      class="space-y-4"
      @submit.prevent="runTest"
    >
      <p class="text-xs text-[var(--fin-text-muted)]">
        Simulate a transaction description and amount against your active rules. Dry runs never create transactions or increment rule hit counts.
      </p>

      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <FinInput
        v-model="form.description"
        label="Sample Description"
        placeholder="e.g., PICKME Ride to Fort"
      />

      <div class="grid gap-4 sm:grid-cols-2">
        <FinMoneyInput
          v-model="form.amount"
          label="Sample Amount"
          :currency-code="baseCurrency"
        />
        <FinSelect
          v-model="form.transaction_type"
          label="Transaction Type"
          :options="typeOptions"
        />
      </div>

      <div
        v-if="result"
        class="rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4 text-sm"
      >
        <div class="flex items-center gap-2">
          <FinBadge
            :label="result.matched ? 'Matched' : 'No Match'"
            :tone="result.matched ? 'income' : 'neutral'"
          />
          <span
            v-if="result.matched"
            class="text-xs text-[var(--fin-text-secondary)]"
          >
            Rules: {{ result.matched_rule_names.join(', ') }}
          </span>
        </div>
        <p
          v-if="result.assign_category_name"
          class="mt-2 text-xs text-[var(--fin-text-primary)]"
        >
          Assigned Category: <strong>{{ result.assign_category_name }}</strong>
        </p>
      </div>

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
        <FinButton
          variant="ghost"
          type="button"
          @click="emit('update:open', false)"
        >
          Close
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="testing"
        >
          Run Dry Test
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
