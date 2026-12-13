<script setup lang="ts">
import { computed, ref, toRef, useId } from 'vue';
import { useFocusTrap } from '@/composables/useFocusTrap';

export type ModalSize = 'sm' | 'md' | 'lg' | 'xl';

interface Props {
  open: boolean;
  title: string;
  subtitle?: string;
  size?: ModalSize;
  persistent?: boolean;
  teleport?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  subtitle: undefined,
  size: 'md',
  persistent: false,
  teleport: true,
});

const emit = defineEmits<{
  (e: 'close'): void;
  (e: 'update:open', value: boolean): void;
}>();

const dialogRef = ref<HTMLElement | null>(null);
const titleId = useId();

const sizeClass = computed<string>(() => {
  switch (props.size) {
    case 'sm':
      return 'max-w-md';
    case 'lg':
      return 'max-w-2xl';
    case 'xl':
      return 'max-w-4xl';
    case 'md':
    default:
      return 'max-w-lg';
  }
});

function requestClose(): void {
  if (props.persistent) {
    return;
  }
  emit('update:open', false);
  emit('close');
}

useFocusTrap(dialogRef, toRef(props, 'open'), {
  persistent: toRef(props, 'persistent'),
  onEscape: requestClose,
});
</script>

<template>
  <Teleport
    to="body"
    :disabled="!teleport"
  >
    <div
      v-if="open"
      class="fixed inset-0 flex items-center justify-center p-4"
      style="z-index: var(--fin-z-modal)"
    >
      <div
        class="fixed inset-0 bg-slate-950/65 backdrop-blur-xs"
        aria-hidden="true"
        @click="requestClose"
      />

      <div
        ref="dialogRef"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        tabindex="-1"
        class="fin-card relative z-10 flex max-h-[90vh] w-full flex-col overflow-hidden"
        :class="sizeClass"
        style="background-color: var(--fin-bg-card-elevated); box-shadow: var(--fin-shadow-drawer)"
      >
        <header class="fin-card-header flex items-start justify-between gap-3">
          <div class="min-w-0">
            <h2
              :id="titleId"
              class="text-base font-semibold tracking-tight text-[var(--fin-text-primary)]"
            >
              {{ title }}
            </h2>
            <p
              v-if="subtitle"
              class="mt-0.5 text-xs text-[var(--fin-text-muted)]"
            >
              {{ subtitle }}
            </p>
          </div>
          <button
            v-if="!persistent"
            type="button"
            class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-[var(--fin-text-secondary)] transition-colors hover:bg-[var(--fin-bg-card-hover)] hover:text-[var(--fin-text-primary)]"
            aria-label="Close modal"
            @click="requestClose"
          >
            <i
              class="zmdi zmdi-close text-lg"
              aria-hidden="true"
            />
          </button>
        </header>

        <div class="fin-scroll overflow-y-auto p-5">
          <slot />
        </div>

        <footer
          v-if="$slots.footer"
          class="flex flex-wrap items-center justify-end gap-2 border-t border-[var(--fin-border-subtle)] px-5 py-3.5"
        >
          <slot name="footer" />
        </footer>
      </div>
    </div>
  </Teleport>
</template>
