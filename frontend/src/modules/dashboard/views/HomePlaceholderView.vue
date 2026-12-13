<script setup lang="ts">
import AppShell from '@/layouts/AppShell.vue';
import { useUiStore } from '@/stores/ui';

const uiStore = useUiStore();
</script>

<template>
  <AppShell page-title="Dashboard">
    <section class="fin-card">
      <div class="fin-card-header flex items-center justify-between">
        <span>Finora Workspace Ready</span>
        <span class="text-xs text-[var(--fin-text-muted)]">Theme: {{ uiStore.theme }}</span>
      </div>
      <div class="fin-card-body space-y-2 text-sm text-[var(--fin-text-secondary)]">
        <p>
          Dashtreme pure Vue 3 App Shell, 15+1 Theme Switcher, and Privacy Balance Blur are active.
        </p>
        <p :class="['fin-tabular text-lg font-bold text-[var(--fin-income)]', uiStore.privacyBlur ? 'fin-privacy-masked' : '']">
          {{ uiStore.privacyBlur ? '••••••' : 'LKR 0.00' }}
        </p>
      </div>
    </section>
  </AppShell>
</template>
