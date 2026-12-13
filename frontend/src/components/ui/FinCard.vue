<script setup lang="ts">
interface Props {
  title?: string;
  subtitle?: string;
  noPadding?: boolean;
  elevated?: boolean;
}

withDefaults(defineProps<Props>(), {
  title: undefined,
  subtitle: undefined,
  noPadding: false,
  elevated: false,
});
</script>

<template>
  <section
    class="fin-card overflow-hidden"
    :style="elevated ? { backgroundColor: 'var(--fin-bg-card-elevated)' } : undefined"
  >
    <header
      v-if="title || subtitle || $slots.header || $slots.actions"
      class="fin-card-header flex flex-wrap items-center justify-between gap-3"
    >
      <div class="min-w-0">
        <slot name="header">
          <h2
            v-if="title"
            class="truncate text-sm font-medium uppercase tracking-wider text-[var(--fin-text-primary)]"
          >
            {{ title }}
          </h2>
          <p
            v-if="subtitle"
            class="mt-0.5 text-xs text-[var(--fin-text-muted)]"
          >
            {{ subtitle }}
          </p>
        </slot>
      </div>
      <div
        v-if="$slots.actions"
        class="flex shrink-0 items-center gap-2"
      >
        <slot name="actions" />
      </div>
    </header>

    <div :class="noPadding ? '' : 'fin-card-body'">
      <slot />
    </div>

    <footer
      v-if="$slots.footer"
      class="border-t border-[var(--fin-border-subtle)] px-5 py-3 text-xs text-[var(--fin-text-muted)]"
    >
      <slot name="footer" />
    </footer>
  </section>
</template>
