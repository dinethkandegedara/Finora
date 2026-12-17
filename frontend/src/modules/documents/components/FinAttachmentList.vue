<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import { useDocumentsStore } from '@/stores/documents';
import type { AttachableEntityType, FinancialDocumentItem } from '@/types/documents';

const props = defineProps<{
  attachableType: AttachableEntityType;
  attachableId: number;
}>();

const emit = defineEmits<{
  (e: 'preview', doc: FinancialDocumentItem): void;
}>();

const store = useDocumentsStore();
const items = ref<FinancialDocumentItem[]>([]);
const loading = ref(false);
const detachingDoc = ref<FinancialDocumentItem | null>(null);

async function reload(): Promise<void> {
  if (!props.attachableId) return;
  loading.value = true;
  try {
    items.value = await store.listAttachments(props.attachableType, props.attachableId);
  } finally {
    loading.value = false;
  }
}

async function confirmDetach(): Promise<void> {
  if (!detachingDoc.value) return;
  await store.detachDocument(detachingDoc.value.id, props.attachableType, props.attachableId);
  items.value = items.value.filter((d) => d.id !== detachingDoc.value?.id);
  detachingDoc.value = null;
}

defineExpose({ reload });

onMounted(reload);
watch(() => [props.attachableType, props.attachableId], reload);
</script>

<template>
  <div class="space-y-2">
    <p
      v-if="loading"
      class="text-xs text-white/50"
    >
      Loading attachments...
    </p>
    <p
      v-else-if="items.length === 0"
      class="text-xs text-white/50"
    >
      No documents attached yet.
    </p>
    <ul
      v-else
      class="space-y-1.5"
    >
      <li
        v-for="doc in items"
        :key="doc.id"
        class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs"
      >
        <div class="min-w-0 flex-1">
          <div class="truncate font-medium text-white">
            {{ doc.title }}
          </div>
          <div class="flex items-center gap-2 text-[11px] text-white/50">
            <span>{{ doc.original_filename }}</span>
            <FinBadge
              v-if="doc.expires_at"
              tone="warning"
              :label="`Exp: ${doc.expires_at.slice(0, 10)}`"
            />
          </div>
        </div>
        <div class="flex items-center gap-1.5">
          <FinButton
            type="button"
            variant="ghost"
            size="sm"
            @click="emit('preview', doc)"
          >
            Preview
          </FinButton>
          <FinButton
            type="button"
            variant="ghost"
            size="sm"
            @click="store.downloadDocument(doc)"
          >
            Download
          </FinButton>
          <FinButton
            type="button"
            variant="danger"
            size="sm"
            @click="detachingDoc = doc"
          >
            Detach
          </FinButton>
        </div>
      </li>
    </ul>

    <FinConfirmDialog
      :open="detachingDoc !== null"
      title="Detach Document"
      :impact-summary="`Detach '${detachingDoc?.title ?? ''}' from this record? The file will remain safely stored in your Document Vault.`"
      confirm-label="Detach"
      @cancel="detachingDoc = null"
      @confirm="confirmDetach"
    />
  </div>
</template>
