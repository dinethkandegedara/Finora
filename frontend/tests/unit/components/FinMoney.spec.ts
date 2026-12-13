import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { FinMoneyDisplay, FinMoneyInput } from '@/components/ui';
import { formatDecimalMoney, sanitizeMoneyInput } from '@/composables/useMoneyFormatter';
import LedgerEntryInspectorDrawer from '@/modules/ledger/components/LedgerEntryInspectorDrawer.vue';
import { useUiStore } from '@/stores/ui';

describe('Finora Money UI Primitives & Ledger Inspector (FIN-P06-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
  });

  it('sanitizes pasted currency strings, enforces JPY 0-decimals, and blocks scientific notation', async () => {
    expect(sanitizeMoneyInput('$12,345.67', 2)).toBe('12345.67');
    expect(sanitizeMoneyInput('LKR 99,000.558', 2)).toBe('99000.55');
    expect(sanitizeMoneyInput('1500.75', 0)).toBe('1500');
    expect(sanitizeMoneyInput('1e5', 2)).toBe('1');

    const jpyInput = mount(FinMoneyInput, {
      props: { modelValue: '', currencyCode: 'JPY', label: 'Amount' },
    });
    await jpyInput.get('input').setValue('2500.99');
    expect(jpyInput.emitted('update:modelValue')?.[0]).toEqual(['2500']);
  });

  it('formats large 14-digit DecimalStrings without precision loss and respects Privacy Blur', async () => {
    expect(formatDecimalMoney('99999999999999.99', { currencyCode: 'LKR', symbol: 'Rs' })).toBe(
      'Rs 99,999,999,999,999.99',
    );
    expect(formatDecimalMoney('30.7550', { currencyCode: 'KWD' })).toBe('KWD 30.755');

    const uiStore = useUiStore();
    const wrapper = mount(FinMoneyDisplay, {
      props: {
        amount: '12500.5000',
        currencyCode: 'USD',
        symbol: '$',
        colorMode: 'income',
      },
    });
    expect(wrapper.text()).toContain('$ 12,500.50');

    uiStore.setPrivacyBlur(true);
    await nextTick();
    expect(wrapper.text()).not.toContain('12,500.50');
    expect(wrapper.get('[aria-label="Balance hidden"]').text()).toBe('••••••');
  });

  it('LedgerEntryInspectorDrawer renders balanced DR === CR totals', () => {
    const wrapper = mount(LedgerEntryInspectorDrawer, {
      props: {
        open: true,
        baseCurrencyCode: 'LKR',
        teleport: false,
        preloadedEntry: {
          id: 1,
          entry_number: 'JE-202612-000001',
          entry_date: '2026-12-14',
          description: 'Groceries',
          source_type: 'transaction',
          source_id: 10,
          status: 'posted',
          reversal_of_entry_id: null,
          reversed_by_entry_id: null,
          posted_at: '2026-12-14T00:00:00Z',
          lines: [
            {
              id: 1,
              line_order: 1,
              ledger_account_id: 2,
              ledger_account: { id: 2, code: 'EX-FOOD', name: 'Groceries', account_type: 'expense' },
              currency_code: 'LKR',
              debit_native_amount: '5000.0000',
              credit_native_amount: '0.0000',
              fx_rate_to_base: '1.0000000000',
              debit_base_amount: '5000.0000',
              credit_base_amount: '0.0000',
              memo: null,
            },
            {
              id: 2,
              line_order: 2,
              ledger_account_id: 1,
              ledger_account: { id: 1, code: 'AS-BANK', name: 'Bank', account_type: 'asset' },
              currency_code: 'LKR',
              debit_native_amount: '0.0000',
              credit_native_amount: '5000.0000',
              fx_rate_to_base: '1.0000000000',
              debit_base_amount: '0.0000',
              credit_base_amount: '5000.0000',
              memo: null,
            },
          ],
          totals: {
            debit_base: '5000.0000',
            credit_base: '5000.0000',
          },
        },
      },
    });

    expect(wrapper.text()).toContain('JE-202612-000001');
    expect(wrapper.text()).toContain('Balanced Totals (DR = CR)');
    expect(wrapper.text()).toContain('LKR 5,000.00');
  });
});
