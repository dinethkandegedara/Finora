<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinFormActions from '@/components/ui/FinFormActions.vue';
import FinFormGrid from '@/components/ui/FinFormGrid.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import FinTextarea from '@/components/ui/FinTextarea.vue';
import { useDocumentsStore } from '@/stores/documents';
import {
  DOCUMENT_CATEGORY_OPTIONS,
  type DocumentCategory,
  type FinancialDocumentItem,
} from '@/types/documents';

const props = defineProps<{
  open: boolean;
  document: FinancialDocumentItem | null;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'saved', doc: FinancialDocumentItem): void;
}>();

const store = useDocumentsStore();
const saving = ref(false);
const errorMsg = ref<string | null>(null);

const form = reactive<{
  title: string;
  document_category: DocumentCategory;
  document_date: string;
  expires_at: string;
  reference_number: string;
  notes: string;
}>({
  title: '',
  document_category: 'receipt',
  document_date: '',
  expires_at: '',
  reference_number: '',
  notes: '',
});

watch(
  () => props.document,
  (doc) => {
    if (!doc) return;
    form.title = doc.title;
    form.document_category = doc.document_category;
    form.document_date = doc.document_date ? doc.document_date.slice(0, 10) : '';
    form.expires_at = doc.expires_at ? doc.expires_at.slice(0, 10) : '';
    form.reference_number = doc.reference_number ?? '';
    form.notes = doc.notes ?? '';
    errorMsg.value = null;
  },
  { immediate: true },
);

async function submit(): Promise<void> {
  if (!props.document) return;
  saving.value = true;
  errorMsg.value = null;
  try {
    const updated = await store.updateDocument(props.document.id, {
      title: form.title,
      document_category: form.document_category,
      document_date: form.document_date || null,
      expires_at: form.expires_at || null,
      reference_number: form.reference_number || null,
      notes: form.notes || null,
    });
    emit('saved', updated);
    emit('close');
  } catch {
    errorMsg.value = 'Unable to save document metadata.';
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Edit Document Metadata"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="submit"
    >
      <p
        v-if="errorMsg"
        class="rounded-lg border border-rose-500/40 bg-rose-500/10 px-3 py-2 text-xs text-rose-300"
      >
        {{ errorMsg }}
      </p>

      <FinInput
        v-model="form.title"
        label="Document Title"
        required
      />

      <FinSelect
        v-model="form.document_category"
        label="Category"
        :options="DOCUMENT_CATEGORY_OPTIONS"
      />

      <FinFormGrid :cols="2">
        <FinInput
          v-model="form.document_date"
          type="date"
          label="Document Date"
        />
        <FinInput
          v-model="form.expires_at"
          type="date"
          label="Expiration / Renewal Date"
        />
      </FinFormGrid>

      <FinInput
        v-model="form.reference_number"
        label="Reference / Ticket Number"
        placeholder="e.g. GP-882 or INV-2026-01"
      />

      <FinTextarea
        v-model="form.notes"
        label="Notes"
        placeholder="Optional notes..."
      />

      <FinFormActions>
        <FinButton
          type="button"
          variant="ghost"
          @click="emit('close')"
        >
          Cancel
        </FinButton>
        <FinButton
          type="submit"
          variant="primary"
          :disabled="saving"
        >
          {{ saving ? 'Saving...' : 'Save Changes' }}
        </FinButton>
      </FinFormActions>
    </form>
  </FinModal>
</template>
