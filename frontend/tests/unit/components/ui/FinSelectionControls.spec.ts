import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FinRadioGroup from '@/components/ui/FinRadioGroup.vue';
import FinToggle from '@/components/ui/FinToggle.vue';

describe('FinToggle & FinRadioGroup (P26-04)', () => {
  it('toggles FinToggle with role=switch and aria-checked', async () => {
    const wrapper = mount(FinToggle, {
      props: { modelValue: false, label: 'Enable Email Alerts' },
    });
    const btn = wrapper.find('[role="switch"]');
    expect(btn.attributes('aria-checked')).toBe('false');
    await btn.trigger('click');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([true]);
  });

  it('selects options in FinRadioGroup cleanly', async () => {
    const wrapper = mount(FinRadioGroup, {
      props: {
        modelValue: 'monthly',
        label: 'Cadence',
        options: [
          { value: 'weekly', label: 'Weekly' },
          { value: 'monthly', label: 'Monthly' },
        ],
      },
    });
    const radios = wrapper.findAll('input[type="radio"]');
    expect(radios).toHaveLength(2);
    await radios[0]!.trigger('change');
    expect(wrapper.emitted('update:modelValue')?.[0]).toEqual(['weekly']);
  });
});
