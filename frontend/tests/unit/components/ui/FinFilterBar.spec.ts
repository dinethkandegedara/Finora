import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FinFilterBar from '@/components/ui/FinFilterBar.vue';

describe('FinFilterBar (P26-05)', () => {
  it('renders compact search row, toggles advanced filters, and emits chip removal / clear', async () => {
    const wrapper = mount(FinFilterBar, {
      props: {
        search: 'Pawn',
        activeCount: 1,
        chips: [{ key: 'category', label: 'Category: Gold Pawn' }],
      },
      slots: {
        advanced: '<div class="adv-panel">Advanced Filters</div>',
      },
    });

    expect(wrapper.find('.adv-panel').exists()).toBe(false);
    const toggleBtn = wrapper.find('[aria-expanded]');
    await toggleBtn.trigger('click');
    expect(wrapper.find('.adv-panel').exists()).toBe(true);

    await wrapper.find('[aria-label="Remove Category: Gold Pawn"]').trigger('click');
    expect(wrapper.emitted('removeChip')?.[0]).toEqual(['category']);

    const clearBtn = wrapper.findAll('button').find((b) => b.text().includes('Clear all'));
    await clearBtn?.trigger('click');
    expect(wrapper.emitted('clear')).toBeTruthy();
  });
});
