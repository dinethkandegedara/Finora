import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import FinAttachmentList from '@/modules/documents/components/FinAttachmentList.vue';
import FinDocumentUploader from '@/modules/documents/components/FinDocumentUploader.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('FinDocumentUploader & FinAttachmentList (FIN-P19-S07)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
  });

  it('renders FinDocumentUploader with Vault link tab when attachable props are provided', () => {
    const wrapper = mount(FinDocumentUploader, {
      props: {
        attachableType: 'pawn_pledge',
        attachableId: 5,
        defaultCategory: 'gold_pawn_ticket',
      },
    });
    expect(wrapper.text()).toContain('Upload New File');
    expect(wrapper.text()).toContain('Attach from Vault');
  });

  it('lists attached documents in FinAttachmentList', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({
      data: {
        data: [
          {
            id: 77,
            public_uuid: 'u-77',
            title: 'Pawn Ticket Copy',
            document_category: 'gold_pawn_ticket',
            original_filename: 'ticket.pdf',
            detected_mime_type: 'application/pdf',
            file_size_bytes: 51200,
            sha256_checksum: 'def',
            document_date: '2026-12-01',
            expires_at: '2026-12-30',
            reference_number: null,
            notes: null,
            is_archived: false,
            created_at: '2026-12-01T00:00:00Z',
          },
        ],
      },
    });

    const wrapper = mount(FinAttachmentList, {
      props: {
        attachableType: 'pawn_pledge',
        attachableId: 5,
      },
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Pawn Ticket Copy');
    expect(wrapper.text()).toContain('ticket.pdf');
    expect(wrapper.text()).toContain('Detach');
  });
});
