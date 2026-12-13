<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import { FinoraApiError } from '@/types/api';
import type { CategoryDomainType, CategoryNode } from '@/types/categories';

interface Props {
  open: boolean;
  domainType: CategoryDomainType;
  category?: CategoryNode | null;
  defaultParentId?: number | null;
}

const props = withDefaults(defineProps<Props>(), {
  category: null,
  defaultParentId: null,
});

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
  (e: 'saved', category: CategoryNode): void;
}>();

const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();

const isEditMode = computed<boolean>(() => props.category !== null);

const form = reactive({
  name: '',
  parent_id: '',
  icon_key: 'zmdi-label',
  color_token: '#14b6ff',
  description: '',
});

const submitting = ref<boolean>(false);
const errorMessage = ref<string | null>(null);
const fieldErrors = ref<Record<string, string>>({});

function collectExcludedIds(node: CategoryNode): Set<number> {
  const ids = new Set<number>([node.id]);
  for (const child of node.children ?? []) {
    for (const id of collectExcludedIds(child)) {
      ids.add(id);
    }
  }
  return ids;
}

const parentOptions = computed<SelectOption[]>(() => {
  const excluded = props.category ? collectExcludedIds(props.category) : new Set<number>();
  const options: SelectOption[] = [{ value: '', label: 'None (Top-level category)' }];

  const walk = (nodes: CategoryNode[], prefix: string): void => {
    for (const node of nodes) {
      if (!excluded.has(node.id) && !node.is_archived && node.depth < 2) {
        options.push({
          value: String(node.id),
          label: `${prefix}${node.name}`,
        });
        if (node.children && node.children.length > 0) {
          walk(node.children, `${prefix}${node.name} › `);
        }
      }
    }
  };

  walk(categoriesStore.treeByDomain[props.domainType] ?? [], '');
  return options;
});

watch(
  () => [props.open, props.category, props.defaultParentId] as const,
  ([isOpen]) => {
    if (!isOpen) return;
    errorMessage.value = null;
    fieldErrors.value = {};
    if (props.category) {
      form.name = props.category.name;
      form.parent_id = props.category.parent_id ? String(props.category.parent_id) : '';
      form.icon_key = props.category.icon_key;
      form.color_token = props.category.color_token;
      form.description = props.category.description ?? '';
    } else {
      form.name = '';
      form.parent_id = props.defaultParentId ? String(props.defaultParentId) : '';
      form.icon_key = 'zmdi-label';
      form.color_token = '#14b6ff';
      form.description = '';
    }
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  errorMessage.value = null;
  fieldErrors.value = {};

  if (!form.name.trim()) {
    fieldErrors.value.name = 'Category name is required.';
    return;
  }

  submitting.value = true;
  try {
    const parentId = form.parent_id.trim() !== '' ? Number(form.parent_id) : null;
    let saved: CategoryNode;

    if (isEditMode.value && props.category) {
      saved = await categoriesStore.updateCategory(props.category.id, props.domainType, {
        name: form.name.trim(),
        parent_id: parentId,
        icon_key: form.icon_key.trim() || 'zmdi-label',
        color_token: form.color_token.trim() || '#14b6ff',
        description: form.description.trim() || null,
      });
      toastStore.success('Category updated', `${saved.name} has been saved.`);
    } else {
      saved = await categoriesStore.createCategory({
        name: form.name.trim(),
        domain_type: props.domainType,
        parent_id: parentId,
        icon_key: form.icon_key.trim() || 'zmdi-label',
        color_token: form.color_token.trim() || '#14b6ff',
        description: form.description.trim() || null,
      });
      toastStore.success('Category created', `${saved.name} added to ${props.domainType}.`);
    }

    emit('saved', saved);
    emit('update:open', false);
  } catch (err: unknown) {
    if (err instanceof FinoraApiError) {
      errorMessage.value = err.message;
      const mapped: Record<string, string> = {};
      for (const [k, msgs] of Object.entries(err.validationErrors)) {
        if (msgs[0]) mapped[k] = msgs[0];
      }
      fieldErrors.value = mapped;
    } else {
      errorMessage.value = err instanceof Error ? err.message : 'Unable to save category.';
    }
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    :title="isEditMode ? 'Edit Category' : `Add ${domainType.charAt(0).toUpperCase() + domainType.slice(1)} Category`"
    size="md"
    @update:open="emit('update:open', $event)"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <FinInput
        v-model="form.name"
        label="Category Name"
        placeholder="e.g., Groceries, Freelance Income"
        :error="fieldErrors.name"
        required
      />

      <FinSelect
        v-model="form.parent_id"
        label="Parent Category"
        :options="parentOptions"
        :error="fieldErrors.parent_id"
      />

      <div class="grid gap-4 sm:grid-cols-2">
        <FinInput
          v-model="form.icon_key"
          label="Icon Key"
          placeholder="zmdi-label"
        />
        <FinInput
          v-model="form.color_token"
          label="Color Hex"
          placeholder="#14b6ff"
        />
      </div>

      <FinInput
        v-model="form.description"
        label="Description (Optional)"
        placeholder="Brief note about what belongs here"
      />

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
        <FinButton
          variant="ghost"
          type="button"
          :disabled="submitting"
          @click="emit('update:open', false)"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="submitting"
        >
          {{ isEditMode ? 'Save Changes' : 'Create Category' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
