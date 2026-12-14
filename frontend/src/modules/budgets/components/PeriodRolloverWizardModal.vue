<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinBadge,
  FinButton,
  FinModal,
  FinMoneyDisplay,
  FinSelect,
} from '@/components/ui';
import { useBudgetsStore } from '@/stores/budgets';
import { useToastStore } from '@/stores/toast';

const props = defineProps<{
  open: boolean;
  periodId: number | null;
}>();

const emit = defineEmits<{
  close: [];
  closed: [];
}>();

const budgetsStore = useBudgetsStore();
const toastStore = useToastStore();

const loadingPreview = ref(false);
const closing = ref(false);
const savingsEnvelopeId = ref('');

const preview = computed(() => budgetsStore.closePreview);
const activeEnvelopes = computed(() => budgetsStore.envelopes.filter((e) => !e.is_archived));
const hasSweep = computed(() => Number(preview.value?.total_sweep_to_savings ?? '0') > 0);
const envelopeOptions = computed(() => [
  { value: '', label: 'Do not credit an envelope (keep unallocated)' },
  ...activeEnvelopes.value.map((env) => ({
    value: String(env.id),
    label: `${env.name} (Current: ${env.current_balance})`,
  })),
]);

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen && props.periodId !== null) {
      loadingPreview.value = true;
      try {
        await budgetsStore.fetchClosePreview(props.periodId);
        savingsEnvelopeId.value = activeEnvelopes.value[0] ? String(activeEnvelopes.value[0].id) : '';
      } catch (err: unknown) {
        toastStore.push({
          tone: 'error',
          message: err instanceof Error ? err.message : 'Unable to load rollover preview.',
        });
      } finally {
        loadingPreview.value = false;
      }
    }
  },
);

async function confirmClose(): Promise<void> {
  if (props.periodId === null) return;
  closing.value = true;
  try {
    await budgetsStore.closePeriod(
      props.periodId,
      hasSweep.value && savingsEnvelopeId.value ? Number(savingsEnvelopeId.value) : null,
    );
    toastStore.push({ tone: 'success', message: 'Budget period closed and rolled over to the next period.' });
    emit('closed');
    emit('close');
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to close budget period.',
    });
  } finally {
    closing.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    title="Close Period & Rollover Wizard"
    subtitle="Review closing variances, carryovers, and savings sweeps before locking this period permanently."
    size="xl"
    @close="emit('close')"
  >
    <div
      v-if="loadingPreview"
      class="py-8 text-center text-sm text-white/60"
    >
      Calculating period-end rollover preview...
    </div>

    <div
      v-else-if="preview"
      class="space-y-4"
    >
      <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="rounded-lg border border-white/10 bg-white/5 p-3 text-xs">
          <span class="block text-white/50">Next Period</span>
          <span class="mt-1 block font-semibold text-white">
            {{ preview.next_period_start }} &rarr; {{ preview.next_period_end }}
          </span>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-3 text-xs">
          <span class="block text-white/50">Total Rollover In</span>
          <FinMoneyDisplay
            :amount="preview.total_next_rollover_in"
            :currency-code="preview.currency_code"
            color-mode="income"
          />
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-3 text-xs">
          <span class="block text-white/50">Total Sweep to Savings</span>
          <FinMoneyDisplay
            :amount="preview.total_sweep_to_savings"
            :currency-code="preview.currency_code"
            color-mode="income"
          />
        </div>
      </div>

      <div class="overflow-x-auto rounded-lg border border-white/10">
        <table class="w-full text-left text-xs">
          <thead class="border-b border-white/10 bg-white/5 text-white/60">
            <tr>
              <th class="px-3 py-2">Category</th>
              <th class="px-3 py-2">Mode</th>
              <th class="px-3 py-2 text-right">Closing Variance</th>
              <th class="px-3 py-2 text-right">Next Rollover</th>
              <th class="px-3 py-2 text-right">Savings Sweep</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-white/10 text-white/85">
            <tr
              v-for="row in preview.rows"
              :key="row.allocation_id"
            >
              <td class="px-3 py-2 font-medium">{{ row.category_name }}</td>
              <td class="px-3 py-2">
                <FinBadge
                  :label="row.rollover_mode.replace('_', ' ')"
                  tone="neutral"
                />
              </td>
              <td class="px-3 py-2 text-right">
                <FinMoneyDisplay
                  :amount="row.closing_variance"
                  :currency-code="preview.currency_code"
                  :color-mode="Number(row.closing_variance) < 0 ? 'expense' : 'income'"
                />
              </td>
              <td class="px-3 py-2 text-right">
                <FinMoneyDisplay
                  :amount="row.next_rollover_in"
                  :currency-code="preview.currency_code"
                  color-mode="neutral"
                />
              </td>
              <td class="px-3 py-2 text-right">
                <FinMoneyDisplay
                  :amount="row.sweep_to_savings_amount"
                  :currency-code="preview.currency_code"
                  color-mode="income"
                />
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <FinSelect
        v-if="hasSweep && activeEnvelopes.length > 0"
        v-model="savingsEnvelopeId"
        label="Target Savings Envelope for Surplus Sweep"
        :options="envelopeOptions"
      />

      <div class="flex items-center justify-between pt-2">
        <span class="text-xs text-amber-200">
          <i class="zmdi zmdi-lock mr-1" /> Closing locks this period permanently.
        </span>
        <div class="flex gap-2">
          <FinButton
            variant="ghost"
            type="button"
            @click="emit('close')"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="primary"
            type="button"
            :loading="closing"
            @click="confirmClose"
          >
            Confirm Close &amp; Rollover
          </FinButton>
        </div>
      </div>
    </div>
  </FinModal>
</template>
