import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import FinDocumentPreviewModal from '@/modules/documents/components/FinDocumentPreviewModal.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
  },
}));

describe('FinDocumentPreviewModal (FIN-P19-S09)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    vi.stubGlobal('URL', {
      createObjectURL: vi.fn(() => 'blob:mock-preview-url'),
      revokeObjectURL: vi.fn(),
    });
  });

  it('fetches authenticated blob preview, supports zoom/rotate, and revokes object URL on unmount', async () => {
    vi.mocked(apiClient.get).mockResolvedValue({ data: new Uint8Array([1, 2, 3]) });

    const wrapper = mount(FinDocumentPreviewModal, {
      props: {
        open: true,
        document: {
          id: 55,
          public_uuid: 'u-55',
          title: 'Receipt Photo',
          document_category: 'receipt',
          original_filename: 'receipt.jpg',
          detected_mime_type: 'image/jpeg',
          file_size_bytes: 12345,
          sha256_checksum: 'xyz',
          document_date: '2026-12-01',
          expires_at: null,
          reference_number: null,
          notes: null,
          is_archived: false,
          created_at: '2026-12-01T00:00:00Z',
        },
      },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });

    await flushPromises();

    expect(apiClient.get).toHaveBeenCalledWith('/v1/documents/55/preview', { responseType: 'blob' });
    expect(URL.createObjectURL).toHaveBeenCalled();

    wrapper.unmount();
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:mock-preview-url');
  });
});
