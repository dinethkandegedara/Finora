<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinColorPicker from '@/components/ui/FinColorPicker.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinIconPicker from '@/components/ui/FinIconPicker.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import FinTabs, { type TabItem } from '@/components/ui/FinTabs.vue';
import AppShell from '@/layouts/AppShell.vue';
import CategorySectionNav from '@/modules/categories/components/CategorySectionNav.vue';
import { useTagsStore } from '@/stores/tags';
import { useToastStore } from '@/stores/toast';
import type { TagItem, TagKind } from '@/types/categories';
import { safeIconClass } from '@/utils/iconCatalog';

const tagsStore = useTagsStore();
const toastStore = useToastStore();

const filterKind = ref<'all' | TagKind>('all');
const search = ref<string>('');

const modalOpen = ref<boolean>(false);
const editingTag = ref<TagItem | null>(null);
const submitting = ref<boolean>(false);
const formError = ref<string | null>(null);

const deleteDialogOpen = ref<boolean>(false);
const deletingTag = ref<TagItem | null>(null);
const deleteLoading = ref<boolean>(false);

const form = reactive({
  name: '',
  tag_kind: 'tag' as TagKind,
  color_token: '#7934f3',
  icon_key: 'zmdi-label',
});

const kindTabs: TabItem[] = [
  { id: 'all', label: 'All' },
  { id: 'tag', label: 'Tags' },
  { id: 'label', label: 'Labels' },
];

const kindOptions: SelectOption[] = [
  { value: 'tag', label: 'Tag' },
  { value: 'label', label: 'Label' },
];

const filteredTags = computed<TagItem[]>(() => {
  const q = search.value.trim().toLowerCase();
  return tagsStore.tags.filter((t) => {
    if (filterKind.value !== 'all' && t.tag_kind !== filterKind.value) return false;
    if (q && !t.name.toLowerCase().includes(q)) return false;
    return true;
  });
});

function openCreate(): void {
  editingTag.value = null;
  formError.value = null;
  form.name = '';
  form.tag_kind = filterKind.value === 'label' ? 'label' : 'tag';
  form.color_token = '#7934f3';
  form.icon_key = 'zmdi-label';
  modalOpen.value = true;
}

function openEdit(tag: TagItem): void {
  editingTag.value = tag;
  formError.value = null;
  form.name = tag.name;
  form.tag_kind = tag.tag_kind;
  form.color_token = tag.color_token;
  form.icon_key = tag.icon_key ?? 'zmdi-label';
  modalOpen.value = true;
}

async function handleSave(): Promise<void> {
  formError.value = null;
  if (!form.name.trim()) {
    formError.value = 'Tag name is required.';
    return;
  }

  submitting.value = true;
  try {
    if (editingTag.value) {
      await tagsStore.updateTag(editingTag.value.id, {
        name: form.name.trim(),
        tag_kind: form.tag_kind,
        color_token: form.color_token,
        icon_key: form.icon_key,
      });
      toastStore.success('Updated', `${form.name.trim()} saved.`);
    } else {
      await tagsStore.createTag({
        name: form.name.trim(),
        tag_kind: form.tag_kind,
        color_token: form.color_token,
        icon_key: form.icon_key,
      });
      toastStore.success('Created', `${form.name.trim()} added.`);
    }
    modalOpen.value = false;
  } catch (err: unknown) {
    formError.value = err instanceof Error ? err.message : 'Unable to save tag.';
  } finally {
    submitting.value = false;
  }
}

function requestDelete(tag: TagItem): void {
  deletingTag.value = tag;
  deleteDialogOpen.value = true;
}

async function confirmDelete(): Promise<void> {
  if (!deletingTag.value) return;
  deleteLoading.value = true;
  try {
    await tagsStore.deleteTag(deletingTag.value.id);
    toastStore.success('Tag deleted', `${deletingTag.value.name} was removed.`);
    deleteDialogOpen.value = false;
    deletingTag.value = null;
  } catch (err: unknown) {
    toastStore.error('Delete failed', err instanceof Error ? err.message : 'Unable to delete tag.');
  } finally {
    deleteLoading.value = false;
  }
}

onMounted(() => {
  void tagsStore.fetchTags();
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <CategorySectionNav />
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight text-[var(--fin-text-primary)]">
            Tags &amp; Labels
          </h1>
          <p class="text-sm text-[var(--fin-text-muted)]">
            Create cross-cutting tags and labels for trips, projects, tax deductions, or reimbursements.
          </p>
        </div>

        <FinButton
          variant="primary"
          @click="openCreate"
        >
          <i
            class="zmdi zmdi-plus mr-1.5"
            aria-hidden="true"
          />
          Add Tag / Label
        </FinButton>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-4">
        <FinTabs
          :model-value="filterKind"
          :items="kindTabs"
          @update:model-value="filterKind = $event as 'all' | TagKind"
        />
        <FinInput
          v-model="search"
          placeholder="Search tags…"
          class="w-56"
        />
      </div>

      <FinErrorBanner
        v-if="tagsStore.error"
        :message="tagsStore.error"
      />

      <FinEmptyState
        v-if="!tagsStore.loading && filteredTags.length === 0"
        icon="zmdi zmdi-label"
        title="No tags or labels yet"
        description="Add a tag like Tax-Deductible or a label for a specific trip or project."
      >
        <template #action>
          <FinButton
            variant="primary"
            @click="openCreate"
          >
            Create First Tag
          </FinButton>
        </template>
      </FinEmptyState>

      <div
        v-else
        class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3"
      >
        <FinCard
          v-for="tag in filteredTags"
          :key="tag.id"
          class="flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-3">
            <span
              class="flex h-9 w-9 items-center justify-center rounded-lg text-white"
              :style="{ backgroundColor: tag.color_token }"
            >
              <i
                :class="safeIconClass(tag.icon_key)"
                aria-hidden="true"
              />
            </span>
            <div>
              <p class="font-medium text-[var(--fin-text-primary)]">
                {{ tag.name }}
              </p>
              <div class="mt-0.5 flex items-center gap-1.5">
                <FinBadge
                  :label="tag.tag_kind"
                  tone="neutral"
                />
                <span class="text-xs text-[var(--fin-text-muted)]">
                  {{ tag.usage_count }} linked
                </span>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-1">
            <FinButton
              variant="ghost"
              size="sm"
              @click="openEdit(tag)"
            >
              Edit
            </FinButton>
            <FinButton
              variant="ghost"
              size="sm"
              @click="requestDelete(tag)"
            >
              Delete
            </FinButton>
          </div>
        </FinCard>
      </div>
    </div>

    <FinModal
      v-model:open="modalOpen"
      :title="editingTag ? 'Edit Tag / Label' : 'Create Tag / Label'"
      size="md"
    >
      <form
        class="space-y-4"
        @submit.prevent="handleSave"
      >
        <FinErrorBanner
          v-if="formError"
          :message="formError"
        />

        <div class="grid gap-4 sm:grid-cols-2">
          <FinInput
            v-model="form.name"
            label="Name"
            placeholder="e.g., Tax-Deductible"
            required
          />
          <FinSelect
            v-model="form.tag_kind"
            label="Kind"
            :options="kindOptions"
          />
        </div>

        <FinColorPicker v-model="form.color_token" />
        <FinIconPicker v-model="form.icon_key" />

        <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
          <FinButton
            variant="ghost"
            type="button"
            @click="modalOpen = false"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="primary"
            type="submit"
            :loading="submitting"
          >
            {{ editingTag ? 'Save' : 'Create' }}
          </FinButton>
        </div>
      </form>
    </FinModal>

    <FinConfirmDialog
      v-model:open="deleteDialogOpen"
      title="Delete Tag"
      :impact-summary="deletingTag ? `Deleting '${deletingTag.name}' will detach it from ${deletingTag.usage_count} linked item(s). Financial amounts will not be affected.` : ''"
      confirm-label="Delete Tag"
      :loading="deleteLoading"
      @confirm="confirmDelete"
    />
  </AppShell>
</template>
