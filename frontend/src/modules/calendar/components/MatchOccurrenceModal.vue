<script setup lang="ts">
import { ref, watch } from 'vue';
import { FinButton, FinErrorBanner, FinInput, FinModal } from '@/components/ui';
import { useCalendarStore } from '@/stores/calendar';
import type { CalendarEventItem } from '@/types/calendar';

const props = defineProps<{
  open: boolean;
  event: CalendarEventItem | null;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'matched'): void;
}>();

const calendarStore = useCalendarStore();
const transactionId = ref('');
const submitting = ref(false);
const error = ref<string | null>(null);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      transactionId.value = '';
      error.value = null;
    }
  },
);

async function submit(): Promise<void> {
  if (!props.event || !transactionId.value.trim()) {
    error.value = 'Please enter the existing transaction ID to match.';
    return;
  }

  submitting.value = true;
  error.value = null;
  try {
    await calendarStore.matchOccurrence(props.event.source_id, Number(transactionId.value));
    emit('matched');
    emit('close');
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to match transaction.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    title="Match Existing Transaction"
    :subtitle="event ? `Link an already-posted transaction to ${event.title}` : ''"
    size="sm"
    @close="emit('close')"
  >
    <form
      class="space-y-4"
      @submit.prevent="submit"
    >
      <FinErrorBanner
        v-if="error"
        :message="error"
      />

      <FinInput
        v-model="transactionId"
        type="number"
        label="Posted Transaction ID *"
        placeholder="e.g., 1042"
        required
      />

      <div class="flex justify-end gap-2 pt-2">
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
          :loading="submitting"
        >
          Link Transaction
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
