<script setup lang="ts">
import { onBeforeUnmount, onMounted } from 'vue';
import { useUiStore } from '@/stores/ui';
import type { ThemeId } from '@/types/money';

const uiStore = useUiStore();

const gaussianThemes: ThemeId[] = ['theme1', 'theme2', 'theme3', 'theme4', 'theme5', 'theme6'];
const gradientThemes: ThemeId[] = [
  'theme7',
  'theme8',
  'theme9',
  'theme10',
  'theme11',
  'theme12',
  'theme13',
  'theme14',
  'theme15',
];

function handleKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && uiStore.themeDrawerOpen) {
    uiStore.toggleThemeDrawer(false);
  }
}

onMounted(() => {
  document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <aside
    aria-label="Theme switcher"
    :class="[
      'right-sidebar fixed top-0 end-0 z-[var(--fin-z-drawer)] h-screen w-[260px] border-s border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-elevated)] shadow-[var(--fin-shadow-drawer)] backdrop-blur-md transition-transform duration-200',
      uiStore.themeDrawerOpen ? 'translate-x-0' : 'translate-x-full',
    ]"
  >
    <button
      type="button"
      class="absolute -start-10 top-1/3 flex h-10 w-10 items-center justify-center rounded-s border border-e-0 border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-elevated)] text-[var(--fin-text-primary)] shadow-md"
      aria-label="Toggle theme switcher drawer"
      :aria-expanded="uiStore.themeDrawerOpen"
      data-testid="theme-drawer-toggle"
      @click="uiStore.toggleThemeDrawer()"
    >
      <span aria-hidden="true">⚙</span>
    </button>

    <div class="fin-scroll h-full overflow-y-auto p-4 text-[var(--fin-text-primary)]">
      <div class="flex items-center justify-between border-b border-[var(--fin-border-subtle)] pb-3">
        <h2 class="text-sm font-semibold uppercase tracking-wide">Theme Switcher</h2>
        <button
          type="button"
          class="rounded p-1 text-sm text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]"
          aria-label="Close theme switcher"
          @click="uiStore.toggleThemeDrawer(false)"
        >
          <span aria-hidden="true">&times;</span>
        </button>
      </div>

      <div class="mt-4">
        <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
          High-Contrast Light
        </p>
        <button
          type="button"
          :class="[
            'flex w-full items-center justify-between rounded border px-3 py-2 text-sm font-medium',
            uiStore.theme === 'theme-light'
              ? 'border-sky-400 bg-white text-slate-900'
              : 'border-[var(--fin-border-subtle)] bg-slate-100 text-slate-800 hover:bg-white',
          ]"
          :aria-pressed="uiStore.theme === 'theme-light'"
          data-testid="theme-swatch-theme-light"
          @click="uiStore.setTheme('theme-light')"
        >
          <span>Light Financial Mode</span>
          <span v-if="uiStore.theme === 'theme-light'">✓</span>
        </button>
      </div>

      <div class="mt-5">
        <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
          Gaussian Textures (1–6)
        </p>
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="id in gaussianThemes"
            :key="id"
            type="button"
            :class="[
              'h-11 rounded border text-xs font-medium transition-transform hover:scale-105',
              `bg-theme bg-${id}`,
              uiStore.theme === id ? 'border-2 border-sky-300 ring-2 ring-sky-400/50' : 'border-white/25',
            ]"
            :aria-label="`Select ${id}`"
            :aria-pressed="uiStore.theme === id"
            :data-testid="`theme-swatch-${id}`"
            @click="uiStore.setTheme(id)"
          >
            <span class="sr-only">{{ id }}</span>
          </button>
        </div>
      </div>

      <div class="mt-5">
        <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
          Gradient Backgrounds (7–15)
        </p>
        <div class="grid grid-cols-3 gap-2">
          <button
            v-for="id in gradientThemes"
            :key="id"
            type="button"
            :class="[
              'h-11 rounded border text-xs font-medium transition-transform hover:scale-105',
              `bg-theme bg-${id}`,
              uiStore.theme === id ? 'border-2 border-sky-300 ring-2 ring-sky-400/50' : 'border-white/25',
            ]"
            :aria-label="`Select ${id}`"
            :aria-pressed="uiStore.theme === id"
            :data-testid="`theme-swatch-${id}`"
            @click="uiStore.setTheme(id)"
          >
            <span class="sr-only">{{ id }}</span>
          </button>
        </div>
      </div>
    </div>
  </aside>
</template>
