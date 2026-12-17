<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { FinBadge, FinCard, FinMoneyDisplay, FinMoneyInput } from '@/components/ui';
import { useBudgetsStore, type UpsertAllocationInput } from '@/stores/budgets';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import type { AllocationGroup, BudgetItem, BudgetPeriodItem, RolloverMode } from '@/types/budgets';

const props = defineProps<{
  budget: BudgetItem;
  period: BudgetPeriodItem;
}>();

const budgetsStore = useBudgetsStore();
const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();

interface EditableRow {
  localId: number;
  category_id: number | null;
  allocation_group: AllocationGroup;
  label: string;
  planned_amount: string;
  rollover_mode_override: RolloverMode | '';
  alert_threshold_percent: number;
}

const isClosed = computed(() => props.period.status === 'closed');
const saving = ref(false);
const sweeping = ref(false);
const applyingPct = ref(false);
let nextLocalId = 1;

const expectedIncome = ref(props.period.expected_income_amount ?? '0.0000');
const rows = ref<EditableRow[]>([]);

const pctRules = reactive<Record<string, string>>({
  needs: '50',
  wants: '30',
  savings: '20',
  debt: '0',
  emergency: '0',
});

const expenseCategories = computed(() =>
  categoriesStore.flatCategories.filter((c) => c.domain_type === 'expense'),
);

function hydrateFromPeriod(period: BudgetPeriodItem): void {
  expectedIncome.value = period.expected_income_amount ?? '0.0000';
  rows.value = period.allocations.map((a) => ({
    localId: nextLocalId++,
    category_id: a.category_id,
    allocation_group: a.allocation_group,
    label: a.label ?? '',
    planned_amount: a.planned_amount,
    rollover_mode_override: a.rollover_mode_override ?? '',
    alert_threshold_percent: a.alert_threshold_percent,
  }));

  const savedRules = budgetsStore.strategy?.percentage_rules ?? props.budget.percentage_rules;
  if (savedRules) {
    for (const key of Object.keys(pctRules)) {
      pctRules[key] = savedRules[key] ?? '0';
    }
  }
}

watch(
  () => props.period,
  (p) => hydrateFromPeriod(p),
  { immediate: true },
);

const totalPlannedNum = computed(() =>
  rows.value.reduce((acc, r) => acc + (Number(r.planned_amount) || 0), 0),
);
const expectedIncomeNum = computed(() => Number(expectedIncome.value) || 0);
const unassignedNum = computed(() => expectedIncomeNum.value - totalPlannedNum.value);

const liveZbbStatus = computed<'balanced' | 'under_allocated' | 'over_allocated'>(() => {
  if (Math.abs(unassignedNum.value) < 0.005) return 'balanced';
  return unassignedNum.value > 0 ? 'under_allocated' : 'over_allocated';
});

const pctSum = computed(() =>
  Object.values(pctRules).reduce((acc, v) => acc + (Number(v) || 0), 0),
);
const pctValid = computed(() => Math.abs(pctSum.value - 100) < 0.005);

function addRow(): void {
  if (isClosed.value) return;
  rows.value.push({
    localId: nextLocalId++,
    category_id: null,
    allocation_group: 'needs',
    label: '',
    planned_amount: '0.0000',
    rollover_mode_override: '',
    alert_threshold_percent: 80,
  });
}

function removeRow(localId: number): void {
  if (isClosed.value) return;
  rows.value = rows.value.filter((r) => r.localId !== localId);
}

async function handleSave(): Promise<void> {
  if (isClosed.value) return;
  saving.value = true;
  try {
    const payload: UpsertAllocationInput[] = rows.value.map((r) => ({
      category_id: r.category_id,
      allocation_group: r.allocation_group,
      label: r.label.trim() ? r.label.trim() : null,
      planned_amount: r.planned_amount.trim() || '0',
      rollover_mode_override: r.rollover_mode_override === '' ? null : r.rollover_mode_override,
      alert_threshold_percent: Number(r.alert_threshold_percent) || 80,
    }));
    await budgetsStore.upsertAllocations(
      props.period.id,
      payload,
      expectedIncome.value.trim() ? expectedIncome.value.trim() : null,
    );
    toastStore.push({ tone: 'success', message: 'Budget allocations saved.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to save allocations.',
    });
  } finally {
    saving.value = false;
  }
}

async function handleSweepRemainder(): Promise<void> {
  if (isClosed.value) return;
  sweeping.value = true;
  try {
    await budgetsStore.autoAssignZbbRemainder(props.period.id, 'savings', 'ZBB Remainder Sweep');
    toastStore.push({ tone: 'success', message: 'Unassigned remainder swept to Savings.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to sweep ZBB remainder.',
    });
  } finally {
    sweeping.value = false;
  }
}

async function handleApplyPercentages(): Promise<void> {
  if (isClosed.value || !pctValid.value) return;
  applyingPct.value = true;
  try {
    const filtered: Record<string, string> = {};
    for (const [k, v] of Object.entries(pctRules)) {
      if ((Number(v) || 0) > 0) {
        filtered[k] = String(Number(v));
      }
    }
    await budgetsStore.applyPercentageTargets(props.period.id, filtered);
    toastStore.push({ tone: 'success', message: 'Percentage allocation targets applied.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to apply percentage targets.',
    });
  } finally {
    applyingPct.value = false;
  }
}
</script>

<template>
  <div class="space-y-5">
    <!-- Closed Period Lock Banner -->
    <div
      v-if="isClosed"
      class="flex items-center gap-2 rounded-xl border border-amber-400/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-200"
    >
      <i class="zmdi zmdi-lock text-base" />
      <span>This budget period is <strong>closed</strong> and locked for historical integrity. Allocations are read-only.</span>
    </div>

    <!-- Expected Income + Live ZBB Status Bar -->
    <FinCard title="Period Income &amp; Zero-Based Balance">
      <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div>
          <FinMoneyInput
            v-model="expectedIncome"
            label="Expected Period Income"
            :currency-code="budget.currency_code"
            :disabled="isClosed"
          />
        </div>

        <div class="flex flex-col justify-center rounded-lg border border-white/10 bg-white/5 p-3">
          <div class="flex items-center justify-between text-xs">
            <span class="text-white/60">Unassigned to Budget</span>
            <FinBadge
              :label="
                liveZbbStatus === 'balanced'
                  ? 'Balanced ($0 Left)'
                  : liveZbbStatus === 'under_allocated'
                    ? 'Under-Allocated'
                    : 'Over-Allocated'
              "
              :tone="
                liveZbbStatus === 'balanced'
                  ? 'income'
                  : liveZbbStatus === 'under_allocated'
                    ? 'warning'
                    : 'danger'
              "
            />
          </div>
          <div class="mt-1 text-lg font-semibold">
            <FinMoneyDisplay
              :amount="unassignedNum.toFixed(4)"
              :currency-code="budget.currency_code"
              :color-mode="liveZbbStatus === 'over_allocated' ? 'expense' : 'income'"
            />
          </div>
        </div>

        <div class="flex items-center justify-end gap-2">
          <button
            type="button"
            class="fin-btn-secondary px-3.5 py-2 text-xs disabled:opacity-50"
            :disabled="isClosed || sweeping || unassignedNum <= 0"
            @click="handleSweepRemainder"
          >
            <i class="zmdi zmdi-flash mr-1" />
            {{ sweeping ? 'Sweeping...' : 'Sweep Remainder to Savings' }}
          </button>
        </div>
      </div>
    </FinCard>

    <!-- Percentage Split Editor -->
    <FinCard
      title="Percentage Allocation Targets"
      subtitle="Split expected income across groups (must total exactly 100%)."
    >
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div
          v-for="group in ['needs', 'wants', 'savings', 'debt', 'emergency']"
          :key="group"
        >
          <label
            :for="`pct-${group}`"
            class="mb-1 block text-xs font-medium capitalize text-white/75"
          >
            {{ group }} (%)
          </label>
          <input
            :id="`pct-${group}`"
            v-model="pctRules[group]"
            type="number"
            min="0"
            max="100"
            step="0.5"
            :disabled="isClosed"
            class="fin-input w-full text-xs"
          >
        </div>
      </div>

      <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
        <span
          class="text-xs font-medium"
          :class="pctValid ? 'text-emerald-300' : 'text-rose-300'"
        >
          Total Split: {{ pctSum.toFixed(2) }}% {{ pctValid ? '(Valid)' : '(Must equal 100.00%)' }}
        </span>
        <button
          type="button"
          class="fin-btn-secondary px-3.5 py-1.5 text-xs disabled:opacity-50"
          :disabled="isClosed || !pctValid || applyingPct"
          @click="handleApplyPercentages"
        >
          {{ applyingPct ? 'Applying...' : 'Apply Percentage Targets' }}
        </button>
      </div>
    </FinCard>

    <!-- Editable Category Allocation Rows -->
    <FinCard title="Category &amp; Group Allocations">
      <div class="space-y-3">
        <div
          v-for="row in rows"
          :key="row.localId"
          class="grid grid-cols-1 items-end gap-2.5 rounded-lg border border-white/10 bg-white/5 p-3 md:grid-cols-12"
        >
          <div class="md:col-span-3">
            <label class="mb-1 block text-[11px] text-white/60">Category</label>
            <select
              v-model="row.category_id"
              :disabled="isClosed"
              class="fin-input w-full text-xs"
            >
              <option :value="null">Group Bucket (No Category)</option>
              <option
                v-for="cat in expenseCategories"
                :key="cat.id"
                :value="cat.id"
              >
                {{ cat.name }}
              </option>
            </select>
          </div>

          <div class="md:col-span-2">
            <label class="mb-1 block text-[11px] text-white/60">Group</label>
            <select
              v-model="row.allocation_group"
              :disabled="isClosed"
              class="fin-input w-full text-xs"
            >
              <option value="needs">Needs</option>
              <option value="wants">Wants</option>
              <option value="savings">Savings</option>
              <option value="debt">Debt</option>
              <option value="emergency">Emergency</option>
              <option value="flexible">Flexible</option>
            </select>
          </div>

          <div class="md:col-span-2">
            <FinMoneyInput
              v-model="row.planned_amount"
              label="Planned"
              :currency-code="budget.currency_code"
              :disabled="isClosed"
            />
          </div>

          <div class="md:col-span-2">
            <label class="mb-1 block text-[11px] text-white/60">Rollover Override</label>
            <select
              v-model="row.rollover_mode_override"
              :disabled="isClosed"
              class="fin-input w-full text-xs"
            >
              <option value="">Budget Default</option>
              <option value="reset">Reset</option>
              <option value="carry_positive">Carry Positive</option>
              <option value="carry_both">Carry Both</option>
              <option value="sweep_to_savings">Sweep to Savings</option>
            </select>
          </div>

          <div class="md:col-span-2">
            <label class="mb-1 block text-[11px] text-white/60">Alert Threshold (%)</label>
            <input
              v-model.number="row.alert_threshold_percent"
              type="number"
              min="1"
              max="100"
              :disabled="isClosed"
              class="fin-input w-full text-xs"
            >
          </div>

          <div class="flex justify-end md:col-span-1">
            <button
              type="button"
              class="rounded-md p-2 text-rose-300 hover:bg-rose-500/15 disabled:opacity-40"
              :disabled="isClosed"
              aria-label="Remove allocation row"
              @click="removeRow(row.localId)"
            >
              <i class="zmdi zmdi-delete text-base" />
            </button>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
          <button
            type="button"
            class="fin-btn-secondary px-3.5 py-2 text-xs disabled:opacity-50"
            :disabled="isClosed"
            @click="addRow"
          >
            <i class="zmdi zmdi-plus mr-1" /> Add Allocation Row
          </button>

          <button
            type="button"
            class="fin-btn-primary px-4 py-2 text-xs disabled:opacity-50"
            :disabled="isClosed || saving"
            @click="handleSave"
          >
            {{ saving ? 'Saving...' : 'Save Allocations' }}
          </button>
        </div>
      </div>
    </FinCard>
  </div>
</template>
