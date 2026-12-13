import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  CategoryDomainType,
  CategoryNode,
  CategorySummaryResponse,
  CreateCategoryPayload,
  UpdateCategoryPayload,
} from '@/types/categories';

export const useCategoriesStore = defineStore('categories', () => {
  const treeByDomain = ref<Record<CategoryDomainType, CategoryNode[]>>({
    expense: [],
    income: [],
    asset: [],
    liability: [],
  });
  const flatCategories = ref<CategoryNode[]>([]);
  const summaryByDomain = ref<Partial<Record<CategoryDomainType, CategorySummaryResponse>>>({});
  const loading = ref<boolean>(false);
  const error = ref<string | null>(null);
  const includeArchived = ref<boolean>(false);

  async function fetchTree(
    domain: CategoryDomainType,
    showArchived?: boolean,
  ): Promise<CategoryNode[]> {
    if (typeof showArchived === 'boolean') {
      includeArchived.value = showArchived;
    }

    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<CategoryNode[]>>('/categories', {
        params: {
          domain_type: domain,
          view: 'tree',
          include_archived: includeArchived.value ? 1 : 0,
        },
      });
      treeByDomain.value[domain] = res.data.data;
      return res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load categories.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchAllFlat(includeArchivedFlag = false): Promise<CategoryNode[]> {
    const res = await apiClient.get<ApiSuccessResponse<CategoryNode[]>>('/categories', {
      params: {
        view: 'flat',
        include_archived: includeArchivedFlag ? 1 : 0,
      },
    });
    flatCategories.value = res.data.data;
    return res.data.data;
  }

  async function fetchSummary(
    domain: CategoryDomainType,
    dateFrom: string,
    dateTo: string,
  ): Promise<CategorySummaryResponse> {
    const res = await apiClient.get<ApiSuccessResponse<CategorySummaryResponse>>(
      '/categories/summary',
      {
        params: {
          domain_type: domain,
          date_from: dateFrom,
          date_to: dateTo,
        },
      },
    );
    summaryByDomain.value[domain] = res.data.data;
    return res.data.data;
  }

  async function createCategory(payload: CreateCategoryPayload): Promise<CategoryNode> {
    const res = await apiClient.post<ApiSuccessResponse<CategoryNode>>('/categories', payload);
    await fetchTree(payload.domain_type);
    return res.data.data;
  }

  async function updateCategory(
    id: number,
    domain: CategoryDomainType,
    payload: UpdateCategoryPayload,
  ): Promise<CategoryNode> {
    const res = await apiClient.patch<ApiSuccessResponse<CategoryNode>>(
      `/categories/${id}`,
      payload,
    );
    await fetchTree(domain);
    return res.data.data;
  }

  async function archiveCategory(
    id: number,
    domain: CategoryDomainType,
    cascadeChildren = false,
  ): Promise<void> {
    await apiClient.post(`/categories/${id}/archive`, { cascade_children: cascadeChildren });
    await fetchTree(domain);
  }

  async function unarchiveCategory(id: number, domain: CategoryDomainType): Promise<void> {
    await apiClient.post(`/categories/${id}/unarchive`);
    await fetchTree(domain);
  }

  async function mergeCategory(
    sourceId: number,
    targetId: number,
    domain: CategoryDomainType,
  ): Promise<void> {
    await apiClient.post(`/categories/${sourceId}/merge`, { target_category_id: targetId });
    await fetchTree(domain);
  }

  function reset(): void {
    treeByDomain.value = { expense: [], income: [], asset: [], liability: [] };
    flatCategories.value = [];
    summaryByDomain.value = {};
    loading.value = false;
    error.value = null;
    includeArchived.value = false;
  }

  return {
    treeByDomain,
    flatCategories,
    summaryByDomain,
    loading,
    error,
    includeArchived,
    fetchTree,
    fetchAllFlat,
    fetchSummary,
    createCategory,
    updateCategory,
    archiveCategory,
    unarchiveCategory,
    mergeCategory,
    reset,
  };
});
