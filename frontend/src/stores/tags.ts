import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type { TagItem, TagKind } from '@/types/categories';

export const useTagsStore = defineStore('tags', () => {
  const tags = ref<TagItem[]>([]);
  const loading = ref<boolean>(false);
  const error = ref<string | null>(null);

  async function fetchTags(params?: { search?: string; tag_kind?: TagKind }): Promise<TagItem[]> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<TagItem[]>>('/tags', { params });
      tags.value = res.data.data;
      return res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load tags.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function createTag(payload: {
    name: string;
    tag_kind?: TagKind;
    color_token?: string;
    icon_key?: string | null;
  }): Promise<TagItem> {
    const res = await apiClient.post<ApiSuccessResponse<TagItem>>('/tags', payload);
    const created = res.data.data;
    tags.value = [...tags.value, created].sort((a, b) => a.name.localeCompare(b.name));
    return created;
  }

  async function updateTag(
    id: number,
    payload: {
      name?: string;
      tag_kind?: TagKind;
      color_token?: string;
      icon_key?: string | null;
    },
  ): Promise<TagItem> {
    const res = await apiClient.patch<ApiSuccessResponse<TagItem>>(`/tags/${id}`, payload);
    const updated = res.data.data;
    tags.value = tags.value
      .map((t) => (t.id === id ? updated : t))
      .sort((a, b) => a.name.localeCompare(b.name));
    return updated;
  }

  async function deleteTag(id: number): Promise<void> {
    await apiClient.delete(`/tags/${id}`);
    tags.value = tags.value.filter((t) => t.id !== id);
  }

  function reset(): void {
    tags.value = [];
    loading.value = false;
    error.value = null;
  }

  return {
    tags,
    loading,
    error,
    fetchTags,
    createTag,
    updateTag,
    deleteTag,
    reset,
  };
});
