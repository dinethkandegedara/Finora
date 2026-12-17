<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import { useDocumentsStore } from '@/stores/documents';
import type { FinancialDocumentItem } from '@/types/documents';

const props = defineProps<{
  open: boolean;
  document: FinancialDocumentItem | null;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const store = useDocumentsStore();
const blobUrl = ref<string | null>(null);
const loading = ref(false);
const errorMsg = ref<string | null>(null);
const zoomPct = ref(100);
const rotationDeg = ref(0);

const isImage = computed(() => Boolean(props.document?.detected_mime_type.startsWith('image/')));
const isPdf = computed(() => props.document?.detected_mime_type === 'application/pdf');

function revokeBlob(): void {
  if (blobUrl.value) {
    URL.revokeObjectURL(blobUrl.value);
    blobUrl.value = null;
  }
}

async function loadPreview(): Promise<void> {
  revokeBlob();
  zoomPct.value = 100;
  rotationDeg.value = 0;
  if (!props.open || !props.document) return;

  loading.value = true;
  errorMsg.value = null;
  try {
    blobUrl.value = await store.fetchPreviewBlob(props.document);
  } catch {
    errorMsg.value = 'Unable to load document preview.';
  } finally {
    loading.value = false;
  }
}

function zoomIn(): void {
  zoomPct.value = Math.min(200, zoomPct.value + 25);
}

function zoomOut(): void {
  zoomPct.value = Math.max(50, zoomPct.value - 25);
}

function resetView(): void {
  zoomPct.value = 100;
  rotationDeg.value = 0;
}

function rotate(): void {
  rotationDeg.value = (rotationDeg.value + 90) % 360;
}

function handleClose(): void {
  revokeBlob();
  emit('close');
}

watch(
  () => [props.open, props.document?.id],
  () => {
    if (props.open && props.document) {
      void loadPreview();
    } else {
      revokeBlob();
    }
  },
  { immediate: true },
);

onUnmounted(revokeBlob);
</script>

<template>
  <FinModal
    :open="open"
    :title="document?.title ?? 'Document Preview'"
    size="lg"
    @close="handleClose"
  >
    <div class="space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 pb-2">
        <div
          v-if="isImage"
          class="flex items-center gap-1.5"
        >
          <FinButton
            type="button"
            variant="ghost"
            size="sm"
            @click="zoomOut"
          >
            -
          </FinButton>
          <span class="text-xs text-white/70">{{ zoomPct }}%</span>
          <FinButton
            type="button"
            variant="ghost"
            size="sm"
            @click="zoomIn"
          >
            +
          </FinButton>
          <FinButton
            type="button"
            variant="ghost"
            size="sm"
            @click="rotate"
          >
            Rotate 90°
          </FinButton>
          <FinButton
            type="button"
            variant="ghost"
            size="sm"
            @click="resetView"
          >
            Reset
          </FinButton>
        </div>
        <div v-else />

        <FinButton
          v-if="document"
          type="button"
          variant="primary"
          size="sm"
          @click="store.downloadDocument(document)"
        >
          Download
        </FinButton>
      </div>

      <FinSkeleton
        v-if="loading"
        :lines="6"
      />

      <FinErrorBanner
        v-else-if="errorMsg"
        :message="errorMsg"
        @retry="loadPreview"
      />

      <div
        v-else-if="blobUrl && isImage"
        class="flex max-h-[65vh] items-center justify-center overflow-auto rounded-lg bg-black/30 p-4"
      >
        <img
          :src="blobUrl"
          :alt="document?.title ?? 'Receipt preview'"
          class="max-w-full transition-transform duration-150"
          :style="{ transform: `scale(${zoomPct / 100}) rotate(${rotationDeg}deg)` }"
        >
      </div>

      <div
        v-else-if="blobUrl && isPdf"
        class="space-y-2"
      >
        <iframe
          :src="blobUrl"
          :title="document?.title ?? 'PDF preview'"
          class="h-[65vh] w-full rounded-lg border border-white/10 bg-black/30"
        />
      </div>
    </div>
  </FinModal>
</template>
