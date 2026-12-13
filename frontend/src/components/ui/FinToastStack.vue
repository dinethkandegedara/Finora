<script setup lang="ts">
import { useToastStore, type ToastTone } from '@/stores/toast';

const toastStore = useToastStore();

function iconForTone(tone: ToastTone): string {
  switch (tone) {
    case 'success':
      return 'zmdi zmdi-check-circle';
    case 'warning':
      return 'zmdi zmdi-alert-triangle';
    case 'error':
      return 'zmdi zmdi-alert-circle';
    case 'info':
    default:
      return 'zmdi zmdi-info-outline';
  }
}

function accentForTone(tone: ToastTone): string {
  switch (tone) {
    case 'success':
      return 'border-l-[var(--fin-income)] text-[var(--fin-income)]';
    case 'warning':
      return 'border-l-[var(--fin-warning)] text-[var(--fin-warning)]';
    case 'error':
      return 'border-l-[var(--fin-danger)] text-[var(--fin-danger)]';
    case 'info':
    default:
      return 'border-l-[var(--fin-transfer)] text-[var(--fin-transfer)]';
  }
}
</script>

<template>
  <section
    aria-live="polite"
    aria-atomic="false"
    aria-label="Notifications"
    class="pointer-events-none fixed right-4 bottom-4 flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-2.5"
    style="z-index: var(--fin-z-toast)"
  >
    <article
      v-for="toast in toastStore.items"
      :key="toast.id"
      role="status"
      class="fin-card pointer-events-auto flex items-start gap-3 border-l-4 p-3.5"
      :class="accentForTone(toast.tone)"
      style="background-color: var(--fin-bg-card-elevated); box-shadow: var(--fin-shadow-drawer)"
      @mouseenter="toastStore.pause(toast.id)"
      @mouseleave="toastStore.resume(toast.id)"
      @focusin="toastStore.pause(toast.id)"
      @focusout="toastStore.resume(toast.id)"
    >
      <i
        :class="iconForTone(toast.tone)"
        class="mt-0.5 shrink-0 text-lg"
        aria-hidden="true"
      />

      <div class="min-w-0 flex-1">
        <p
          v-if="toast.title"
          class="text-sm font-semibold text-[var(--fin-text-primary)]"
        >
          {{ toast.title }}
        </p>
        <p class="text-xs leading-relaxed text-[var(--fin-text-secondary)]">
          {{ toast.message }}
        </p>
      </div>

      <button
        type="button"
        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded text-[var(--fin-text-muted)] transition-colors hover:bg-[var(--fin-bg-card-hover)] hover:text-[var(--fin-text-primary)]"
        aria-label="Dismiss notification"
        @click="toastStore.dismiss(toast.id)"
      >
        <i
          class="zmdi zmdi-close text-sm"
          aria-hidden="true"
        />
      </button>
    </article>
  </section>
</template>
