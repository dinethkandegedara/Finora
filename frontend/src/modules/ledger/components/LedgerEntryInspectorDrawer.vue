<script setup lang="ts">
import { ref, watch } from 'vue';
import {
  FinBadge,
  FinDrawer,
  FinErrorBanner,
  FinMoneyDisplay,
  FinSkeleton,
} from '@/components/ui';
import { apiClient } from '@/services/api/client';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';
import type { DecimalString } from '@/types/money';

export interface JournalLineView {
  id: number;
  line_order: number;
  ledger_account_id: number;
  ledger_account: {
    id: number;
    code: string;
    name: string;
    account_type: string;
  } | null;
  currency_code: string;
  debit_native_amount: DecimalString;
  credit_native_amount: DecimalString;
  fx_rate_to_base: DecimalString;
  debit_base_amount: DecimalString;
  credit_base_amount: DecimalString;
  memo: string | null;
}

export interface JournalEntryView {
  id: number;
  entry_number: string;
  entry_date: string;
  description: string;
  source_type: string;
  source_id: number | null;
  status: 'posted' | 'reversed';
  reversal_of_entry_id: number | null;
  reversed_by_entry_id: number | null;
  posted_at: string;
  lines: JournalLineView[];
  totals: {
    debit_base: DecimalString;
    credit_base: DecimalString;
  };
}

interface Props {
  open: boolean;
  entryId?: number | null;
  preloadedEntry?: JournalEntryView | null;
  baseCurrencyCode?: string;
  teleport?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  entryId: null,
  preloadedEntry: null,
  baseCurrencyCode: 'USD',
  teleport: true,
});

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const loading = ref<boolean>(false);
const errorMessage = ref<string | null>(null);
const entry = ref<JournalEntryView | null>(props.preloadedEntry);

async function fetchEntry(id: number): Promise<void> {
  loading.value = true;
  errorMessage.value = null;
  try {
    const res = await apiClient.get<ApiSuccessResponse<JournalEntryView>>(`/ledger/entries/${id}`);
    entry.value = res.data.data;
  } catch (err: unknown) {
    errorMessage.value =
      err instanceof FinoraApiError ? err.message : 'Unable to load journal entry.';
  } finally {
    loading.value = false;
  }
}

watch(
  () => [props.open, props.entryId, props.preloadedEntry] as const,
  ([open, id, preloaded]) => {
    if (!open) return;
    if (preloaded) {
      entry.value = preloaded;
      errorMessage.value = null;
      return;
    }
    if (typeof id === 'number' && id > 0) {
      void fetchEntry(id);
    }
  },
  { immediate: true },
);
</script>

<template>
  <FinDrawer
    :open="open"
    :title="entry ? `Journal ${entry.entry_number}` : 'Ledger Entry Inspector'"
    subtitle="Read-only double-entry accounting verification"
    width-class="max-w-2xl"
    :teleport="teleport"
    @close="emit('close')"
  >
    <FinSkeleton
      v-if="loading"
      variant="table-row"
      :count="4"
      :columns="4"
    />

    <FinErrorBanner
      v-else-if="errorMessage"
      :message="errorMessage"
      :retryable="typeof entryId === 'number'"
      @retry="entryId && fetchEntry(entryId)"
    />

    <div
      v-else-if="entry"
      class="space-y-4"
    >
      <div class="flex flex-wrap items-center justify-between gap-2 rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-3.5 text-xs">
        <div>
          <p class="font-semibold text-[var(--fin-text-primary)]">
            {{ entry.description }}
          </p>
          <p class="fin-tabular mt-0.5 text-[var(--fin-text-muted)]">
            Date: {{ entry.entry_date }} · Source: {{ entry.source_type }}
          </p>
        </div>
        <FinBadge
          :label="entry.status"
          :tone="entry.status === 'posted' ? 'income' : 'warning'"
        />
      </div>

      <div class="table-responsive rounded-md border border-[var(--fin-border-subtle)]">
        <table class="w-full border-collapse text-xs">
          <thead>
            <tr class="border-b border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-elevated)] uppercase tracking-wider text-[var(--fin-text-secondary)]">
              <th class="px-3 py-2.5 text-left">
                Ledger Account
              </th>
              <th class="px-3 py-2.5 text-right">
                Native
              </th>
              <th class="px-3 py-2.5 text-right">
                FX Rate
              </th>
              <th class="px-3 py-2.5 text-right">
                Debit ({{ baseCurrencyCode }})
              </th>
              <th class="px-3 py-2.5 text-right">
                Credit ({{ baseCurrencyCode }})
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[var(--fin-border-subtle)]">
            <tr
              v-for="line in entry.lines"
              :key="line.id"
            >
              <td class="px-3 py-2.5 text-[var(--fin-text-primary)]">
                <p class="font-medium">
                  {{ line.ledger_account?.name ?? `Account #${line.ledger_account_id}` }}
                </p>
                <p class="text-[11px] text-[var(--fin-text-muted)]">
                  {{ line.ledger_account?.code }}
                </p>
              </td>
              <td class="fin-tabular px-3 py-2.5 text-right text-[var(--fin-text-secondary)]">
                {{
                  line.debit_native_amount !== '0.0000'
                    ? `${line.currency_code} ${line.debit_native_amount}`
                    : `${line.currency_code} ${line.credit_native_amount}`
                }}
              </td>
              <td class="fin-tabular px-3 py-2.5 text-right text-[var(--fin-text-muted)]">
                {{ line.fx_rate_to_base }}
              </td>
              <td class="px-3 py-2.5 text-right">
                <FinMoneyDisplay
                  v-if="line.debit_base_amount !== '0.0000'"
                  :amount="line.debit_base_amount"
                  :currency-code="baseCurrencyCode"
                />
                <span
                  v-else
                  class="text-[var(--fin-text-muted)]"
                >—</span>
              </td>
              <td class="px-3 py-2.5 text-right">
                <FinMoneyDisplay
                  v-if="line.credit_base_amount !== '0.0000'"
                  :amount="line.credit_base_amount"
                  :currency-code="baseCurrencyCode"
                />
                <span
                  v-else
                  class="text-[var(--fin-text-muted)]"
                >—</span>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="border-t-2 border-[var(--fin-border-strong)] bg-[var(--fin-bg-card-elevated)] font-semibold">
              <td
                colspan="3"
                class="px-3 py-2.5 text-right uppercase tracking-wider text-[var(--fin-text-secondary)]"
              >
                Balanced Totals (DR = CR)
              </td>
              <td class="px-3 py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="entry.totals.debit_base"
                  :currency-code="baseCurrencyCode"
                  color-mode="income"
                />
              </td>
              <td class="px-3 py-2.5 text-right">
                <FinMoneyDisplay
                  :amount="entry.totals.credit_base"
                  :currency-code="baseCurrencyCode"
                  color-mode="income"
                />
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </FinDrawer>
</template>
