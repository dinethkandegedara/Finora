import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { apiClient } from '@/services/api/client';
import FinEntityDocumentsSection from '@/modules/documents/components/FinEntityDocumentsSection.vue';

vi.mock('@/services/api/client', () => ({
  apiClient: {
    get: vi.fn(),
    post: vi.fn(),
    patch: vi.fn(),
    delete: vi.fn(),
  },
}));

describe('FinEntityDocumentsSection cross-module integration (FIN-P19-S08)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    vi.clearAllMocks();
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } });
  });

  it('mounts with domain-appropriate attachableType and defaultCategory across modules', async () => {
    const cases = [
      { attachableType: 'transaction' as const, defaultCategory: 'receipt' as const },
      { attachableType: 'account_reconciliation' as const, defaultCategory: 'bank_statement' as const },
      { attachableType: 'liability' as const, defaultCategory: 'loan_agreement' as const },
      { attachableType: 'pawn_pledge' as const, defaultCategory: 'gold_pawn_ticket' as const },
      { attachableType: 'asset' as const, defaultCategory: 'insurance_policy' as const },
      { attachableType: 'vehicle_service_record' as const, defaultCategory: 'vehicle_service_invoice' as const },
    ];

    for (const c of cases) {
      const wrapper = mount(FinEntityDocumentsSection, {
        props: {
          attachableType: c.attachableType,
          attachableId: 12,
          defaultCategory: c.defaultCategory,
        },
      });
      await flushPromises();
      expect(apiClient.get).toHaveBeenCalledWith('/v1/attachments', {
        params: { attachable_type: c.attachableType, attachable_id: 12 },
      });
      wrapper.unmount();
    }
  });
});
