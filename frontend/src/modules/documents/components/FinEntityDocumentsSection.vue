<script setup lang="ts">
import { ref } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinAttachmentList from '@/modules/documents/components/FinAttachmentList.vue';
import FinDocumentUploader from '@/modules/documents/components/FinDocumentUploader.vue';
import type { AttachableEntityType, DocumentCategory, FinancialDocumentItem } from '@/types/documents';

withDefaults(
  defineProps<{
    attachableType: AttachableEntityType;
    attachableId: number;
    defaultCategory?: DocumentCategory;
    title?: string;
  }>(),
  {
    defaultCategory: 'receipt',
    title: 'Attached Documents',
  },
);

const emit = defineEmits<{
  (e: 'preview', doc: FinancialDocumentItem): void;
}>();

const showUploader = ref(false);
const listRef = ref<InstanceType<typeof FinAttachmentList> | null>(null);

function handleLinked(): void {
  showUploader.value = false;
  void listRef.value?.reload();
}
</script>

<template>
  <FinCard :title="title">
    <template #actions>
      <FinButton
        type="button"
        variant="ghost"
        size="sm"
        @click="showUploader = !showUploader"
      >
        {{ showUploader ? 'Close Uploader' : '+ Attach Document' }}
      </FinButton>
    </template>

    <div class="space-y-3">
      <FinDocumentUploader
        v-if="showUploader"
        :attachable-type="attachableType"
        :attachable-id="attachableId"
        :default-category="defaultCategory"
        @uploaded="handleLinked"
        @attached="handleLinked"
      />
      <FinAttachmentList
        ref="listRef"
        :attachable-type="attachableType"
        :attachable-id="attachableId"
        @preview="emit('preview', $event)"
      />
    </div>
  </FinCard>
</template>
