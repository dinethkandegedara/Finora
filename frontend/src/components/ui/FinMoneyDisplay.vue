<script setup lang="ts">
import { computed } from 'vue';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import { useUiStore } from '@/stores/ui';
import type { DecimalString } from '@/types/money';

export type MoneyColorMode = 'neutral' | 'auto-sign' | 'income' | 'expense';

interface Props {
  amount: DecimalString;
  currencyCode: string;
  symbol?: string;
  decimalDigits?: number;
  symbolPosition?: 'prefix' | 'suffix';
  colorMode?: MoneyColorMode;
  showPlusSign?: boolean;
  baseEquivalentAmount?: DecimalString | null;
  baseCurrencyCode?: string | null;
}

const props = withDefaults(defineProps<Props>(), {
  symbol: undefined,
  decimalDigits: undefined,
  symbolPosition: 'prefix',
  colorMode: 'neutral',
  showPlusSign: false,
  baseEquivalentAmount: null,
  baseCurrencyCode: null,
});

const uiStore = useUiStore();

const formatted = computed<string>(() =>
  formatDecimalMoney(props.amount, {
    currencyCode: props.currencyCode,
    symbol: props.symbol,
    decimalDigits: props.decimalDigits,
    symbolPosition: props.symbolPosition,
    showPlusSign: props.showPlusSign,
  }),
);

const formattedBase = computed<string | null>(() => {
  if (!props.baseEquivalentAmount || !props.baseCurrencyCode) {
    return null;
  }
  return formatDecimalMoney(props.baseEquivalentAmount, {
    currencyCode: props.baseCurrencyCode,
  });
});

const colorClass = computed<string>(() => {
  if (props.colorMode === 'income') return 'text-[var(--fin-income)]';
  if (props.colorMode === 'expense') return 'text-[var(--fin-expense)]';
  if (props.colorMode === 'auto-sign') {
    const trimmed = props.amount.trim();
    if (trimmed.startsWith('-')) return 'text-[var(--fin-expense)]';
    if (!/^0+(?:\.0+)?$/.test(trimmed)) return 'text-[var(--fin-income)]';
  }
  return 'text-[var(--fin-text-primary)]';
});
</script>

<template>
  <span class="inline-flex flex-col items-end">
    <span
      v-if="uiStore.privacyBlur"
      class="fin-tabular fin-privacy-masked font-medium text-[var(--fin-text-primary)]"
      aria-label="Balance hidden"
    >
      ••••••
    </span>
    <span
      v-else
      class="fin-tabular font-medium"
      :class="colorClass"
    >
      {{ formatted }}
    </span>

    <span
      v-if="formattedBase && !uiStore.privacyBlur"
      class="fin-tabular text-[11px] text-[var(--fin-text-muted)]"
    >
      ≈ {{ formattedBase }}
    </span>
  </span>
</template>
