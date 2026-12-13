<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinDatePicker from '@/components/ui/FinDatePicker.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinMoneyDisplay from '@/components/ui/FinMoneyDisplay.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import { useToastStore } from '@/stores/toast';
import type {
  AccountReconciliation,
  FinancialAccount,
  ReconciliationWorkbenchLine,
  ReconciliationWorkbenchPayload,
} from '@/types/accounts';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';

interface Props {
  open: boolean;
  account: FinancialAccount;
  existingReconciliationId?: number | null;
}

const props = withDefaults(defineProps<Props>(), {
  existingReconciliationId: null,
});

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
  (e: 'completed'): void;
}>();

const toastStore = useToastStore();
const todayIso = new Date().toISOString().slice(0, 10);

const startForm = reactive({
  statement_date: todayIso,
  statement_balance: '',
  notes: '',
});

const activeRec = ref<AccountReconciliation | null>(null);
const lines = ref<ReconciliationWorkbenchLine[]>([]);
const postAdjustment = ref<boolean>(false);
const loading = ref<boolean>(false);
const busy = ref<boolean>(false);
const errorMessage = ref<string | null>(null);

const hasZeroDiscrepancy = computed<boolean>(() => {
  if (!activeRec.value) return false;
  return /^0+(\.0+)?$/.test(activeRec.value.discrepancy.replace('-', ''));
});

async function loadExisting(recId: number): Promise<void> {
  loading.value = true;
  errorMessage.value = null;
  try {
    const res = await apiClient.get<ApiSuccessResponse<ReconciliationWorkbenchPayload>>(
      `/financial-accounts/${props.account.id}/reconciliations/${recId}`,
    );
    activeRec.value = res.data.data.reconciliation;
    lines.value = res.data.data.lines;
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to load reconciliation session.';
  } finally {
    loading.value = false;
  }
}

watch(
  () => [props.open, props.existingReconciliationId] as const,
  ([isOpen, recId]) => {
    if (!isOpen) return;
    errorMessage.value = null;
    postAdjustment.value = false;
    if (recId) {
      void loadExisting(recId);
    } else {
      activeRec.value = null;
      lines.value = [];
      startForm.statement_date = todayIso;
      startForm.statement_balance = props.account.current_balance;
      startForm.notes = '';
    }
  },
  { immediate: true },
);

async function handleStart(): Promise<void> {
  errorMessage.value = null;
  if (!startForm.statement_balance.trim()) {
    errorMessage.value = 'Statement ending balance is required.';
    return;
  }

  busy.value = true;
  try {
    const res = await apiClient.post<ApiSuccessResponse<ReconciliationWorkbenchPayload>>(
      `/financial-accounts/${props.account.id}/reconciliations`,
      {
        statement_date: startForm.statement_date,
        statement_balance: startForm.statement_balance.trim(),
        notes: startForm.notes.trim() || null,
      },
    );
    activeRec.value = res.data.data.reconciliation;
    lines.value = res.data.data.lines;
  } catch (err: unknown) {
    errorMessage.value = err instanceof FinoraApiError || err instanceof Error ? err.message : 'Unable to start reconciliation.';
  } finally {
    busy.value = false;
  }
}

async function toggleLine(line: ReconciliationWorkbenchLine): Promise<void> {
  if (!activeRec.value || busy.value) return;
  busy.value = true;
  errorMessage.value = null;
  try {
    const payload = line.is_cleared
      ? { unclear_line_ids: [line.journal_line_id] }
      : { clear_line_ids: [line.journal_line_id] };
    const res = await apiClient.patch<ApiSuccessResponse<ReconciliationWorkbenchPayload>>(
      `/financial-accounts/${props.account.id}/reconciliations/${activeRec.value.id}/items`,
      payload,
    );
    activeRec.value = res.data.data.reconciliation;
    lines.value = res.data.data.lines;
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to update cleared item.';
  } finally {
    busy.value = false;
  }
}

async function handleFinalize(): Promise<void> {
  if (!activeRec.value) return;
  busy.value = true;
  errorMessage.value = null;
  try {
    await apiClient.post(
      `/financial-accounts/${props.account.id}/reconciliations/${activeRec.value.id}/finalize`,
      { post_adjustment_if_needed: postAdjustment.value },
      withIdempotencyKey(),
    );
    toastStore.success('Reconciliation completed', `${props.account.name} has been reconciled.`);
    emit('completed');
    emit('update:open', false);
  } catch (err: unknown) {
    errorMessage.value = err instanceof FinoraApiError || err instanceof Error ? err.message : 'Unable to finalize reconciliation.';
  } finally {
    busy.value = false;
  }
}

async function handleCancel(): Promise<void> {
  if (!activeRec.value) return;
  busy.value = true;
  errorMessage.value = null;
  try {
    await apiClient.post(
      `/financial-accounts/${props.account.id}/reconciliations/${activeRec.value.id}/cancel`,
    );
    toastStore.info('Reconciliation cancelled', 'No items were locked.');
    emit('completed');
    emit('update:open', false);
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to cancel reconciliation.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    :title="`Reconcile ${account.name}`"
    size="xl"
    @update:open="emit('update:open', $event)"
  >
    <div class="space-y-4">
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <!-- Stage 1: Start -->
      <form
        v-if="!activeRec && !loading"
        class="space-y-4"
        @submit.prevent="handleStart"
      >
        <p class="text-sm text-[var(--fin-text-muted)]">
          Enter the ending date and balance from your bank or card statement to match against your ledger entries.
        </p>

        <div class="grid gap-4 sm:grid-cols-2">
          <FinDatePicker
            v-model="startForm.statement_date"
            label="Statement Date"
            required
          />
          <FinMoneyInput
            v-model="startForm.statement_balance"
            :label="`Statement Ending Balance (${account.currency_code})`"
            :currency-code="account.currency_code"
            :allow-negative="true"
            required
          />
        </div>

        <FinInput
          v-model="startForm.notes"
          label="Notes (Optional)"
          placeholder="e.g., December 2026 monthly statement"
        />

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
            :loading="busy"
          >
            Start Reconciliation
          </FinButton>
        </div>
      </form>

      <!-- Stage 2: Workbench -->
      <div
        v-else-if="activeRec"
        class="space-y-4"
      >
        <div class="grid gap-3 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4 sm:grid-cols-4">
          <div>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Statement Balance
            </p>
            <FinMoneyDisplay
              :amount="activeRec.statement_balance"
              :currency-code="account.currency_code"
              class="text-base font-semibold text-[var(--fin-text-primary)]"
            />
          </div>
          <div>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Starting Cleared
            </p>
            <FinMoneyDisplay
              :amount="activeRec.starting_cleared_balance"
              :currency-code="account.currency_code"
              class="text-base font-semibold text-[var(--fin-text-primary)]"
            />
          </div>
          <div>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Cleared Balance
            </p>
            <FinMoneyDisplay
              :amount="activeRec.cleared_balance"
              :currency-code="account.currency_code"
              class="text-base font-semibold text-[var(--fin-text-primary)]"
            />
          </div>
          <div>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Discrepancy
            </p>
            <div class="flex items-center gap-2">
              <FinMoneyDisplay
                :amount="activeRec.discrepancy"
                :currency-code="account.currency_code"
                class="text-base font-semibold"
                :class="hasZeroDiscrepancy ? 'text-emerald-400' : 'text-amber-300'"
              />
              <FinBadge
                :label="hasZeroDiscrepancy ? 'Balanced' : 'Unresolved'"
                :tone="hasZeroDiscrepancy ? 'income' : 'warning'"
              />
            </div>
          </div>
        </div>

        <div class="max-h-72 overflow-y-auto rounded-xl border border-[var(--fin-border-subtle)]">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] text-xs uppercase text-[var(--fin-text-muted)]">
              <tr>
                <th class="px-3 py-2">
                  Clear
                </th>
                <th class="px-3 py-2">
                  Date
                </th>
                <th class="px-3 py-2">
                  Description
                </th>
                <th class="px-3 py-2 text-right">
                  Amount
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--fin-border-subtle)]">
              <tr
                v-if="lines.length === 0"
              >
                <td
                  colspan="4"
                  class="px-4 py-6 text-center text-xs text-[var(--fin-text-muted)]"
                >
                  No uncleared ledger entries up to {{ activeRec.statement_date }}.
                </td>
              </tr>
              <tr
                v-for="line in lines"
                :key="line.journal_line_id"
                class="hover:bg-[var(--fin-bg-elevated)]/60"
              >
                <td class="px-3 py-2">
                  <input
                    type="checkbox"
                    :checked="line.is_cleared"
                    :disabled="busy"
                    class="h-4 w-4 accent-[var(--fin-accent)]"
                    :aria-label="`Toggle cleared for ${line.description}`"
                    @change="toggleLine(line)"
                  >
                </td>
                <td class="fin-tabular px-3 py-2 text-xs text-[var(--fin-text-muted)]">
                  {{ line.entry_date }}
                </td>
                <td class="px-3 py-2">
                  <p class="font-medium text-[var(--fin-text-primary)]">
                    {{ line.description }}
                  </p>
                  <p
                    v-if="line.memo"
                    class="text-xs text-[var(--fin-text-muted)]"
                  >
                    {{ line.memo }}
                  </p>
                </td>
                <td class="px-3 py-2 text-right">
                  <FinMoneyDisplay
                    :amount="line.signed_delta"
                    :currency-code="account.currency_code"
                    class="font-medium"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div
          v-if="!hasZeroDiscrepancy"
          class="rounded-lg border border-amber-400/30 bg-amber-500/10 p-3"
        >
          <FinCheckbox
            v-model="postAdjustment"
            label="Post an explicit Reconciliation Adjustment journal entry to resolve the remaining discrepancy"
          />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
          <FinButton
            variant="danger"
            type="button"
            :disabled="busy"
            @click="handleCancel"
          >
            Cancel Session
          </FinButton>
          <div class="flex gap-2">
            <FinButton
              variant="ghost"
              type="button"
              :disabled="busy"
              @click="emit('update:open', false)"
            >
              Pause & Close
            </FinButton>
            <FinButton
              variant="primary"
              type="button"
              :loading="busy"
              :disabled="!hasZeroDiscrepancy && !postAdjustment"
              @click="handleFinalize"
            >
              Finalize Reconciliation
            </FinButton>
          </div>
        </div>
      </div>
    </div>
  </FinModal>
</template>
