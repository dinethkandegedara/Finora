<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import type { CategoryNode } from '@/types/categories';

interface Props {
  open: boolean;
  sourceCategory: CategoryNode | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
  (e: 'merged'): void;
}>();

const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();

const targetId = ref<string>('');
const submitting = ref<boolean>(false);
const errorMessage = ref<string | null>(null);

function collectIds(node: CategoryNode): Set<number> {
  const ids = new Set<number>([node.id]);
  for (const c of node.children ?? []) {
    for (const id of collectIds(c)) ids.add(id);
  }
  return ids;
}

const targetOptions = computed<SelectOption[]>(() => {
  if (!props.sourceCategory) return [];
  const excluded = collectIds(props.sourceCategory);
  const list: SelectOption[] = [];

  const walk = (nodes: CategoryNode[], prefix: string): void => {
    for (const n of nodes) {
      if (!excluded.has(n.id) && !n.is_archived) {
        list.push({ value: String(n.id), label: `${prefix}${n.name}` });
      }
      if (n.children && n.children.length > 0) {
        walk(n.children, `${prefix}${n.name} › `);
      }
    }
  };

  walk(categoriesStore.treeByDomain[props.sourceCategory.domain_type] ?? [], '');
  return list;
});

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      errorMessage.value = null;
      targetId.value = String(targetOptions.value[0]?.value ?? '');
    }
  },
);

async function handleMerge(): Promise<void> {
  if (!props.sourceCategory || !targetId.value) return;
  submitting.value = true;
  errorMessage.value = null;
  try {
    await categoriesStore.mergeCategory(
      props.sourceCategory.id,
      Number(targetId.value),
      props.sourceCategory.domain_type,
    );
    toastStore.success('Category merged', `${props.sourceCategory.name} has been merged and archived.`);
    emit('merged');
    emit('update:open', false);
  } catch (err: unknown) {
    errorMessage.value = err instanceof Error ? err.message : 'Unable to merge categories.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Merge Category"
    size="md"
    @update:open="emit('update:open', $event)"
  >
    <div
      v-if="sourceCategory"
      class="space-y-4"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <p class="text-sm text-[var(--fin-text-secondary)]">
        Merging <strong>{{ sourceCategory.name }}</strong> will move its subcategories and categorization rules to the target category below, and then archive <strong>{{ sourceCategory.name }}</strong> while preserving all historical ledger records.
      </p>

      <FinSelect
        v-model="targetId"
        label="Target Category"
        :options="targetOptions"
        required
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
          variant="danger"
          type="button"
          :loading="submitting"
          :disabled="!targetId"
          @click="handleMerge"
        >
          Merge & Archive Source
        </FinButton>
      </div>
    </div>
  </FinModal>
</template>
