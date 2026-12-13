<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useCategoriesStore } from '@/stores/categories';
import type { CategoryDomainType, CategoryNode } from '@/types/categories';
import { safeIconClass } from '@/utils/iconCatalog';

interface Props {
  modelValue: number | null;
  domainType?: CategoryDomainType | 'all';
  label?: string;
  placeholder?: string;
  error?: string;
  disabled?: boolean;
  allowClear?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  domainType: 'all',
  label: 'Category',
  placeholder: 'Select a category…',
  error: undefined,
  disabled: false,
  allowClear: true,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: number | null): void;
}>();

const categoriesStore = useCategoriesStore();
const open = ref<boolean>(false);
const search = ref<string>('');

const allCategories = computed<CategoryNode[]>(() => categoriesStore.flatCategories);

const byId = computed<Map<number, CategoryNode>>(
  () => new Map(allCategories.value.map((c) => [c.id, c])),
);

function breadcrumbFor(cat: CategoryNode): string {
  const parts: string[] = [cat.name];
  let curr = cat.parent_id ? byId.value.get(cat.parent_id) : undefined;
  let guard = 0;
  while (curr && guard < 4) {
    parts.unshift(curr.name);
    curr = curr.parent_id ? byId.value.get(curr.parent_id) : undefined;
    guard++;
  }
  return parts.join(' › ');
}

const selectedCategory = computed<CategoryNode | null>(() =>
  props.modelValue !== null ? (byId.value.get(props.modelValue) ?? null) : null,
);

const selectableOptions = computed<Array<{ node: CategoryNode; breadcrumb: string }>>(() => {
  const q = search.value.trim().toLowerCase();
  return allCategories.value
    .filter((c) => {
      if (props.domainType !== 'all' && c.domain_type !== props.domainType) return false;
      if (c.is_archived) return false;
      return true;
    })
    .map((node) => ({ node, breadcrumb: breadcrumbFor(node) }))
    .filter((entry) => !q || entry.breadcrumb.toLowerCase().includes(q));
});

function selectCategory(id: number | null): void {
  emit('update:modelValue', id);
  open.value = false;
  search.value = '';
}

onMounted(() => {
  if (categoriesStore.flatCategories.length === 0) {
    void categoriesStore.fetchAllFlat(true);
  }
});
</script>

<template>
  <div class="relative space-y-1">
    <label
      v-if="label"
      class="block text-xs font-medium text-[var(--fin-text-secondary)]"
    >
      {{ label }}
    </label>

    <button
      type="button"
      :disabled="disabled"
      class="flex w-full items-center justify-between rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] px-3 py-2 text-left text-sm text-[var(--fin-text-primary)] transition hover:border-[var(--fin-accent)] focus:outline-none focus:ring-2 focus:ring-sky-400 disabled:opacity-50"
      :aria-expanded="open"
      @click="open = !open"
    >
      <span
        v-if="selectedCategory"
        class="flex items-center gap-2 truncate"
      >
        <span
          class="flex h-5 w-5 shrink-0 items-center justify-center rounded text-xs text-white"
          :style="{ backgroundColor: selectedCategory.color_token }"
        >
          <i
            :class="safeIconClass(selectedCategory.icon_key)"
            aria-hidden="true"
          />
        </span>
        <span class="truncate">
          {{ breadcrumbFor(selectedCategory) }}
          <span
            v-if="selectedCategory.is_archived"
            class="text-xs text-[var(--fin-text-muted)]"
          >
            (Archived)
          </span>
        </span>
      </span>
      <span
        v-else
        class="text-[var(--fin-text-muted)]"
      >
        {{ placeholder }}
      </span>
      <i
        class="zmdi zmdi-chevron-down ml-2 text-[var(--fin-text-muted)]"
        aria-hidden="true"
      />
    </button>

    <div
      v-if="open"
      class="absolute z-40 mt-1 w-full rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-2 shadow-xl backdrop-blur-md"
    >
      <input
        v-model="search"
        type="text"
        placeholder="Search categories…"
        class="mb-2 w-full rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] px-2.5 py-1.5 text-xs text-[var(--fin-text-primary)] focus:outline-none focus:ring-1 focus:ring-sky-400"
      >

      <div
        class="max-h-52 space-y-0.5 overflow-y-auto"
        role="listbox"
      >
        <button
          v-if="allowClear && modelValue !== null"
          type="button"
          class="w-full rounded px-2.5 py-1.5 text-left text-xs text-[var(--fin-text-muted)] hover:bg-[var(--fin-bg-elevated)]"
          @click="selectCategory(null)"
        >
          Clear selection
        </button>

        <button
          v-for="item in selectableOptions"
          :key="item.node.id"
          type="button"
          role="option"
          :aria-selected="modelValue === item.node.id"
          class="flex w-full items-center gap-2 rounded px-2.5 py-1.5 text-left text-sm transition hover:bg-[var(--fin-bg-elevated)]"
          :class="modelValue === item.node.id ? 'bg-sky-500/20 text-white' : 'text-[var(--fin-text-primary)]'"
          :style="{ paddingLeft: `${10 + item.node.depth * 14}px` }"
          @click="selectCategory(item.node.id)"
        >
          <span
            class="flex h-5 w-5 shrink-0 items-center justify-center rounded text-xs text-white"
            :style="{ backgroundColor: item.node.color_token }"
          >
            <i
              :class="safeIconClass(item.node.icon_key)"
              aria-hidden="true"
            />
          </span>
          <span class="truncate">{{ search.trim() ? item.breadcrumb : item.node.name }}</span>
        </button>

        <p
          v-if="selectableOptions.length === 0"
          class="px-2.5 py-3 text-center text-xs text-[var(--fin-text-muted)]"
        >
          No matching active categories.
        </p>
      </div>
    </div>

    <p
      v-if="error"
      class="text-xs text-rose-400"
    >
      {{ error }}
    </p>
  </div>
</template>
