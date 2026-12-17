import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type {
  AttachableEntityType,
  DocumentSearchFilters,
  DocumentStorageUsage,
  FinancialDocumentItem,
} from '@/types/documents';

export const useDocumentsStore = defineStore('documents', () => {
  const documents = ref<FinancialDocumentItem[]>([]);
  const expiringDocuments = ref<FinancialDocumentItem[]>([]);
  const storageUsage = ref<DocumentStorageUsage>({
    used_bytes: 0,
    quota_bytes: 500 * 1024 * 1024,
    usage_percent: 0,
    document_count: 0,
  });
  const pagination = ref({ current_page: 1, last_page: 1, per_page: 20, total: 0 });
  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchDocuments(filters: DocumentSearchFilters = {}): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const params: Record<string, string | number> = {};
      if (filters.search) params.search = filters.search;
      if (filters.document_category) params.document_category = filters.document_category;
      if (filters.expiration_status) params.expiration_status = filters.expiration_status;
      if (filters.unattached_only) params.unattached_only = 1;
      if (filters.page) params.page = filters.page;

      const res = await apiClient.get<{
        data: FinancialDocumentItem[];
        meta?: { current_page: number; last_page: number; per_page: number; total: number };
      }>('/v1/documents', { params });

      documents.value = res.data.data ?? [];
      if (res.data.meta) {
        pagination.value = res.data.meta;
      }
    } catch {
      error.value = 'Unable to load financial documents.';
    } finally {
      loading.value = false;
    }
  }

  async function fetchExpiring(days = 30): Promise<void> {
    try {
      const res = await apiClient.get<{ data: FinancialDocumentItem[] }>('/v1/documents/expiring', {
        params: { days },
      });
      expiringDocuments.value = res.data.data ?? [];
    } catch {
      // Non-fatal sidebar/metric call
    }
  }

  async function fetchStorageUsage(): Promise<void> {
    try {
      const res = await apiClient.get<{ data: DocumentStorageUsage }>('/v1/documents/storage-usage');
      if (res.data.data) {
        storageUsage.value = res.data.data;
      }
    } catch {
      // Non-fatal metric call
    }
  }

  async function uploadDocument(
    formData: FormData,
    onProgress?: (percent: number) => void,
  ): Promise<{ document: FinancialDocumentItem; duplicateOfId: number | null }> {
    const res = await apiClient.post<{
      data: FinancialDocumentItem;
      meta?: { duplicate_of_document_id: number | null };
    }>('/v1/documents', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      onUploadProgress(evt: { loaded: number; total?: number }) {
        if (onProgress && evt.total) {
          onProgress(Math.round((evt.loaded / evt.total) * 100));
        }
      },
    });

    await Promise.all([fetchStorageUsage(), fetchExpiring()]);

    return {
      document: res.data.data,
      duplicateOfId: res.data.meta?.duplicate_of_document_id ?? null,
    };
  }

  async function updateDocument(
    id: number,
    payload: Partial<Pick<FinancialDocumentItem, 'title' | 'document_category' | 'document_date' | 'expires_at' | 'reference_number' | 'notes' | 'is_archived'>>,
  ): Promise<FinancialDocumentItem> {
    const res = await apiClient.patch<{ data: FinancialDocumentItem }>(`/v1/documents/${id}`, payload);
    const updated = res.data.data;
    const idx = documents.value.findIndex((d) => d.id === id);
    if (idx !== -1) {
      documents.value[idx] = updated;
    }
    await fetchExpiring();
    return updated;
  }

  async function deleteDocument(id: number): Promise<void> {
    await apiClient.delete(`/v1/documents/${id}`);
    documents.value = documents.value.filter((d) => d.id !== id);
    await Promise.all([fetchStorageUsage(), fetchExpiring()]);
  }

  async function attachDocument(
    documentId: number,
    attachableType: AttachableEntityType,
    attachableId: number,
  ): Promise<void> {
    await apiClient.post(`/v1/documents/${documentId}/attachments`, {
      attachable_type: attachableType,
      attachable_id: attachableId,
    });
  }

  async function detachDocument(
    documentId: number,
    attachableType: AttachableEntityType,
    attachableId: number,
  ): Promise<void> {
    await apiClient.delete(`/v1/documents/${documentId}/attachments`, {
      data: {
        attachable_type: attachableType,
        attachable_id: attachableId,
      },
    });
  }

  async function listAttachments(
    attachableType: AttachableEntityType,
    attachableId: number,
  ): Promise<FinancialDocumentItem[]> {
    const res = await apiClient.get<{ data: FinancialDocumentItem[] }>('/v1/attachments', {
      params: { attachable_type: attachableType, attachable_id: attachableId },
    });
    return res.data.data ?? [];
  }

  async function downloadDocument(doc: FinancialDocumentItem): Promise<void> {
    const res = await apiClient.get(`/v1/documents/${doc.id}/download`, {
      responseType: 'blob',
    });
    const url = URL.createObjectURL(new Blob([res.data], { type: doc.detected_mime_type }));
    const link = document.createElement('a');
    link.href = url;
    link.download = doc.original_filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
  }

  async function fetchPreviewBlob(doc: FinancialDocumentItem): Promise<string> {
    const res = await apiClient.get(`/v1/documents/${doc.id}/preview`, {
      responseType: 'blob',
    });
    return URL.createObjectURL(new Blob([res.data], { type: doc.detected_mime_type }));
  }

  return {
    documents,
    expiringDocuments,
    storageUsage,
    pagination,
    loading,
    error,
    fetchDocuments,
    fetchExpiring,
    fetchStorageUsage,
    uploadDocument,
    updateDocument,
    deleteDocument,
    attachDocument,
    detachDocument,
    listAttachments,
    downloadDocument,
    fetchPreviewBlob,
  };
});
