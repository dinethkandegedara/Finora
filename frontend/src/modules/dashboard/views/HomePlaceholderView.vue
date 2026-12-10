<script setup lang="ts">
import FinBrandLogo from '@/components/ui/FinBrandLogo.vue';
import { useUiStore } from '@/stores/ui';

const uiStore = useUiStore();
</script>

<template>
  <main class="min-h-screen flex items-center justify-center bg-slate-900 p-6 text-white">
    <section
      class="max-w-lg w-full rounded border border-white/15 bg-black/25 p-6 shadow-lg backdrop-blur-sm"
    >
      <div class="flex items-center gap-3">
        <FinBrandLogo variant="horizontal" size="md" alt="Finora Personal Finance" />
      </div>
      <h1 class="sr-only">Finora</h1>
      <p class="mt-4 text-sm text-white/80">
        Vue 3 + TypeScript + Vite SPA scaffold initialized. Active theme: {{ uiStore.theme }}.
      </p>
    </section>
  </main>
</template>
