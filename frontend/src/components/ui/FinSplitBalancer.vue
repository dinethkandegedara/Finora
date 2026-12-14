<script setup lang="ts">
import { computed } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCategorySelect from '@/components/ui/FinCategorySelect.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import FinTagInput from '@/components/ui/FinTagInput.vue';
import { defaultDecimalDigitsFor, formatDecimalMoney } from '@/composables/useMoneyFormatter';
import type { CategoryDomainType } from '@/types/categories';
import type { DecimalString } from '@/types/money';

export interface SplitRowDraft {
  category_id: number | null;
  amount: DecimalString;
  memo: string;
  tag_ids: number[];
}

interface Props {
  modelValue: SplitRowDraft[];
  targetAmount: DecimalString;
  currencyCode: string;
  domainType: CategoryDomainType;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  (e: 'update:modelValue', value: SplitRowDraft[]): void;
}>();

const scale = computed<number>(() => defaultDecimalDigitsFor(props.currencyCode));

function toMinorUnits(raw: string, digits: number): bigint {
  const clean = raw.trim();
  if (!clean || !/^-?\d+(\.\d+)?$/.test(clean)) return 0n;
  const neg = clean.startsWith('-');
  const unsigned = clean.replace(/^[+-]/, '');
  const [intPart = '0', fracPart = ''] = unsigned.split('.');
  const paddedFrac = fracPart.padEnd(digits, '0').slice(0, digits);
  const val = BigInt(intPart + paddedFrac);
  return neg ? -val : val;
}

function fromMinorUnits(units: bigint, digits: number): string {
  const neg = units < 0n;
  const abs = neg ? -units : units;
  if (digits === 0) {
    return `${neg ? '-' : ''}${abs.toString()}`;
  }
  const str = abs.toString().padStart(digits + 1, '0');
  const intPart = str.slice(0, -digits);
  const fracPart = str.slice(-digits);
  return `${neg ? '-' : ''}${intPart}.${fracPart}`;
}

const targetUnits = computed<bigint>(() => toMinorUnits(props.targetAmount, scale.value));

const allocatedUnits = computed<bigint>(() =>
  props.modelValue.reduce((sum, row) => sum + toMinorUnits(row.amount, scale.value), 0n),
);

const remainingUnits = computed<bigint>(() => targetUnits.value - allocatedUnits.value);
const remainingFormatted = computed<string>(() => fromMinorUnits(remainingUnits.value, scale.value));
const isBalanced = computed<boolean>(
  () => targetUnits.value > 0n && remainingUnits.value === 0n && props.modelValue.length >= 2,
);

function updateRow(index: number, patch: Partial<SplitRowDraft>): void {
  const next = props.modelValue.map((r, i) => (i === index ? { ...r, ...patch } : r));
  emit('update:modelValue', next);
}

function addRow(): void {
  emit('update:modelValue', [
    ...props.modelValue,
    { category_id: null, amount: '', memo: '', tag_ids: [] },
  ]);
}

function removeRow(index: number): void {
  if (props.modelValue.length <= 2) return;
  emit(
    'update:modelValue',
    props.modelValue.filter((_, i) => i !== index),
  );
}

function assignRemainingTo(index: number): void {
  const current = toMinorUnits(props.modelValue[index]?.amount ?? '0', scale.value);
  const nextUnits = current + remainingUnits.value;
  if (nextUnits <= 0n) return;
  updateRow(index, { amount: fromMinorUnits(nextUnits, scale.value) });
}
</script>

<template>
  <div class="space-y-3 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-3.5">
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
      <div class="flex flex-wrap items-center gap-3">
        <span>
          Target:
          <strong class="fin-tabular text-[var(--fin-text-primary)]">
            {{ formatDecimalMoney(targetAmount || '0', { currencyCode }) }}
          </strong>
        </span>
        <span>
          Allocated:
          <strong class="fin-tabular text-[var(--fin-text-primary)]">
            {{ formatDecimalMoney(fromMinorUnits(allocatedUnits, scale), { currencyCode }) }}
          </strong>
        </span>
        <span>
          Remaining:
          <strong
            class="fin-tabular"
            :class="remainingUnits === 0n ? 'text-emerald-400' : 'text-amber-300'"
          >
            {{ formatDecimalMoney(remainingFormatted, { currencyCode }) }}
          </strong>
        </span>
      </div>

      <FinBadge
        :label="isBalanced ? 'Balanced' : 'Unbalanced'"
        :tone="isBalanced ? 'income' : 'warning'"
      />
    </div>

    <div
      v-for="(row, idx) in modelValue"
      :key="idx"
      class="space-y-2 rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-3"
    >
      <div class="grid gap-2 sm:grid-cols-12">
        <div class="sm:col-span-6">
          <FinCategorySelect
            :model-value="row.category_id"
            :domain-type="domainType"
            :label="`Split #${idx + 1} Category`"
            @update:model-value="updateRow(idx, { category_id: $event })"
          />
        </div>
        <div class="sm:col-span-4">
          <FinMoneyInput
            :model-value="row.amount"
            label="Amount"
            :currency-code="currencyCode"
            @update:model-value="updateRow(idx, { amount: $event })"
          />
        </div>
        <div class="flex items-end justify-end gap-1 sm:col-span-2">
          <FinButton
            v-if="remainingUnits > 0n"
            variant="ghost"
            size="sm"
            type="button"
            title="Assign remaining balance to this split"
            @click="assignRemainingTo(idx)"
          >
            +Rem
          </FinButton>
          <FinButton
            variant="ghost"
            size="sm"
            type="button"
            :disabled="modelValue.length <= 2"
            aria-label="Remove split line"
            @click="removeRow(idx)"
          >
            &times;
          </FinButton>
        </div>
      </div>

      <div class="grid gap-2 sm:grid-cols-2">
        <FinInput
          :model-value="row.memo"
          placeholder="Split memo (optional)"
          @update:model-value="updateRow(idx, { memo: $event })"
        />
        <FinTagInput
          :model-value="row.tag_ids"
          label=""
          placeholder="Split tags…"
          @update:model-value="updateRow(idx, { tag_ids: $event })"
        />
      </div>
    </div>

    <FinButton
      variant="ghost"
      size="sm"
      type="button"
      @click="addRow"
    >
      + Add Split Line
    </FinButton>
  </div>
</template>
