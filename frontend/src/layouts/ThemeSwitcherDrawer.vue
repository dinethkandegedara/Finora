<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useUiStore } from '@/stores/ui';
import type { BackdropPattern, TextureArtId, ThemeId } from '@/types/money';
import {
  BACKDROP_PATTERNS,
  QUICK_PALETTES,
  buildCustomBackdrop,
  type PatternMeta,
} from '@/utils/backdrop';

const uiStore = useUiStore();
const activeTab = ref<'presets' | 'custom'>(uiStore.theme === 'custom' ? 'custom' : 'presets');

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
const textureArtIds: TextureArtId[] = ['1', '2', '3', '4', '5', '6'];

const currentPatternMeta = computed<PatternMeta>(() => {
  return (
    BACKDROP_PATTERNS.find((p) => p.id === uiStore.customTheme.pattern) ?? BACKDROP_PATTERNS[0]!
  );
});

const livePreviewStyle = computed<Record<string, string>>(() => {
  const b = buildCustomBackdrop(uiStore.customTheme);
  return {
    backgroundColor: b.backgroundColor,
    backgroundImage: b.backgroundImage,
    backgroundSize: b.backgroundSize,
    backgroundPosition: 'center',
  };
});

function selectPattern(pattern: BackdropPattern): void {
  const meta = BACKDROP_PATTERNS.find((p) => p.id === pattern) ?? BACKDROP_PATTERNS[0]!;
  const nextColors = [...uiStore.customTheme.colors];
  const fallbacks = ['#1e1b4b', '#6d28d9', '#be185d', '#0f766e'];

  while (nextColors.length < meta.minColors) {
    nextColors.push(fallbacks[nextColors.length % fallbacks.length] ?? '#6d28d9');
  }
  if (nextColors.length > meta.maxColors) {
    nextColors.length = meta.maxColors;
  }

  uiStore.updateCustomTheme({ pattern, colors: nextColors });
}

function updateColorAt(index: number, value: string): void {
  const nextColors = [...uiStore.customTheme.colors];
  nextColors[index] = value;
  uiStore.updateCustomTheme({ colors: nextColors });
}

function addColorStop(): void {
  if (uiStore.customTheme.colors.length >= currentPatternMeta.value.maxColors) {
    return;
  }
  const defaults = ['#0ea5e9', '#a855f7', '#ec4899', '#14b8a6'];
  const nextColor = defaults[uiStore.customTheme.colors.length % defaults.length] ?? '#0ea5e9';
  uiStore.updateCustomTheme({ colors: [...uiStore.customTheme.colors, nextColor] });
}

function removeColorStop(index: number): void {
  if (uiStore.customTheme.colors.length <= currentPatternMeta.value.minColors) {
    return;
  }
  const nextColors = uiStore.customTheme.colors.filter((_, i) => i !== index);
  uiStore.updateCustomTheme({ colors: nextColors });
}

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
      'right-sidebar fixed top-0 end-0 z-[var(--fin-z-drawer)] h-screen w-[320px] max-w-[90vw] border-s border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-elevated)] shadow-[var(--fin-shadow-drawer)] backdrop-blur-xl transition-transform duration-200',
      uiStore.themeDrawerOpen ? 'translate-x-0' : 'translate-x-full',
    ]"
  >
    <button
      type="button"
      class="absolute -start-10 top-1/3 flex h-10 w-10 items-center justify-center rounded-s border border-e-0 border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-elevated)] text-[var(--fin-text-primary)] shadow-md backdrop-blur-md"
      aria-label="Toggle theme switcher drawer"
      :aria-expanded="uiStore.themeDrawerOpen"
      data-testid="theme-drawer-toggle"
      @click="uiStore.toggleThemeDrawer()"
    >
      <span aria-hidden="true">⚙</span>
    </button>

    <div class="fin-scroll flex h-full flex-col overflow-y-auto p-4 text-[var(--fin-text-primary)]">
      <div class="flex items-center justify-between border-b border-[var(--fin-border-subtle)] pb-3">
        <h2 class="text-sm font-semibold uppercase tracking-wide">Theme Studio</h2>
        <button
          type="button"
          class="rounded p-1 text-sm text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]"
          aria-label="Close theme switcher"
          @click="uiStore.toggleThemeDrawer(false)"
        >
          <span aria-hidden="true">&times;</span>
        </button>
      </div>

      <!-- Mode Tabs -->
      <div
        role="tablist"
        class="mt-3 grid grid-cols-2 gap-1 rounded border border-[var(--fin-border-subtle)] bg-black/15 p-1"
      >
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'presets'"
          :class="[
            'rounded py-1.5 text-xs font-semibold transition-colors',
            activeTab === 'presets'
              ? 'bg-sky-600 text-white shadow'
              : 'text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]',
          ]"
          data-testid="theme-tab-presets"
          @click="activeTab = 'presets'"
        >
          Presets (15+1)
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'custom'"
          :class="[
            'rounded py-1.5 text-xs font-semibold transition-colors',
            activeTab === 'custom'
              ? 'bg-sky-600 text-white shadow'
              : 'text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]',
          ]"
          data-testid="theme-tab-custom"
          @click="activeTab = 'custom'"
        >
          Custom Studio
        </button>
      </div>

      <!-- TAB 1: Presets -->
      <div
        v-if="activeTab === 'presets'"
        class="mt-4 space-y-5"
      >
        <div>
          <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            High-Contrast Light
          </p>
          <button
            type="button"
            :class="[
              'flex w-full items-center justify-between rounded border px-3 py-2 text-sm font-medium',
              uiStore.theme === 'theme-light'
                ? 'border-sky-400 bg-white text-slate-900 ring-2 ring-sky-400/50'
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

        <div>
          <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Gaussian Textures (1–6)
          </p>
          <div class="grid grid-cols-3 gap-2">
            <button
              v-for="id in gaussianThemes"
              :key="id"
              type="button"
              :class="[
                'h-12 rounded border transition-transform hover:scale-105',
                `bg-theme bg-${id}`,
                uiStore.theme === id ? 'border-2 border-sky-300 ring-2 ring-sky-400/60' : 'border-white/25',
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

        <div>
          <p class="mb-2 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Gradient Backgrounds (7–15)
          </p>
          <div class="grid grid-cols-3 gap-2">
            <button
              v-for="id in gradientThemes"
              :key="id"
              type="button"
              :class="[
                'h-12 rounded border transition-transform hover:scale-105',
                `bg-theme bg-${id}`,
                uiStore.theme === id ? 'border-2 border-sky-300 ring-2 ring-sky-400/60' : 'border-white/25',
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

      <!-- TAB 2: Custom Backdrop Studio -->
      <div
        v-else
        class="mt-4 space-y-4"
        data-testid="custom-theme-studio"
      >
        <!-- Live Glass Preview -->
        <div
          class="relative h-24 w-full overflow-hidden rounded border border-[var(--fin-border-strong)] p-3"
          :style="livePreviewStyle"
        >
          <div
            class="flex h-full flex-col justify-between rounded border border-white/20 p-2.5"
            :style="{
              backgroundColor:
                uiStore.customTheme.surfaceMode === 'light'
                  ? 'rgba(255,255,255,0.82)'
                  : 'rgba(0,0,0,0.28)',
              backdropFilter: `blur(${uiStore.customTheme.blurPx}px)`,
              color: uiStore.customTheme.surfaceMode === 'light' ? '#0f172a' : '#ffffff',
            }"
          >
            <span class="text-[11px] font-semibold uppercase tracking-wide opacity-80">
              Live Glass Preview
            </span>
            <span class="fin-tabular text-sm font-bold">LKR 125,000.00</span>
          </div>
        </div>

        <!-- Surface Contrast Mode -->
        <div>
          <p class="mb-1.5 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Card Glass Contrast
          </p>
          <div class="grid grid-cols-2 gap-2">
            <button
              type="button"
              :class="[
                'rounded border py-1.5 text-xs font-medium',
                uiStore.customTheme.surfaceMode === 'dark'
                  ? 'border-sky-400 bg-sky-600/30 text-[var(--fin-text-primary)]'
                  : 'border-[var(--fin-border-subtle)] text-[var(--fin-text-secondary)]',
              ]"
              @click="uiStore.updateCustomTheme({ surfaceMode: 'dark' })"
            >
              Dark Glass
            </button>
            <button
              type="button"
              :class="[
                'rounded border py-1.5 text-xs font-medium',
                uiStore.customTheme.surfaceMode === 'light'
                  ? 'border-sky-400 bg-sky-600/30 text-[var(--fin-text-primary)]'
                  : 'border-[var(--fin-border-subtle)] text-[var(--fin-text-secondary)]',
              ]"
              @click="uiStore.updateCustomTheme({ surfaceMode: 'light' })"
            >
              Light Glass
            </button>
          </div>
        </div>

        <!-- Pattern / Art Selector -->
        <div>
          <p class="mb-1.5 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Backdrop Pattern / Art
          </p>
          <div class="grid grid-cols-2 gap-1.5">
            <button
              v-for="p in BACKDROP_PATTERNS"
              :key="p.id"
              type="button"
              :class="[
                'rounded border px-2.5 py-1.5 text-start text-xs font-medium transition-colors',
                uiStore.customTheme.pattern === p.id && uiStore.theme === 'custom'
                  ? 'border-sky-400 bg-sky-600/30 text-[var(--fin-text-primary)]'
                  : 'border-[var(--fin-border-subtle)] text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]',
              ]"
              :data-testid="`custom-pattern-${p.id}`"
              @click="selectPattern(p.id)"
            >
              {{ p.label }}
            </button>
          </div>
        </div>

        <!-- Gaussian Art Selector (only when texture-tint active) -->
        <div v-if="currentPatternMeta.supportsTexture">
          <p class="mb-1.5 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Base Gaussian Art
          </p>
          <div class="grid grid-cols-6 gap-1.5">
            <button
              v-for="texId in textureArtIds"
              :key="texId"
              type="button"
              :class="[
                'h-8 rounded border',
                `bg-theme bg-theme${texId}`,
                uiStore.customTheme.textureId === texId
                  ? 'border-2 border-sky-300 ring-1 ring-sky-400'
                  : 'border-white/25',
              ]"
              :aria-label="`Select art texture ${texId}`"
              @click="uiStore.updateCustomTheme({ textureId: texId })"
            />
          </div>
        </div>

        <!-- Multi-Color Palette Controls -->
        <div>
          <div class="mb-1.5 flex items-center justify-between">
            <p class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
              Colors ({{ uiStore.customTheme.colors.length }} / {{ currentPatternMeta.maxColors }})
            </p>
            <button
              v-if="uiStore.customTheme.colors.length < currentPatternMeta.maxColors"
              type="button"
              class="rounded border border-[var(--fin-border-subtle)] px-2 py-0.5 text-[11px] font-medium hover:bg-[var(--fin-bg-card-hover)]"
              data-testid="custom-add-color"
              @click="addColorStop"
            >
              + Add Color
            </button>
          </div>

          <div class="space-y-2">
            <div
              v-for="(color, idx) in uiStore.customTheme.colors"
              :key="idx"
              class="flex items-center justify-between gap-2 rounded border border-[var(--fin-border-subtle)] bg-black/10 px-2.5 py-1.5"
            >
              <label class="flex items-center gap-2 text-xs">
                <input
                  type="color"
                  :value="color"
                  :aria-label="`Color ${idx + 1}`"
                  :data-testid="`custom-color-input-${idx}`"
                  class="h-6 w-8 cursor-pointer rounded border-0 bg-transparent p-0"
                  @input="updateColorAt(idx, ($event.target as HTMLInputElement).value)"
                >
                <span class="font-mono text-xs uppercase">{{ color }}</span>
              </label>

              <button
                v-if="uiStore.customTheme.colors.length > currentPatternMeta.minColors"
                type="button"
                class="rounded px-1.5 py-0.5 text-xs text-rose-400 hover:bg-[var(--fin-bg-card-hover)]"
                :aria-label="`Remove color ${idx + 1}`"
                @click="removeColorStop(idx)"
              >
                &times;
              </button>
            </div>
          </div>
        </div>

        <!-- Angle Slider -->
        <div v-if="currentPatternMeta.supportsAngle">
          <div class="mb-1 flex items-center justify-between text-xs">
            <span class="uppercase tracking-wider text-[var(--fin-text-muted)]">Angle</span>
            <span class="fin-tabular font-medium">{{ uiStore.customTheme.angle }}&deg;</span>
          </div>
          <input
            type="range"
            min="0"
            max="360"
            step="5"
            :value="uiStore.customTheme.angle"
            aria-label="Gradient angle"
            class="w-full accent-sky-500"
            @input="uiStore.updateCustomTheme({ angle: Number(($event.target as HTMLInputElement).value) })"
          >
        </div>

        <!-- Frosted Glass Blur Slider -->
        <div>
          <div class="mb-1 flex items-center justify-between text-xs">
            <span class="uppercase tracking-wider text-[var(--fin-text-muted)]">Glass Blur</span>
            <span class="fin-tabular font-medium">{{ uiStore.customTheme.blurPx }}px</span>
          </div>
          <input
            type="range"
            min="0"
            max="24"
            step="1"
            :value="uiStore.customTheme.blurPx"
            aria-label="Glass blur intensity"
            class="w-full accent-sky-500"
            @input="uiStore.updateCustomTheme({ blurPx: Number(($event.target as HTMLInputElement).value) })"
          >
        </div>

        <!-- Curated Quick Palettes -->
        <div>
          <p class="mb-1.5 text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Quick Combos
          </p>
          <div class="flex flex-wrap gap-1.5">
            <button
              v-for="combo in QUICK_PALETTES"
              :key="combo.name"
              type="button"
              class="rounded-full border border-[var(--fin-border-subtle)] px-2.5 py-1 text-[11px] font-medium hover:bg-[var(--fin-bg-card-hover)]"
              @click="
                uiStore.updateCustomTheme({
                  colors: combo.colors,
                  pattern: combo.pattern,
                  surfaceMode: combo.surfaceMode,
                })
              "
            >
              {{ combo.name }}
            </button>
          </div>
        </div>

        <button
          type="button"
          class="w-full rounded border border-[var(--fin-border-subtle)] py-1.5 text-xs font-medium text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]"
          @click="uiStore.resetCustomTheme()"
        >
          Reset Custom Studio
        </button>
      </div>
    </div>
  </aside>
</template>
