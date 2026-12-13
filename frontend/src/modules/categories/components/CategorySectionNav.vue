<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router';

const route = useRoute();
const router = useRouter();

const items = [
  { name: 'categories.index', path: '/categories', label: 'Categories' },
  { name: 'categories.tags', path: '/categories/tags', label: 'Tags & Labels' },
  { name: 'categories.rules', path: '/categories/rules', label: 'Auto-Categorization Rules' },
];
</script>

<template>
  <nav
    aria-label="Organization sections"
    class="flex flex-wrap gap-2 border-b border-[var(--fin-border-subtle)] pb-3"
  >
    <button
      v-for="item in items"
      :key="item.path"
      type="button"
      class="rounded-lg px-3.5 py-1.5 text-sm font-medium transition"
      :class="
        route?.path === item.path
          ? 'bg-sky-500/20 text-white ring-1 ring-sky-400/50'
          : 'text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] hover:text-white'
      "
      @click="router?.push(item.path)"
    >
      {{ item.label }}
    </button>
  </nav>
</template>
