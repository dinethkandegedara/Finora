<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { FinBadge, FinMoneyDisplay } from '@/components/ui';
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
const savingsEnvelopeId = ref<number | null>(null);

const preview = computed(() => budgetsStore.closePreview);
const activeEnvelopes = computed(() => budgetsStore.envelopes.filter((e) => !e.is_archived));
const hasSweep = computed(() => Number(preview.value?.total_sweep_to_savings ?? '0') > 0);

watch(
  () => props.open,
  async (isOpen) => {
    if (isOpen && props.periodId !== null) {
      loadingPreview.value = true;
      try {
        await budgetsStore.fetchClosePreview(props.periodId);
        savingsEnvelopeId.value = activeEnvelopes.value[0]?.id ?? null;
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
      hasSweep.value ? savingsEnvelopeId.value : null,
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
  <div
    v-if="open"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
    role="dialog"
    aria-modal="true"
    aria-labelledby="rollover-wizard-title"
  >
    <div class="fin-card max-h-[90vh] w-full max-w-3xl overflow-y-auto p-6">
      <div class="flex items-center justify-between border-b border-white/10 pb-3">
        <div>
          <h2
            id="rollover-wizard-title"
            class="text-lg font-semibold text-white"
          >
            Close Period &amp; Rollover Wizard
          </h2>
          <p class="text-xs text-white/60">
            Review closing variances, carryovers, and savings sweeps before locking this period permanently.
          </p>
        </div>
        <button
          type="button"
          class="rounded-md p-1.5 text-white/60 hover:bg-white/10 hover:text-white"
          aria-label="Close modal"
          @click="emit('close')"
        >
          <i class="zmdi zmdi-close text-lg" />
        </button>
      </div>

      <div
        v-if="loadingPreview"
        class="py-8 text-center text-sm text-white/60"
      >
        Calculating period-end rollover preview...
      </div>

      <div
        v-else-if="preview"
        class="mt-4 space-y-4"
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

        <div
          v-if="hasSweep && activeEnvelopes.length > 0"
          class="rounded-lg border border-emerald-400/30 bg-emerald-500/10 p-3"
        >
          <label
            for="sweep-envelope"
            class="mb-1 block text-xs font-medium text-emerald-200"
          >
            Target Savings Envelope for Surplus Sweep
          </label>
          <select
            id="sweep-envelope"
            v-model.number="savingsEnvelopeId"
            class="fin-input w-full text-xs"
          >
            <option :value="null">Do not credit an envelope (keep unallocated)</option>
            <option
              v-for="env in activeEnvelopes"
              :key="env.id"
              :value="env.id"
            >
              {{ env.name }} (Current: {{ env.current_balance }})
            </option>
          </select>
        </div>

        <div class="flex items-center justify-between border-t border-white/10 pt-4">
          <span class="text-xs text-amber-200">
            <i class="zmdi zmdi-lock mr-1" /> Closing locks this period permanently.
          </span>
          <div class="flex gap-2">
            <button
              type="button"
              class="fin-btn-secondary px-4 py-2 text-xs"
              @click="emit('close')"
            >
              Cancel
            </button>
            <button
              type="button"
              class="fin-btn-primary px-4 py-2 text-xs disabled:opacity-50"
              :disabled="closing"
              @click="confirmClose"
            >
              {{ closing ? 'Closing...' : 'Confirm Close & Rollover' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
