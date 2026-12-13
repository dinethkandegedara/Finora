import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import {
  FinDataTable,
  FinEmptyState,
  FinErrorBanner,
  FinSkeleton,
  FinToastStack,
  type DataTableColumn,
} from '@/components/ui';
import { useToastStore } from '@/stores/toast';

const SAMPLE_COLUMNS: DataTableColumn[] = [
  { key: 'date', label: 'Date', sortable: true },
  { key: 'description', label: 'Description', sortable: true },
  { key: 'amount', label: 'Amount', sortable: true, numeric: true },
];

const SAMPLE_ROWS = [
  { id: 'tx-1', date: '2026-12-10', description: 'Salary', amount: '250000.00' },
  { id: 'tx-2', date: '2026-12-11', description: 'Groceries', amount: '-12500.50' },
];

describe('FinDataTable & Feedback Primitives (FIN-P04-S10)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.useFakeTimers();
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('FinDataTable renders tabular numeric cells, emits sort, selection, and page changes', async () => {
    const wrapper = mount(FinDataTable, {
      props: {
        columns: SAMPLE_COLUMNS,
        rows: SAMPLE_ROWS,
        selectable: true,
        selectedIds: [],
        sortBy: 'date',
        sortDir: 'asc',
        pagination: {
          current_page: 2,
          per_page: 20,
          total: 55,
          last_page: 3,
          from: 21,
          to: 40,
        },
      },
    });

    // Right-aligned tabular class on numeric column
    const amountCell = wrapper.findAll('tbody tr')[0]!.findAll('td')[3]!;
    expect(amountCell.classes()).toContain('fin-tabular');
    expect(amountCell.classes()).toContain('text-right');
    expect(amountCell.text()).toBe('250000.00');

    // Toggle sort on already-ascending 'date' -> 'desc'
    await wrapper.findAll('thead th button')[0]!.trigger('click');
    expect(wrapper.emitted('update:sort')?.[0]).toEqual([{ key: 'date', dir: 'desc' }]);

    // Select-all checkbox emits both row IDs
    await wrapper.get('thead input[type="checkbox"]').setValue(true);
    expect(wrapper.emitted('update:selectedIds')?.[0]).toEqual([['tx-1', 'tx-2']]);

    // Pagination Next button emits page 3
    const nextBtn = wrapper.findAll('footer button').find((b) => b.text().includes('Next'));
    expect(nextBtn).toBeDefined();
    await nextBtn!.trigger('click');
    expect(wrapper.emitted('update:page')?.[0]).toEqual([3]);
  });

  it('FinDataTable renders loading skeleton and custom empty slot states', async () => {
    const loadingWrapper = mount(FinDataTable, {
      props: {
        columns: SAMPLE_COLUMNS,
        rows: [],
        loading: true,
      },
    });
    expect(loadingWrapper.find('[aria-busy="true"]').exists()).toBe(true);

    const emptyWrapper = mount(FinDataTable, {
      props: {
        columns: SAMPLE_COLUMNS,
        rows: [],
        loading: false,
      },
      slots: {
        empty: '<div data-test="custom-empty">No transactions match.</div>',
      },
    });
    expect(emptyWrapper.get('[data-test="custom-empty"]').text()).toBe('No transactions match.');
  });

  it('FinSkeleton, FinEmptyState, and FinErrorBanner render accessible feedback', async () => {
    const skeleton = mount(FinSkeleton, { props: { variant: 'metric-strip', count: 4 } });
    expect(skeleton.get('[role="status"]').attributes('aria-busy')).toBe('true');

    const empty = mount(FinEmptyState, {
      props: {
        variant: 'first-time',
        title: 'No accounts yet',
        description: 'Add your first cash or bank account to start tracking.',
      },
      slots: { actions: '<button type="button">Add Account</button>' },
    });
    expect(empty.text()).toContain('No accounts yet');
    expect(empty.text()).toContain('Add Account');

    const banner = mount(FinErrorBanner, {
      props: {
        message: 'Could not load ledger entries.',
        requestId: 'req-err-991',
        retryable: true,
      },
    });
    expect(banner.get('[role="alert"]').text()).toContain('req-err-991');
    await banner.get('button').trigger('click');
    expect(banner.emitted('retry')).toHaveLength(1);
  });

  it('useToastStore and FinToastStack auto-dismiss and pause on hover', async () => {
    const toastStore = useToastStore();
    const wrapper = mount(FinToastStack);

    const id = toastStore.push({
      tone: 'success',
      title: 'Saved',
      message: 'Account created successfully.',
      durationMs: 3000,
    });
    await nextTick();

    expect(wrapper.text()).toContain('Account created successfully.');

    // Hover pauses timer
    await wrapper.get('article').trigger('mouseenter');
    vi.advanceTimersByTime(5000);
    await nextTick();
    expect(toastStore.items.some((t) => t.id === id)).toBe(true);

    // Mouseleave resumes timer and dismisses after 3000ms
    await wrapper.get('article').trigger('mouseleave');
    vi.advanceTimersByTime(3000);
    await nextTick();
    expect(toastStore.items).toHaveLength(0);
  });
});
