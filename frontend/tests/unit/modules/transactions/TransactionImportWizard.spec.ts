import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import TransactionImportWizardView from '@/modules/transactions/views/TransactionImportWizardView.vue';
import { apiClient } from '@/services/api/client';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
  withIdempotencyKey: vi.fn((cfg = {}) => cfg),
  registerUnauthorizedHandler: vi.fn(),
}));

const mockedGet = vi.mocked(apiClient.get);
const mockedPost = vi.mocked(apiClient.post);

function makeRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/transactions', name: 'transactions.index', component: { template: '<div />' } },
      { path: '/transactions/import', name: 'transactions.import', component: TransactionImportWizardView },
      { path: '/', name: 'home', component: { template: '<div />' } },
      { path: '/accounts', name: 'accounts.index', component: { template: '<div />' } },
      { path: '/categories', name: 'categories.index', component: { template: '<div />' } },
      { path: '/settings/profile', name: 'settings.profile', component: { template: '<div />' } },
    ],
  });
}

describe('TransactionImportWizardView (FIN-P09-S12)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();

    mockedGet.mockImplementation((url: string) => {
      if (url === '/financial-accounts') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 1,
                ledger_account_id: 11,
                name: 'Main Checking',
                account_type: 'bank',
                ledger_account_type: 'asset',
                currency_code: 'USD',
                institution_name: null,
                account_number_masked: null,
                opening_balance: '1000.0000',
                opening_balance_date: '2026-12-01',
                current_balance: '1000.0000',
                include_in_net_worth: true,
                include_in_budget_pool: true,
                is_liquid: true,
                is_archived: false,
                archived_at: null,
                has_ledger_entries: true,
                metadata: null,
                metrics: {},
                color_token: null,
                icon_key: null,
                sort_order: 0,
                created_at: '2026-12-01T00:00:00Z',
                updated_at: '2026-12-01T00:00:00Z',
              },
            ],
          },
        });
      }
      if (url === '/imports/transactions') {
        return Promise.resolve({
          data: {
            success: true,
            data: [
              {
                id: 7,
                financial_account_id: 1,
                financial_account_name: 'Main Checking',
                original_filename: 'nov-statement.csv',
                status: 'completed',
                total_rows: 10,
                valid_rows: 10,
                duplicate_rows: 0,
                error_rows: 0,
                imported_rows: 10,
                created_at: '2026-12-10T10:00:00Z',
              },
            ],
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: [] } });
    });
  });

  it('walks through upload, column mapping, dry-run preview with duplicate opt-in, and commit', async () => {
    mockedPost.mockImplementation((url: string) => {
      if (url === '/imports/transactions/upload') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              batch: {
                id: 12,
                financial_account_id: 1,
                financial_account_name: 'Main Checking',
                original_filename: 'dec-bank.csv',
                status: 'uploaded',
                total_rows: 3,
                valid_rows: 0,
                duplicate_rows: 0,
                error_rows: 0,
                imported_rows: 0,
                created_at: '2026-12-14T10:00:00Z',
              },
              headers: ['Date', 'Description', 'Amount'],
              sample_rows: [{ Date: '2026-12-14', Description: 'Coffee', Amount: '-5.50' }],
              delimiter: ',',
            },
          },
        });
      }
      if (url === '/imports/transactions/12/preview') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              batch: {
                id: 12,
                financial_account_id: 1,
                financial_account_name: 'Main Checking',
                original_filename: 'dec-bank.csv',
                status: 'previewed',
                total_rows: 3,
                valid_rows: 1,
                duplicate_rows: 1,
                error_rows: 1,
                imported_rows: 0,
                created_at: '2026-12-14T10:00:00Z',
              },
              rows: [
                {
                  id: 101,
                  row_number: 2,
                  raw_data: { Date: '2026-12-14', Description: 'Coffee', Amount: '-5.50' },
                  normalized: {
                    transaction_date: '2026-12-14',
                    transaction_type: 'expense',
                    amount: '5.5000',
                    description: 'Coffee',
                    payee: null,
                    reference_number: null,
                    suggested_category_id: null,
                    suggested_tag_ids: [],
                  },
                  status: 'valid',
                  errors: [],
                  matched_transaction_id: null,
                },
                {
                  id: 102,
                  row_number: 3,
                  raw_data: { Date: '2026-12-14', Description: 'Duplicate Tea', Amount: '-3.00' },
                  normalized: {
                    transaction_date: '2026-12-14',
                    transaction_type: 'expense',
                    amount: '3.0000',
                    description: 'Duplicate Tea',
                    payee: null,
                    reference_number: null,
                    suggested_category_id: null,
                    suggested_tag_ids: [],
                  },
                  status: 'duplicate',
                  errors: [],
                  matched_transaction_id: 50,
                },
                {
                  id: 103,
                  row_number: 4,
                  raw_data: { Date: 'bad-date', Description: 'Broken Row', Amount: 'abc' },
                  normalized: null,
                  status: 'error',
                  errors: ['Invalid date format'],
                  matched_transaction_id: null,
                },
              ],
            },
          },
        });
      }
      if (url === '/imports/transactions/12/commit') {
        return Promise.resolve({
          data: {
            success: true,
            data: {
              queued: false,
              batch: {
                id: 12,
                financial_account_id: 1,
                financial_account_name: 'Main Checking',
                original_filename: 'dec-bank.csv',
                status: 'completed',
                total_rows: 3,
                valid_rows: 1,
                duplicate_rows: 1,
                error_rows: 1,
                imported_rows: 1,
                created_at: '2026-12-14T10:00:00Z',
              },
            },
          },
        });
      }
      return Promise.resolve({ data: { success: true, data: {} } });
    });

    const router = makeRouter();
    await router.push('/transactions/import');
    await router.isReady();

    const wrapper = mount(TransactionImportWizardView, {
      global: {
        plugins: [router],
        stubs: { teleport: true },
      },
    });
    await flushPromises();

    // Attach CSV file
    const file = new File(['Date,Description,Amount\n2026-12-14,Coffee,-5.50'], 'dec-bank.csv', {
      type: 'text/csv',
    });
    const fileInput = wrapper.find('[data-testid="csv-file-input"]');
    Object.defineProperty(fileInput.element, 'files', { value: [file] });
    await fileInput.trigger('change');

    // Step 1 -> Step 2
    await wrapper.find('[data-testid="upload-csv-btn"]').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Step 2 — Map CSV Columns');
    expect(wrapper.text()).toContain('dec-bank.csv');

    // Step 2 -> Step 3
    await wrapper.find('[data-testid="run-preview-btn"]').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Step 3 — Dry-Run Preview');
    expect(wrapper.text()).toContain('Coffee');
    expect(wrapper.find('[data-testid="download-errors-btn"]').exists()).toBe(true);

    // Step 3 -> Step 4
    await wrapper.find('[data-testid="commit-import-btn"]').trigger('click');
    await flushPromises();
    expect(wrapper.text()).toContain('Step 4 — Import Summary');
    expect(wrapper.text()).toContain('transactions posted');
  });

  it('triggers rollback confirmation dialog and calls rollback endpoint for a completed past batch', async () => {
    mockedPost.mockResolvedValue({
      data: {
        success: true,
        data: {
          id: 7,
          financial_account_id: 1,
          financial_account_name: 'Main Checking',
          original_filename: 'nov-statement.csv',
          status: 'rolled_back',
          total_rows: 10,
          valid_rows: 10,
          duplicate_rows: 0,
          error_rows: 0,
          imported_rows: 10,
          created_at: '2026-12-10T10:00:00Z',
        },
      },
    });

    const router = makeRouter();
    await router.push('/transactions/import');
    await router.isReady();

    const wrapper = mount(TransactionImportWizardView, {
      global: {
        plugins: [router],
        stubs: { teleport: true },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('nov-statement.csv');
    await wrapper.find('[data-testid="rollback-batch-7"]').trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Rollback Import Batch');
    const confirmBtn = wrapper.findAll('button').find((b) => b.text().trim() === 'Rollback Batch');
    expect(confirmBtn).toBeTruthy();
    await confirmBtn!.trigger('click');
    await flushPromises();

    expect(mockedPost).toHaveBeenCalledWith('/imports/transactions/7/rollback');
  });
});
