<script setup lang="ts">
import FinBrandLogo from '@/components/ui/FinBrandLogo.vue';
import ThemeSwitcherDrawer from '@/layouts/ThemeSwitcherDrawer.vue';

const props = withDefaults(
  defineProps<{
    title: string;
    subtitle?: string;
  }>(),
  {
    subtitle: '',
  },
);
</script>

<template>
  <div class="flex min-h-screen items-center justify-center px-4 py-8">
    <main
      id="main-content"
      class="card-authentication1 fin-card w-full max-w-[24rem] overflow-hidden backdrop-blur-md"
    >
      <div class="fin-card-body">
        <div class="mb-5 flex flex-col items-center text-center">
          <FinBrandLogo
            variant="stacked"
            size="sm"
            alt="Finora Personal Finance"
          />
          <h1 class="mt-3 text-lg font-bold tracking-wide uppercase text-[var(--fin-text-primary)]">
            {{ props.title }}
          </h1>
          <p
            v-if="props.subtitle"
            class="mt-1 text-xs text-[var(--fin-text-muted)]"
          >
            {{ props.subtitle }}
          </p>
        </div>

        <slot />
      </div>

      <div
        v-if="$slots.footer"
        class="border-t border-[var(--fin-border-subtle)] px-5 py-3 text-center text-xs text-[var(--fin-text-secondary)]"
      >
        <slot name="footer" />
      </div>
    </main>

    <ThemeSwitcherDrawer />
  </div>
</template>
