<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import {
  FinCard,
  FinEmptyState,
  FinMoneyDisplay,
  FinMoneyInput,
  FinProgressBar,
} from '@/components/ui';
import EnvelopeReallocateModal from '@/modules/budgets/components/EnvelopeReallocateModal.vue';
import { useBudgetsStore } from '@/stores/budgets';
import { useToastStore } from '@/stores/toast';
import type { BudgetEnvelopeItem, BudgetItem } from '@/types/budgets';

const props = defineProps<{
  budget: BudgetItem;
}>();

const budgetsStore = useBudgetsStore();
const toastStore = useToastStore();

const newEnv = reactive({
  name: '',
  target_amount: '',
});
const creating = ref(false);
const actionAmounts = reactive<Record<number, string>>({});
const showReallocModal = ref(false);
const reallocFromId = ref<number | null>(null);

const activeEnvelopes = computed(() => budgetsStore.envelopes.filter((e) => !e.is_archived));

function envelopePct(env: BudgetEnvelopeItem): number {
  const target = Number(env.target_amount ?? '0');
  if (target <= 0) return 0;
  return Math.min(100, Math.round((Number(env.current_balance) / target) * 100));
}

async function handleCreate(): Promise<void> {
  if (!newEnv.name.trim()) return;
  creating.value = true;
  try {
    await budgetsStore.createEnvelope(props.budget.id, {
      name: newEnv.name.trim(),
      target_amount: newEnv.target_amount.trim() ? newEnv.target_amount.trim() : null,
    });
    newEnv.name = '';
    newEnv.target_amount = '';
    toastStore.push({ tone: 'success', message: 'Virtual envelope created.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to create envelope.',
    });
  } finally {
    creating.value = false;
  }
}

async function handleFund(env: BudgetEnvelopeItem): Promise<void> {
  const amt = (actionAmounts[env.id] ?? '').trim();
  if (!amt || Number(amt) <= 0) return;
  try {
    await budgetsStore.fundEnvelope(env.id, amt, 'Manual envelope funding');
    actionAmounts[env.id] = '';
    toastStore.push({ tone: 'success', message: `Funded "${env.name}".` });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to fund envelope.',
    });
  }
}

async function handleRelease(env: BudgetEnvelopeItem): Promise<void> {
  const amt = (actionAmounts[env.id] ?? '').trim();
  if (!amt || Number(amt) <= 0) return;
  try {
    await budgetsStore.releaseEnvelope(env.id, amt, 'Release to unallocated funds');
    actionAmounts[env.id] = '';
    toastStore.push({ tone: 'success', message: `Released funds from "${env.name}".` });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to release envelope funds.',
    });
  }
}

async function handleArchive(env: BudgetEnvelopeItem): Promise<void> {
  try {
    await budgetsStore.archiveEnvelope(env.id);
    toastStore.push({ tone: 'success', message: `Archived "${env.name}".` });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to archive envelope.',
    });
  }
}

function openReallocate(fromId: number): void {
  reallocFromId.value = fromId;
  showReallocModal.value = true;
}

async function handleReallocate(payload: {
  fromId: number;
  toId: number;
  amount: string;
  note: string;
}): Promise<void> {
  try {
    await budgetsStore.reallocateEnvelopes(payload.fromId, payload.toId, payload.amount, payload.note || undefined);
    showReallocModal.value = false;
    toastStore.push({ tone: 'success', message: 'Funds moved between envelopes.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to reallocate envelope funds.',
    });
  }
}
</script>

<template>
  <div class="space-y-5">
    <!-- Create Envelope Card -->
    <FinCard
      title="Create Virtual Envelope"
      subtitle="Virtual envelopes earmark cash without moving money between real bank accounts."
    >
      <form
        class="grid grid-cols-1 items-end gap-3 sm:grid-cols-3"
        @submit.prevent="handleCreate"
      >
        <div>
          <label
            for="new-env-name"
            class="mb-1 block text-xs text-white/75"
          >
            Envelope Name
          </label>
          <input
            id="new-env-name"
            v-model="newEnv.name"
            type="text"
            placeholder="e.g. Emergency Buffer"
            class="fin-input w-full text-xs"
            required
          >
        </div>

        <FinMoneyInput
          v-model="newEnv.target_amount"
          label="Target Amount (optional)"
          :currency-code="budget.currency_code"
          placeholder="0.00"
        />

        <div>
          <button
            type="submit"
            class="fin-btn-primary w-full px-4 py-2 text-xs disabled:opacity-50"
            :disabled="creating"
          >
            <i class="zmdi zmdi-plus mr-1" /> Create Envelope
          </button>
        </div>
      </form>
    </FinCard>

    <!-- Envelopes Grid -->
    <div
      v-if="activeEnvelopes.length > 0"
      class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3"
    >
      <FinCard
        v-for="env in activeEnvelopes"
        :key="env.id"
      >
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-white">{{ env.name }}</h3>
            <p class="mt-0.5 text-xs text-white/55">
              {{ env.target_amount ? `Target: ${env.target_amount} ${env.currency_code}` : 'No target cap' }}
            </p>
          </div>
          <div class="text-right">
            <FinMoneyDisplay
              :amount="env.current_balance"
              :currency-code="env.currency_code"
              color-mode="income"
            />
          </div>
        </div>

        <div
          v-if="env.target_amount && Number(env.target_amount) > 0"
          class="mt-3"
        >
          <FinProgressBar
            :value-pct="envelopePct(env)"
            :show-overflow="false"
          />
        </div>

        <div class="mt-4 flex items-center gap-2">
          <input
            v-model="actionAmounts[env.id]"
            type="number"
            min="0.01"
            step="0.01"
            placeholder="Amount"
            class="fin-input w-full text-xs"
          >
          <button
            type="button"
            class="fin-btn-primary px-2.5 py-1.5 text-xs"
            @click="handleFund(env)"
          >
            Fund
          </button>
          <button
            type="button"
            class="fin-btn-secondary px-2.5 py-1.5 text-xs"
            @click="handleRelease(env)"
          >
            Release
          </button>
        </div>

        <div class="mt-3 flex items-center justify-between border-t border-white/10 pt-2.5 text-xs">
          <button
            type="button"
            class="text-sky-300 hover:text-sky-200 disabled:opacity-40"
            :disabled="activeEnvelopes.length < 2"
            @click="openReallocate(env.id)"
          >
            <i class="zmdi zmdi-swap mr-1" /> Reallocate
          </button>
          <button
            type="button"
            class="text-rose-300 hover:text-rose-200"
            @click="handleArchive(env)"
          >
            Archive
          </button>
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-email"
      title="No virtual envelopes yet"
      description="Create envelopes above to earmark cash for groceries, travel, or an emergency buffer."
    />

    <EnvelopeReallocateModal
      :open="showReallocModal"
      :envelopes="activeEnvelopes"
      :initial-from-id="reallocFromId"
      :currency-code="budget.currency_code"
      @close="showReallocModal = false"
      @submit="handleReallocate"
    />
  </div>
</template>
