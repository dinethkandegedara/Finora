<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import FinButton from './FinButton.vue';
import FinInput from './FinInput.vue';
import FinModal from './FinModal.vue';

export type ConfirmDialogTier = 'standard' | 'high-risk';

interface Props {
  open: boolean;
  tier?: ConfirmDialogTier;
  title: string;
  impactSummary: string;
  confirmPhrase?: string;
  confirmLabel?: string;
  cancelLabel?: string;
  loading?: boolean;
  teleport?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  tier: 'standard',
  confirmPhrase: 'CONFIRM',
  confirmLabel: 'Confirm',
  cancelLabel: 'Cancel',
  loading: false,
  teleport: true,
});

const emit = defineEmits<{
  (e: 'confirm'): void;
  (e: 'cancel'): void;
  (e: 'update:open', value: boolean): void;
}>();

const typedPhrase = ref<string>('');

const isHighRisk = computed<boolean>(() => props.tier === 'high-risk');

const phraseMatches = computed<boolean>(() => {
  if (!isHighRisk.value) {
    return true;
  }
  return typedPhrase.value.trim() === props.confirmPhrase;
});

const canConfirm = computed<boolean>(() => phraseMatches.value && !props.loading);

watch(
  () => props.open,
  () => {
    typedPhrase.value = '';
  },
);

function handleCancel(): void {
  if (props.loading) {
    return;
  }
  emit('update:open', false);
  emit('cancel');
}

function handleConfirm(): void {
  if (!canConfirm.value) {
    return;
  }
  emit('confirm');
}
</script>

<template>
  <FinModal
    :open="open"
    :title="title"
    size="sm"
    :persistent="loading"
    :teleport="teleport"
    @close="handleCancel"
  >
    <div class="space-y-4">
      <div
        class="rounded-md border p-3.5 text-sm leading-relaxed"
        :class="
          isHighRisk
            ? 'border-[var(--fin-danger)]/50 bg-[var(--fin-danger)]/10 text-[var(--fin-text-primary)]'
            : 'border-[var(--fin-warning)]/45 bg-[var(--fin-warning)]/10 text-[var(--fin-text-primary)]'
        "
      >
        <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-secondary)]">
          Financial Impact
        </p>
        <p>{{ impactSummary }}</p>
      </div>

      <slot />

      <div
        v-if="isHighRisk"
        class="space-y-2"
      >
        <p class="text-xs text-[var(--fin-text-secondary)]">
          Type <strong class="font-semibold text-[var(--fin-text-primary)]">{{ confirmPhrase }}</strong> to confirm this action.
        </p>
        <FinInput
          v-model="typedPhrase"
          :label="`Confirmation Phrase (${confirmPhrase})`"
          :placeholder="confirmPhrase"
          autocomplete="off"
          :disabled="loading"
        />
      </div>
    </div>

    <template #footer>
      <FinButton
        variant="secondary"
        :disabled="loading"
        @click="handleCancel"
      >
        {{ cancelLabel }}
      </FinButton>
      <FinButton
        :variant="isHighRisk ? 'danger' : 'primary'"
        :disabled="!canConfirm"
        :loading="loading"
        @click="handleConfirm"
      >
        {{ confirmLabel }}
      </FinButton>
    </template>
  </FinModal>
</template>
