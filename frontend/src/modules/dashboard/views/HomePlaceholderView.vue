<script setup lang="ts">
import { useUiStore } from '@/stores/ui';

const uiStore = useUiStore();
</script>

<template>
  <main class="min-h-screen flex items-center justify-center p-6 text-slate-900">
    <section class="max-w-lg w-full rounded border border-slate-200 bg-white p-6 shadow-sm">
      <h1 class="text-2xl font-bold tracking-tight">Finora</h1>
      <p class="mt-2 text-sm text-slate-600">
        Vue 3 + TypeScript + Vite SPA scaffold initialized. Active theme: {{ uiStore.theme }}.
      </p>
    </section>
  </main>
</template>
