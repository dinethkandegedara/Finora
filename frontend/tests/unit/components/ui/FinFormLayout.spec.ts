import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import FinFormActions from '@/components/ui/FinFormActions.vue';
import FinFormField from '@/components/ui/FinFormField.vue';
import FinFormGrid from '@/components/ui/FinFormGrid.vue';

describe('FinFormGrid, FinFormField & FinFormActions (P26-02)', () => {
  it('renders responsive FinFormGrid with items-end baseline alignment', () => {
    const wrapper = mount(FinFormGrid, {
      props: { cols: 3 },
      slots: { default: '<div class="child">Field</div>' },
    });
    expect(wrapper.classes()).toContain('items-end');
    expect(wrapper.classes()).toContain('lg:grid-cols-3');
  });

  it('renders FinFormField with label, required asterisk, help slot, and alert error', () => {
    const wrapper = mount(FinFormField, {
      props: {
        label: 'Annual Interest Rate',
        required: true,
        error: 'Rate must be positive',
        layout: 'horizontal',
      },
      slots: {
        default: '<input type="text" />',
        help: '<span class="tip">?</span>',
      },
    });
    expect(wrapper.text()).toContain('Annual Interest Rate');
    expect(wrapper.find('[role="alert"]').text()).toBe('Rate must be positive');
    expect(wrapper.find('.tip').exists()).toBe(true);
  });

  it('renders FinFormActions with standardized footer alignment', () => {
    const wrapper = mount(FinFormActions, {
      slots: { default: '<button>Cancel</button><button>Save</button>' },
    });
    expect(wrapper.classes()).toContain('sm:justify-end');
  });
});
