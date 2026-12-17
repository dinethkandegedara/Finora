<script setup lang="ts">
import { computed, ref } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinFormActions from '@/components/ui/FinFormActions.vue';
import FinFormGrid from '@/components/ui/FinFormGrid.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinProgressBar from '@/components/ui/FinProgressBar.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import { useDocumentsStore } from '@/stores/documents';
import {
  DOCUMENT_CATEGORY_OPTIONS,
  type AttachableEntityType,
  type DocumentCategory,
  type FinancialDocumentItem,
} from '@/types/documents';

const ALLOWED_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
const MAX_BYTES = 10 * 1024 * 1024;

const props = withDefaults(
  defineProps<{
    attachableType?: AttachableEntityType;
    attachableId?: number;
    defaultCategory?: DocumentCategory;
  }>(),
  {
    attachableType: undefined,
    attachableId: undefined,
    defaultCategory: 'receipt',
  },
);

const emit = defineEmits<{
  (e: 'uploaded', doc: FinancialDocumentItem): void;
  (e: 'attached', documentId: number): void;
}>();

const store = useDocumentsStore();

const mode = ref<'upload' | 'existing'>('upload');
const selectedFile = ref<File | null>(null);
const title = ref('');
const category = ref<DocumentCategory>(props.defaultCategory);
const expiresAt = ref('');
const referenceNumber = ref('');
const uploading = ref(false);
const progressPct = ref(0);
const errorMsg = ref<string | null>(null);
const duplicateNotice = ref<number | null>(null);
const selectedExistingId = ref('');

const canLinkExisting = computed(() => Boolean(props.attachableType && props.attachableId));
const existingOptions = computed(() =>
  store.documents.map((d) => ({
    value: String(d.id),
    label: `${d.title} (${d.original_filename})`,
  })),
);

function handleFileSelection(file: File | null): void {
  errorMsg.value = null;
  duplicateNotice.value = null;
  if (!file) {
    selectedFile.value = null;
    return;
  }
  if (!ALLOWED_TYPES.includes(file.type)) {
    errorMsg.value = 'Unsupported file type. Allowed: PDF, JPEG, PNG, WebP.';
    selectedFile.value = null;
    return;
  }
  if (file.size > MAX_BYTES) {
    errorMsg.value = 'File exceeds maximum allowed size of 10 MB.';
    selectedFile.value = null;
    return;
  }
  selectedFile.value = file;
  if (!title.value) {
    title.value = file.name.replace(/\.[^/.]+$/, '');
  }
}

function onInputChange(evt: Event): void {
  const input = evt.target as HTMLInputElement;
  handleFileSelection(input.files?.[0] ?? null);
}

function onDrop(evt: DragEvent): void {
  evt.preventDefault();
  handleFileSelection(evt.dataTransfer?.files?.[0] ?? null);
}

async function submitUpload(): Promise<void> {
  if (!selectedFile.value) {
    errorMsg.value = 'Please choose a PDF or image file first.';
    return;
  }
  uploading.value = true;
  progressPct.value = 10;
  errorMsg.value = null;
  try {
    const fd = new FormData();
    fd.append('file', selectedFile.value);
    if (title.value) fd.append('title', title.value);
    fd.append('document_category', category.value);
    if (expiresAt.value) fd.append('expires_at', expiresAt.value);
    if (referenceNumber.value) fd.append('reference_number', referenceNumber.value);
    if (props.attachableType && props.attachableId) {
      fd.append('attachable_type', props.attachableType);
      fd.append('attachable_id', String(props.attachableId));
    }

    const res = await store.uploadDocument(fd, (pct) => {
      progressPct.value = pct;
    });
    duplicateNotice.value = res.duplicateOfId;
    selectedFile.value = null;
    title.value = '';
    expiresAt.value = '';
    referenceNumber.value = '';
    emit('uploaded', res.document);
  } catch (err: unknown) {
    const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
    errorMsg.value = msg ?? 'Upload failed. Please verify the file type and quota.';
  } finally {
    uploading.value = false;
  }
}

async function switchToExisting(): Promise<void> {
  mode.value = 'existing';
  if (store.documents.length === 0) {
    await store.fetchDocuments();
  }
}

async function attachExisting(): Promise<void> {
  if (!props.attachableType || !props.attachableId || !selectedExistingId.value) return;
  uploading.value = true;
  errorMsg.value = null;
  try {
    const docId = Number(selectedExistingId.value);
    await store.attachDocument(docId, props.attachableType, props.attachableId);
    selectedExistingId.value = '';
    emit('attached', docId);
  } catch {
    errorMsg.value = 'Unable to attach selected document.';
  } finally {
    uploading.value = false;
  }
}
</script>

<template>
  <div class="space-y-3 rounded-xl border border-white/10 bg-white/5 p-3">
    <div
      v-if="canLinkExisting"
      class="flex gap-2 border-b border-white/10 pb-2"
    >
      <FinButton
        type="button"
        size="sm"
        :variant="mode === 'upload' ? 'primary' : 'ghost'"
        @click="mode = 'upload'"
      >
        Upload New File
      </FinButton>
      <FinButton
        type="button"
        size="sm"
        :variant="mode === 'existing' ? 'primary' : 'ghost'"
        @click="switchToExisting"
      >
        Attach from Vault
      </FinButton>
    </div>

    <p
      v-if="errorMsg"
      class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-300"
    >
      {{ errorMsg }}
    </p>

    <p
      v-if="duplicateNotice"
      class="rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs text-amber-200"
    >
      Uploaded cleanly. Note: an identical file already exists in your vault (ID #{{ duplicateNotice }}).
    </p>

    <div
      v-if="mode === 'upload'"
      class="space-y-3"
    >
      <div
        class="flex flex-col items-center justify-center rounded-lg border border-dashed border-white/25 bg-black/20 p-4 text-center"
        @dragover.prevent
        @drop="onDrop"
      >
        <p class="text-xs text-white/80">
          {{ selectedFile ? selectedFile.name : 'Drag & drop PDF, JPEG, PNG, or WebP (max 10 MB)' }}
        </p>
        <label class="mt-2 inline-flex cursor-pointer items-center rounded-lg border border-white/20 bg-white/10 px-3 py-1.5 text-xs font-medium text-white hover:bg-white/15">
          <span>Browse Files</span>
          <input
            type="file"
            class="sr-only"
            accept="application/pdf,image/jpeg,image/png,image/webp"
            @change="onInputChange"
          >
        </label>
      </div>

      <FinFormGrid
        :cols="2"
        compact
      >
        <FinInput
          v-model="title"
          label="Title"
          placeholder="Document title"
        />
        <FinSelect
          v-model="category"
          label="Category"
          :options="DOCUMENT_CATEGORY_OPTIONS"
        />
        <FinInput
          v-model="expiresAt"
          type="date"
          label="Expiry Date (Optional)"
        />
        <FinInput
          v-model="referenceNumber"
          label="Reference # (Optional)"
          placeholder="e.g. INV-001"
        />
      </FinFormGrid>

      <FinProgressBar
        v-if="uploading"
        :value-pct="progressPct"
      />

      <FinFormActions :bordered="false">
        <FinButton
          type="button"
          variant="primary"
          size="sm"
          :disabled="uploading || !selectedFile"
          @click="submitUpload"
        >
          {{ uploading ? 'Uploading...' : 'Upload to Private Vault' }}
        </FinButton>
      </FinFormActions>
    </div>

    <div
      v-else
      class="space-y-3"
    >
      <FinSelect
        v-model="selectedExistingId"
        label="Select Vault Document"
        :options="existingOptions"
      />
      <div class="flex justify-end">
        <FinButton
          type="button"
          variant="primary"
          size="sm"
          :disabled="uploading || !selectedExistingId"
          @click="attachExisting"
        >
          Link Document
        </FinButton>
      </div>
    </div>
  </div>
</template>
