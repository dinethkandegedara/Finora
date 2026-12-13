<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useTagsStore } from '@/stores/tags';
import type { TagItem } from '@/types/categories';

interface Props {
  modelValue: number[];
  label?: string;
  placeholder?: string;
  allowCreate?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  label: 'Tags & Labels',
  placeholder: 'Add tag…',
  allowCreate: true,
});

const emit = defineEmits<{
  (e: 'update:modelValue', value: number[]): void;
}>();

const tagsStore = useTagsStore();
const input = ref<string>('');
const creating = ref<boolean>(false);

const selectedTags = computed<TagItem[]>(() => {
  const set = new Set(props.modelValue);
  return tagsStore.tags.filter((t) => set.has(t.id));
});

const suggestions = computed<TagItem[]>(() => {
  const selected = new Set(props.modelValue);
  const q = input.value.trim().toLowerCase();
  return tagsStore.tags.filter((t) => !selected.has(t.id) && (!q || t.name.toLowerCase().includes(q)));
});

const canQuickCreate = computed<boolean>(() => {
  if (!props.allowCreate) return false;
  const q = input.value.trim();
  if (q.length < 2) return false;
  return !tagsStore.tags.some((t) => t.name.toLowerCase() === q.toLowerCase());
});

function addTag(id: number): void {
  if (!props.modelValue.includes(id)) {
    emit('update:modelValue', [...props.modelValue, id]);
  }
  input.value = '';
}

function removeTag(id: number): void {
  emit(
    'update:modelValue',
    props.modelValue.filter((t) => t !== id),
  );
}

async function quickCreate(): Promise<void> {
  const name = input.value.trim();
  if (!name || creating.value) return;
  creating.value = true;
  try {
    const created = await tagsStore.createTag({ name, tag_kind: 'tag' });
    addTag(created.id);
  } finally {
    creating.value = false;
  }
}

onMounted(() => {
  if (tagsStore.tags.length === 0) {
    void tagsStore.fetchTags();
  }
});
</script>

<template>
  <div class="space-y-1.5">
    <label
      v-if="label"
      class="block text-xs font-medium text-[var(--fin-text-secondary)]"
    >
      {{ label }}
    </label>

    <div class="flex flex-wrap items-center gap-1.5 rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-2">
      <span
        v-for="tag in selectedTags"
        :key="tag.id"
        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium text-white"
        :style="{ backgroundColor: tag.color_token }"
      >
        {{ tag.name }}
        <button
          type="button"
          class="ml-0.5 rounded-full hover:opacity-80 focus:outline-none"
          :aria-label="`Remove ${tag.name}`"
          @click="removeTag(tag.id)"
        >
          &times;
        </button>
      </span>

      <input
        v-model="input"
        type="text"
        :placeholder="placeholder"
        class="min-w-[120px] flex-1 bg-transparent text-xs text-[var(--fin-text-primary)] focus:outline-none"
        @keydown.enter.prevent="
          canQuickCreate
            ? quickCreate()
            : suggestions[0]
              ? addTag(suggestions[0].id)
              : undefined
        "
      >
    </div>

    <div
      v-if="input.trim() !== '' && (suggestions.length > 0 || canQuickCreate)"
      class="max-h-40 space-y-0.5 overflow-y-auto rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-1.5 shadow-lg"
    >
      <button
        v-for="tag in suggestions"
        :key="tag.id"
        type="button"
        class="flex w-full items-center gap-2 rounded px-2 py-1 text-left text-xs text-[var(--fin-text-primary)] hover:bg-[var(--fin-bg-elevated)]"
        @click="addTag(tag.id)"
      >
        <span
          class="h-2.5 w-2.5 rounded-full"
          :style="{ backgroundColor: tag.color_token }"
        />
        <span>{{ tag.name }}</span>
      </button>

      <button
        v-if="canQuickCreate"
        type="button"
        :disabled="creating"
        class="flex w-full items-center gap-1.5 rounded px-2 py-1 text-left text-xs font-medium text-sky-400 hover:bg-[var(--fin-bg-elevated)]"
        @click="quickCreate"
      >
        + Create "{{ input.trim() }}" tag
      </button>
    </div>
  </div>
</template>
