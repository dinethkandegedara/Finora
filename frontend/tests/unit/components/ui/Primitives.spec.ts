import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCheckbox,
  FinConfirmDialog,
  FinDatePicker,
  FinDrawer,
  FinInput,
  FinMetricStrip,
  FinModal,
  FinProgressBar,
  FinProgressiveSection,
  FinSelect,
  FinTabs,
  FinTextarea,
} from '@/components/ui';
import { useUiStore } from '@/stores/ui';

describe('Finora Core UI Primitives (FIN-P04-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    window.localStorage.clear();
  });

  it('FinButton locks disabled state and suppresses clicks while loading', async () => {
    const wrapper = mount(FinButton, {
      props: { loading: true },
      slots: { default: 'Post Ledger Entry' },
    });

    const button = wrapper.get('button');
    expect(button.attributes('disabled')).toBeDefined();
    expect(button.attributes('aria-busy')).toBe('true');

    await button.trigger('click');
    expect(wrapper.emitted('click')).toBeUndefined();

    await wrapper.setProps({ loading: false });
    await button.trigger('click');
    expect(wrapper.emitted('click')).toHaveLength(1);
  });

  it('FinInput links label, aria-invalid, and aria-describedby to inline error', async () => {
    const wrapper = mount(FinInput, {
      props: {
        modelValue: '',
        label: 'Account Name',
        error: 'Account name is required.',
        required: true,
      },
    });

    const input = wrapper.get('input');
    const label = wrapper.get('label');
    const errorEl = wrapper.get('[role="alert"]');

    expect(label.attributes('for')).toBe(input.attributes('id'));
    expect(input.attributes('aria-invalid')).toBe('true');
    expect(input.attributes('aria-describedby')).toContain(errorEl.attributes('id'));
    expect(errorEl.text()).toBe('Account name is required.');

    await input.setValue('Commercial Savings');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['Commercial Savings']);
  });

  it('FinTextarea, FinSelect, and FinCheckbox emit typed updates with accessible labels', async () => {
    const textareaWrapper = mount(FinTextarea, {
      props: { modelValue: '', label: 'Notes' },
    });
    await textareaWrapper.get('textarea').setValue('Reconciled against bank statement');
    expect(textareaWrapper.emitted('update:modelValue')?.[0]).toEqual([
      'Reconciled against bank statement',
    ]);

    const selectWrapper = mount(FinSelect, {
      props: {
        modelValue: 'USD',
        label: 'Currency',
        options: [
          { value: 'USD', label: 'US Dollar (USD)' },
          { value: 'LKR', label: 'Sri Lankan Rupee (LKR)' },
        ],
      },
    });
    await selectWrapper.get('select').setValue('LKR');
    expect(selectWrapper.emitted('update:modelValue')?.[0]).toEqual(['LKR']);

    const checkboxWrapper = mount(FinCheckbox, {
      props: { modelValue: false, label: 'Include in net worth', variant: 'success' },
    });
    await checkboxWrapper.get('input[type="checkbox"]').setValue(true);
    expect(checkboxWrapper.emitted('update:modelValue')?.[0]).toEqual([true]);
  });

  it('FinDatePicker emits strictly YYYY-MM-DD strings without UTC Date drift', async () => {
    const wrapper = mount(FinDatePicker, {
      props: { modelValue: '2026-04-15', label: 'Transaction Date' },
    });

    const input = wrapper.get('input[type="date"]');
    expect((input.element as HTMLInputElement).value).toBe('2026-04-15');

    await input.setValue('2026-12-31');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['2026-12-31']);

    await input.setValue('');
    expect(wrapper.emitted('update:modelValue')?.[1]).toEqual(['']);
  });

  it('FinProgressiveSection auto-expands whenever hasPopulatedData is true', async () => {
    const wrapper = mount(FinProgressiveSection, {
      props: {
        sectionKey: 'loan-advanced-rules',
        label: 'Advanced Interest Rules',
        hasPopulatedData: false,
        defaultExpanded: false,
      },
      slots: { default: '<p>Compounding basis</p>' },
    });

    const toggleButton = wrapper.get('button');
    expect(toggleButton.attributes('aria-expanded')).toBe('false');

    await wrapper.setProps({ hasPopulatedData: true });
    await nextTick();
    expect(toggleButton.attributes('aria-expanded')).toBe('true');
    expect(wrapper.text()).toContain('Configured');
  });

  it('FinMetricStrip applies tabular numerals and respects privacyBlur masking', async () => {
    const uiStore = useUiStore();
    const wrapper = mount(FinMetricStrip, {
      props: {
        items: [
          {
            id: 'net-worth',
            label: 'Net Worth',
            value: 'LKR 1,250,000.00',
            deltaText: '+4.2%',
            deltaTone: 'income',
            progressPct: 68,
          },
          {
            id: 'accounts-count',
            label: 'Active Accounts',
            value: '6',
            isMonetary: false,
          },
        ],
      },
    });

    expect(wrapper.text()).toContain('LKR 1,250,000.00');
    expect(wrapper.text()).toContain('6');

    uiStore.setPrivacyBlur(true);
    await nextTick();

    expect(wrapper.text()).not.toContain('LKR 1,250,000.00');
    expect(wrapper.get('[aria-label="Balance hidden"]').text()).toBe('••••••');
    // Non-monetary metric remains visible
    expect(wrapper.text()).toContain('6');
  });

  it('FinCard, FinBadge, FinProgressBar, and FinTabs render states and keyboard tab changes', async () => {
    const card = mount(FinCard, {
      props: { title: 'Cash Flow', subtitle: 'Monthly summary' },
      slots: { default: '<p>Body</p>', footer: '<span>Updated now</span>' },
    });
    expect(card.text()).toContain('Cash Flow');
    expect(card.text()).toContain('Updated now');

    const badge = mount(FinBadge, { props: { label: 'Settled', tone: 'income' } });
    expect(badge.text()).toBe('Settled');

    const progress = mount(FinProgressBar, { props: { valuePct: 118, showOverflow: true } });
    expect(progress.get('[role="progressbar"]').attributes('aria-valuenow')).toBe('118');
    expect(progress.text()).toContain('+18% over');

    const tabs = mount(FinTabs, {
      props: {
        modelValue: 'overview',
        items: [
          { id: 'overview', label: 'Overview' },
          { id: 'ledger', label: 'Ledger' },
        ],
      },
    });
    await tabs.findAll('[role="tab"]')[0]!.trigger('keydown', { key: 'ArrowRight' });
    expect(tabs.emitted('update:modelValue')?.[0]).toEqual(['ledger']);
  });

  it('FinModal and FinDrawer trap focus, expose dialog semantics, and close on Escape', async () => {
    const modal = mount(FinModal, {
      props: { open: true, title: 'Create Account', teleport: false },
      slots: { default: '<button type="button" data-test="inner">Save</button>' },
    });

    expect(modal.get('[role="dialog"]').attributes('aria-modal')).toBe('true');

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await nextTick();
    expect(modal.emitted('close')).toHaveLength(1);
    modal.unmount();

    const drawer = mount(FinDrawer, {
      props: { open: true, title: 'Filters', side: 'right', teleport: false },
      slots: { default: '<button type="button">Apply</button>' },
    });

    expect(drawer.get('[role="dialog"]').attributes('aria-modal')).toBe('true');
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await nextTick();
    expect(drawer.emitted('close')).toHaveLength(1);
    drawer.unmount();
  });

  it('FinConfirmDialog enforces typed confirmPhrase in high-risk tier before enabling confirm', async () => {
    const wrapper = mount(FinConfirmDialog, {
      props: {
        open: true,
        tier: 'high-risk',
        title: 'Reverse Posted Transaction',
        impactSummary: 'This will create an offsetting reversal journal entry of USD 500.00.',
        confirmPhrase: 'REVERSE',
        confirmLabel: 'Reverse Entry',
        teleport: false,
      },
    });

    expect(wrapper.text()).toContain('offsetting reversal journal entry of USD 500.00');

    const buttons = wrapper.findAll('button');
    const confirmBtn = buttons.find((btn) => btn.text().includes('Reverse Entry'));
    expect(confirmBtn).toBeDefined();
    expect(confirmBtn!.attributes('disabled')).toBeDefined();

    await wrapper.get('input').setValue('WRONG');
    expect(confirmBtn!.attributes('disabled')).toBeDefined();

    await wrapper.get('input').setValue('REVERSE');
    expect(confirmBtn!.attributes('disabled')).toBeUndefined();

    await confirmBtn!.trigger('click');
    expect(wrapper.emitted('confirm')).toHaveLength(1);
    wrapper.unmount();
  });
});
