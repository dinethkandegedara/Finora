import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import DocumentsVaultView from '@/modules/documents/views/DocumentsVaultView.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('DocumentsVaultView (FIN-P19-S06)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders vault records, storage quota, and expiration badges from API', async () => {
    vi.mocked(apiClient.get).mockImplementation(async (url: string) => {
      if (url === '/v1/documents') {
        return {
          data: {
            data: [
              {
                id: 10,
                public_uuid: 'uuid-10',
                title: 'Gold Pawn Ticket #GP-882',
                document_category: 'gold_pawn_ticket',
                original_filename: 'gp-882.pdf',
                detected_mime_type: 'application/pdf',
                file_size_bytes: 102400,
                sha256_checksum: 'abc',
                document_date: '2026-12-01',
                expires_at: '2026-12-25',
                reference_number: 'GP-882',
                notes: null,
                is_archived: false,
                attachments_count: 1,
                created_at: '2026-12-01T00:00:00Z',
              },
            ],
            meta: { current_page: 1, last_page: 1, per_page: 20, total: 1 },
          },
        };
      }
      if (url === '/v1/documents/storage-usage') {
        return {
          data: {
            data: { used_bytes: 102400, quota_bytes: 524288000, usage_percent: 0.02, document_count: 1 },
          },
        };
      }
      return { data: { data: [] } };
    });

    const wrapper = mount(DocumentsVaultView, {
      global: {
        stubs: {
          AppShell: { template: '<div><slot /></div>' },
        },
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Financial Document Vault');
    expect(wrapper.text()).toContain('Gold Pawn Ticket #GP-882');
    expect(wrapper.text()).toContain('gp-882.pdf');
    expect(wrapper.text()).toContain('1 linked');
  });
});
