<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { FinButton } from '@/components/ui';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { useUiStore } from '@/stores/ui';
import { FinoraApiError } from '@/types/api';
import {
  DEFAULT_CUSTOM_THEME,
  type BackdropPattern,
  type CustomThemeConfig,
  type PaletteSize,
  type PresetThemeId,
  type ThemeId,
} from '@/types/money';
import {
  BACKDROP_PATTERNS,
  GAUSSIAN_PRESETS,
  PALETTE_SIZES,
  buildCustomBackdrop,
  generateHarmoniousPalette,
  getDefaultPatternForCount,
  getSuggestedPalettesForCount,
  getSuggestedPatternsForCount,
} from '@/utils/backdrop';

const emit = defineEmits<{
  (e: 'theme-applied', themeId: ThemeId): void;
}>();

const uiStore = useUiStore();
const authStore = useAuthStore();
const toastStore = useToastStore();

const MAX_IMAGE_BYTES = 8 * 1024 * 1024;
const ALLOWED_MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp'];

const activeSection = ref<'presets' | 'studio'>(uiStore.theme === 'custom' ? 'studio' : 'presets');

const draftTheme = ref<ThemeId>(uiStore.theme);
const draftCustom = ref<CustomThemeConfig>(cloneCustom(uiStore.customTheme));

const savingTheme = ref<boolean>(false);
const uploadingImage = ref<boolean>(false);
const removingImage = ref<boolean>(false);
const uploadError = ref<string | null>(null);
const dragActive = ref<boolean>(false);
const fileInputRef = ref<HTMLInputElement | null>(null);

const localPreviewUrl = ref<string | null>(null);
const pendingImageFile = ref<File | null>(null);

function cloneCustom(source: CustomThemeConfig): CustomThemeConfig {
  return {
    ...source,
    colors: [...source.colors],
  };
}

const activeImageUrl = computed<string | null>(() => localPreviewUrl.value ?? uiStore.customImageUrl);

const isDirty = computed<boolean>(() => {
  if (pendingImageFile.value !== null) {
    return true;
  }
  if (draftTheme.value !== uiStore.theme) {
    return true;
  }
  return JSON.stringify(draftCustom.value) !== JSON.stringify(uiStore.customTheme);
});

const currentPatternMeta = computed(
  () => BACKDROP_PATTERNS.find((p) => p.id === draftCustom.value.pattern) ?? BACKDROP_PATTERNS[0],
);

const suggestedPatterns = computed(() =>
  getSuggestedPatternsForCount(draftCustom.value.colorCount),
);

const suggestedPalettes = computed(() =>
  getSuggestedPalettesForCount(draftCustom.value.colorCount),
);

const paletteStyleLabel = computed<string>(() => {
  switch (draftCustom.value.colorCount) {
    case 1:
      return 'Monochromatic Tonal';
    case 2:
      return 'Complementary Dual-Tone';
    case 3:
      return 'Triadic Layered Harmony';
    case 4:
      return 'Balanced Abstract Studio';
    case 5:
    default:
      return 'Chromatic Gallery Art';
  }
});

const previewStageStyle = computed<Record<string, string> | undefined>(() => {
  if (draftTheme.value === 'custom') {
    const computedBg = buildCustomBackdrop(draftCustom.value, activeImageUrl.value);
    return {
      backgroundColor: computedBg.backgroundColor,
      backgroundImage: computedBg.backgroundImage,
      backgroundSize: computedBg.backgroundSize,
      backgroundPosition: computedBg.backgroundPosition,
    };
  }
  return undefined;
});

const previewStageClass = computed<string>(() =>
  draftTheme.value === 'custom' ? 'bg-theme bg-theme-custom' : `bg-theme bg-${draftTheme.value}`,
);

const activePresetName = computed<string>(() => {
  if (draftTheme.value === 'custom') {
    if (draftCustom.value.backgroundSource === 'image' && activeImageUrl.value) {
      return 'Custom Background Image';
    }
    return `Custom Studio — ${currentPatternMeta.value?.label ?? 'Art'}`;
  }
  return GAUSSIAN_PRESETS.find((p) => p.id === draftTheme.value)?.name ?? 'Midnight Nebula';
});

function pushLivePreview(): void {
  uiStore.previewThemeDraft(draftTheme.value, draftCustom.value, activeImageUrl.value);
}

function selectPreset(presetId: PresetThemeId): void {
  draftTheme.value = presetId;
  pushLivePreview();
}

function handleBlurInput(event: Event): void {
  const value = Number((event.target as HTMLInputElement).value);
  draftCustom.value = {
    ...draftCustom.value,
    blurPx: Math.max(0, Math.min(32, Math.round(value))),
  };
  pushLivePreview();
}

function setColorCount(count: PaletteSize): void {
  const nextColors = [...draftCustom.value.colors];
  const fallbackPalette = getSuggestedPalettesForCount(count)[0]?.colors ?? generateHarmoniousPalette(count);

  while (nextColors.length < count) {
    nextColors.push(fallbackPalette[nextColors.length] ?? '#312e81');
  }

  const nextPattern = getSuggestedPatternsForCount(count).some(
    (p) => p.id === draftCustom.value.pattern,
  )
    ? draftCustom.value.pattern
    : getDefaultPatternForCount(count);

  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    colorCount: count,
    colors: nextColors.slice(0, count),
    pattern: nextPattern,
  };
  pushLivePreview();
}

function updateColorAt(index: number, hex: string): void {
  const nextColors = [...draftCustom.value.colors];
  nextColors[index] = hex;
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    colors: nextColors,
  };
  pushLivePreview();
}

function applyCuratedPalette(colors: string[], pattern: BackdropPattern): void {
  const count = Math.max(1, Math.min(5, colors.length)) as PaletteSize;
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    colorCount: count,
    colors: [...colors],
    pattern,
  };
  pushLivePreview();
}

function regenerateSuggestedPalette(): void {
  const freshColors = generateHarmoniousPalette(draftCustom.value.colorCount);
  const patterns = getSuggestedPatternsForCount(draftCustom.value.colorCount);
  const currentIdx = patterns.findIndex((p) => p.id === draftCustom.value.pattern);
  const nextPattern =
    patterns[(currentIdx + 1) % Math.max(1, patterns.length)]?.id ??
    getDefaultPatternForCount(draftCustom.value.colorCount);

  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    colors: freshColors,
    pattern: nextPattern,
  };
  pushLivePreview();
}

function selectPattern(pattern: BackdropPattern): void {
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    pattern,
  };
  pushLivePreview();
}

function handleAngleInput(event: Event): void {
  const angle = Number((event.target as HTMLInputElement).value);
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    angle: Math.max(0, Math.min(360, Math.round(angle))),
  };
  pushLivePreview();
}

function patternPreviewStyle(pattern: BackdropPattern): Record<string, string> {
  const previewConfig: CustomThemeConfig = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
    pattern,
  };
  const bg = buildCustomBackdrop(previewConfig, null);
  return {
    backgroundColor: bg.backgroundColor,
    backgroundImage: bg.backgroundImage,
    backgroundSize: bg.backgroundSize,
    backgroundPosition: bg.backgroundPosition,
  };
}

function usePatternSource(): void {
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'pattern',
  };
  pushLivePreview();
}

function useImageSource(): void {
  if (!activeImageUrl.value) {
    return;
  }
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'image',
  };
  pushLivePreview();
}

function clearLocalPreviewUrl(): void {
  if (localPreviewUrl.value && localPreviewUrl.value.startsWith('blob:')) {
    URL.revokeObjectURL(localPreviewUrl.value);
  }
  localPreviewUrl.value = null;
}

function processSelectedFile(file: File): void {
  uploadError.value = null;

  if (!ALLOWED_MIME_TYPES.includes(file.type)) {
    uploadError.value = 'Please choose a PNG, JPG, or WebP image file.';
    return;
  }

  if (file.size > MAX_IMAGE_BYTES) {
    uploadError.value = 'Image must be 8 MB or smaller.';
    return;
  }

  clearLocalPreviewUrl();
  pendingImageFile.value = file;
  localPreviewUrl.value = URL.createObjectURL(file);
  draftTheme.value = 'custom';
  draftCustom.value = {
    ...draftCustom.value,
    backgroundSource: 'image',
    hasCustomImage: true,
  };
  pushLivePreview();
}

function handleFileInputChange(event: Event): void {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (file) {
    processSelectedFile(file);
  }
  input.value = '';
}

function handleDrop(event: DragEvent): void {
  dragActive.value = false;
  const file = event.dataTransfer?.files?.[0];
  if (file) {
    processSelectedFile(file);
  }
}

async function removeCustomImage(): Promise<void> {
  uploadError.value = null;

  // If user only picked a local preview not uploaded yet, discard locally.
  if (pendingImageFile.value && !uiStore.customTheme.hasCustomImage) {
    pendingImageFile.value = null;
    clearLocalPreviewUrl();
    draftCustom.value = {
      ...draftCustom.value,
      backgroundSource: 'pattern',
      hasCustomImage: false,
    };
    pushLivePreview();
    return;
  }

  removingImage.value = true;
  try {
    await apiClient.delete('/profile/theme-background');
    pendingImageFile.value = null;
    clearLocalPreviewUrl();
    uiStore.setCustomImageObjectUrl(null);
    draftCustom.value = {
      ...draftCustom.value,
      backgroundSource: 'pattern',
      hasCustomImage: false,
      customImageVersion: Date.now(),
    };
    if (uiStore.theme === 'custom' && uiStore.customTheme.backgroundSource === 'image') {
      uiStore.applyThemeConfig('custom', draftCustom.value, null);
    } else {
      pushLivePreview();
    }
    toastStore.success('Custom background image removed.');
  } catch (err: unknown) {
    uploadError.value =
      err instanceof FinoraApiError ? err.message : 'Unable to remove custom background image.';
  } finally {
    removingImage.value = false;
  }
}

async function applyChanges(): Promise<void> {
  savingTheme.value = true;
  uploadError.value = null;

  try {
    let nextImageUrl: string | null | undefined = undefined;

    if (pendingImageFile.value) {
      uploadingImage.value = true;
      const formData = new FormData();
      formData.append('image', pendingImageFile.value);
      await apiClient.post('/profile/theme-background', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      // Keep the freshly uploaded image active as our persisted blob URL
      nextImageUrl = localPreviewUrl.value;
      localPreviewUrl.value = null;
      pendingImageFile.value = null;
      draftCustom.value = {
        ...draftCustom.value,
        hasCustomImage: true,
        customImageVersion: Date.now(),
      };
      uploadingImage.value = false;
    }

    uiStore.applyThemeConfig(draftTheme.value, draftCustom.value, nextImageUrl);

    if (authStore.isAuthenticated) {
      await apiClient.patch('/settings', {
        theme_preference: draftTheme.value,
      });
      if (authStore.user?.settings) {
        authStore.setUser({
          ...authStore.user,
          settings: {
            ...authStore.user.settings,
            theme_preference: draftTheme.value,
          },
        });
      }
    }

    emit('theme-applied', draftTheme.value);
    toastStore.success('Theme preferences applied and saved.');
  } catch (err: unknown) {
    uploadError.value =
      err instanceof FinoraApiError ? err.message : 'Unable to save theme configuration.';
    toastStore.error(uploadError.value);
  } finally {
    uploadingImage.value = false;
    savingTheme.value = false;
  }
}

function cancelChanges(): void {
  pendingImageFile.value = null;
  clearLocalPreviewUrl();
  uploadError.value = null;
  draftTheme.value = uiStore.theme;
  draftCustom.value = cloneCustom(uiStore.customTheme);
  uiStore.cancelThemePreview();
}

async function resetToDefault(): Promise<void> {
  pendingImageFile.value = null;
  clearLocalPreviewUrl();
  uploadError.value = null;
  draftTheme.value = 'theme1';
  draftCustom.value = {
    ...DEFAULT_CUSTOM_THEME,
    colors: [...DEFAULT_CUSTOM_THEME.colors],
    hasCustomImage: uiStore.customTheme.hasCustomImage,
    customImageVersion: uiStore.customTheme.customImageVersion,
  };
  pushLivePreview();
}

watch(
  () => [uiStore.theme, uiStore.customTheme],
  () => {
    if (!isDirty.value) {
      draftTheme.value = uiStore.theme;
      draftCustom.value = cloneCustom(uiStore.customTheme);
    }
  },
  { deep: true },
);

onMounted(() => {
  if (authStore.isAuthenticated && !uiStore.customImageLoaded) {
    void uiStore.loadCustomBackgroundImage();
  }
});

onBeforeUnmount(() => {
  clearLocalPreviewUrl();
  uiStore.cancelThemePreview();
});
</script>

<template>
  <section
    class="space-y-5"
    aria-label="Theme Studio"
    data-testid="theme-studio-panel"
  >
    <!-- Header + Exact Two-Section Switcher (Presets | Custom Studio) -->
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--fin-border-subtle)] pb-4">
      <div>
        <h2 class="text-base font-semibold text-[var(--fin-text-primary)]">
          Theme Studio
        </h2>
        <p class="mt-0.5 text-xs text-[var(--fin-text-muted)]">
          Curated dark Gaussian textures, live glass blur, custom background imagery, and palette art.
        </p>
      </div>

      <div
        role="tablist"
        aria-label="Theme settings sections"
        class="inline-flex rounded-lg border border-[var(--fin-border-subtle)] bg-black/25 p-1"
      >
        <button
          type="button"
          role="tab"
          :aria-selected="activeSection === 'presets'"
          data-testid="theme-tab-presets"
          :class="[
            'rounded-md px-3.5 py-1.5 text-xs font-medium transition-colors',
            activeSection === 'presets'
              ? 'bg-sky-500/25 text-sky-200 ring-1 ring-sky-400/50'
              : 'text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
          ]"
          @click="activeSection = 'presets'"
        >
          Presets
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="activeSection === 'studio'"
          data-testid="theme-tab-studio"
          :class="[
            'rounded-md px-3.5 py-1.5 text-xs font-medium transition-colors',
            activeSection === 'studio'
              ? 'bg-sky-500/25 text-sky-200 ring-1 ring-sky-400/50'
              : 'text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
          ]"
          @click="activeSection = 'studio'"
        >
          Custom Studio
        </button>
      </div>
    </div>

    <!-- Live Interactive Preview Strip -->
    <div
      class="relative overflow-hidden rounded-xl border border-[var(--fin-border-strong)] p-4 transition-all"
      data-testid="theme-live-preview"
    >
      <div
        :class="['pointer-events-none absolute -inset-8 transition-all', previewStageClass]"
        :style="{
          ...(previewStageStyle ?? {}),
          filter: `blur(${draftCustom.blurPx}px)`,
        }"
        aria-hidden="true"
      />
      <div class="relative z-10 flex flex-wrap items-center justify-between gap-3">
        <div
          class="fin-glass flex items-center gap-3 rounded-lg border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] px-3.5 py-2.5 shadow-sm"
        >
          <span class="flex h-8 w-8 items-center justify-center rounded-md bg-sky-500/20 text-sky-300">
            <i
              class="zmdi zmdi-palette text-base"
              aria-hidden="true"
            />
          </span>
          <div>
            <p class="text-[11px] font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
              Live Glass Preview
            </p>
            <p class="text-sm font-semibold text-[var(--fin-text-primary)]">
              {{ activePresetName }}
            </p>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <span
            class="fin-glass rounded-full border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] px-2.5 py-1 text-[11px] font-medium text-[var(--fin-text-secondary)]"
          >
            Blur: {{ draftCustom.blurPx }}px
          </span>
          <span
            v-if="isDirty"
            class="rounded-full border border-amber-400/40 bg-amber-500/20 px-2.5 py-1 text-[11px] font-medium text-amber-200"
          >
            Previewing unsaved changes
          </span>
          <span
            v-else
            class="rounded-full border border-emerald-400/35 bg-emerald-500/15 px-2.5 py-1 text-[11px] font-medium text-emerald-200"
          >
            Active theme
          </span>
        </div>
      </div>
    </div>

    <!-- SECTION 1: PRESETS (Curated Gaussian Texture Library) -->
    <div
      v-if="activeSection === 'presets'"
      role="tabpanel"
      aria-label="Gaussian Texture Presets"
      class="space-y-3"
      data-testid="theme-presets-section"
    >
      <div class="flex items-center justify-between">
        <p class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
          Gaussian Texture Collection
        </p>
        <p class="text-xs text-[var(--fin-text-muted)]">
          Select any texture to preview live
        </p>
      </div>

      <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <button
          v-for="preset in GAUSSIAN_PRESETS"
          :key="preset.id"
          type="button"
          :aria-pressed="draftTheme === preset.id"
          :data-testid="`preset-card-${preset.id}`"
          :class="[
            'group relative flex flex-col overflow-hidden rounded-xl border text-left transition-all',
            draftTheme === preset.id
              ? 'border-sky-400 ring-2 ring-sky-400/50 shadow-lg'
              : 'border-[var(--fin-border-subtle)] hover:border-[var(--fin-border-strong)]',
          ]"
          @click="selectPreset(preset.id)"
        >
          <!-- Visual Gaussian Texture Preview -->
          <div :class="['bg-theme relative h-24 w-full p-2.5', preset.className]">
            <!-- Mini frosted glass surface inside preview -->
            <div
              class="fin-glass flex h-full flex-col justify-between rounded-md border border-white/15 bg-black/25 p-2"
            >
              <div class="flex items-center justify-between">
                <span class="rounded bg-white/15 px-1.5 py-0.5 text-[10px] font-medium text-white/90">
                  {{ preset.mood }}
                </span>
                <span
                  v-if="draftTheme === preset.id"
                  class="flex h-5 w-5 items-center justify-center rounded-full bg-sky-500 text-[11px] font-bold text-white shadow"
                  aria-label="Selected preset"
                >
                  ✓
                </span>
              </div>
              <div class="space-y-1">
                <div class="h-1.5 w-16 rounded-full bg-white/50" />
                <div class="h-1 w-10 rounded-full bg-white/25" />
              </div>
            </div>
          </div>

          <!-- Clean Descriptive Name & Subtitle -->
          <div class="flex flex-1 flex-col justify-center bg-black/30 px-3 py-2.5">
            <span class="text-sm font-semibold text-[var(--fin-text-primary)]">
              {{ preset.name }}
            </span>
            <span class="mt-0.5 text-[11px] text-[var(--fin-text-muted)]">
              {{ preset.subtitle }}
            </span>
          </div>
        </button>
      </div>
    </div>

    <!-- SECTION 2: CUSTOM STUDIO -->
    <div
      v-else
      role="tabpanel"
      aria-label="Custom Studio"
      class="space-y-5"
      data-testid="theme-custom-studio-section"
    >
      <!-- A. Main Glass Blur Control -->
      <div class="rounded-xl border border-[var(--fin-border-subtle)] bg-black/20 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-[var(--fin-text-primary)]">
              Glass Blur Intensity
            </h3>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Applies consistently across Gaussian presets, custom art patterns, and uploaded images.
            </p>
          </div>
          <span
            class="fin-tabular rounded-md border border-sky-400/40 bg-sky-500/15 px-2.5 py-1 text-xs font-semibold text-sky-200"
            data-testid="glass-blur-value"
          >
            {{ draftCustom.blurPx }}px
          </span>
        </div>

        <div class="mt-3.5 space-y-2">
          <input
            id="theme-glass-blur-slider"
            type="range"
            min="0"
            max="32"
            step="1"
            :value="draftCustom.blurPx"
            aria-label="Glass blur intensity in pixels"
            data-testid="glass-blur-slider"
            class="h-2 w-full cursor-pointer appearance-none rounded-lg bg-white/15 accent-sky-400"
            @input="handleBlurInput"
          >
          <div class="flex justify-between text-[11px] text-[var(--fin-text-muted)]">
            <span>0px (Clear)</span>
            <span>12px (Balanced)</span>
            <span>24px (Frosted)</span>
            <span>32px (Deep Glass)</span>
          </div>
        </div>
      </div>

      <!-- B. Custom Background Image Upload -->
      <div class="rounded-xl border border-[var(--fin-border-subtle)] bg-black/20 p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-[var(--fin-text-primary)]">
              Custom Background Image
            </h3>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Upload PNG, JPG, or WebP (up to 8 MB). Replacing an image automatically cleans up the previous file.
            </p>
          </div>
          <div
            v-if="activeImageUrl"
            class="flex items-center gap-2"
          >
            <FinButton
              size="sm"
              :variant="draftTheme === 'custom' && draftCustom.backgroundSource === 'image' ? 'primary' : 'secondary'"
              @click="useImageSource"
            >
              {{ draftTheme === 'custom' && draftCustom.backgroundSource === 'image' ? 'Image Active' : 'Use Image' }}
            </FinButton>
            <FinButton
              size="sm"
              variant="ghost"
              :loading="removingImage"
              @click="removeCustomImage"
            >
              Remove
            </FinButton>
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-12 sm:items-center">
          <div
            :class="[
              'sm:col-span-7 flex flex-col items-center justify-center rounded-lg border-2 border-dashed px-4 py-5 text-center transition-colors cursor-pointer',
              dragActive
                ? 'border-sky-400 bg-sky-500/15'
                : 'border-[var(--fin-border-strong)] bg-white/5 hover:border-sky-400/70',
            ]"
            @click="fileInputRef?.click()"
            @dragover.prevent="dragActive = true"
            @dragleave.prevent="dragActive = false"
            @drop.prevent="handleDrop"
          >
            <input
              ref="fileInputRef"
              type="file"
              accept="image/png,image/jpeg,image/webp"
              class="hidden"
              data-testid="custom-bg-file-input"
              @change="handleFileInputChange"
            >
            <i
              class="zmdi zmdi-cloud-upload text-2xl text-sky-300"
              aria-hidden="true"
            />
            <p class="mt-1.5 text-xs font-medium text-[var(--fin-text-primary)]">
              Click to choose or drop an image here
            </p>
            <p class="mt-0.5 text-[11px] text-[var(--fin-text-muted)]">
              PNG, JPG, WebP — max 8 MB
            </p>
          </div>

          <div class="sm:col-span-5">
            <div
              v-if="activeImageUrl"
              class="relative h-28 w-full overflow-hidden rounded-lg border border-[var(--fin-border-strong)]"
            >
              <img
                :src="activeImageUrl"
                alt="Custom background preview"
                class="h-full w-full object-cover"
              >
              <div
                class="fin-glass absolute inset-x-2 bottom-2 rounded border border-white/15 bg-black/35 px-2 py-1 text-[11px] text-white/90"
              >
                {{ pendingImageFile ? `Ready to apply: ${pendingImageFile.name}` : 'Saved custom background' }}
              </div>
            </div>
            <div
              v-else
              class="flex h-28 w-full items-center justify-center rounded-lg border border-[var(--fin-border-subtle)] bg-black/25 px-3 text-center text-xs text-[var(--fin-text-muted)]"
            >
              No custom image uploaded yet
            </div>
          </div>
        </div>

        <p
          v-if="uploadError"
          role="alert"
          class="text-xs font-medium text-[var(--fin-danger)]"
        >
          {{ uploadError }}
        </p>
      </div>

      <!-- C. Backdrop Patterns & Art Studio -->
      <div class="rounded-xl border border-[var(--fin-border-subtle)] bg-black/20 p-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-[var(--fin-text-primary)]">
              Backdrop Patterns &amp; Art Studio
            </h3>
            <p class="text-xs text-[var(--fin-text-muted)]">
              Choose 1 to 5 primary colors and explore curated dark-glass compositions tailored to your palette.
            </p>
          </div>
          <div class="flex items-center gap-2">
            <FinButton
              v-if="draftTheme === 'custom' && draftCustom.backgroundSource === 'image'"
              size="sm"
              variant="secondary"
              @click="usePatternSource"
            >
              Switch to Pattern Art
            </FinButton>
            <FinButton
              size="sm"
              variant="secondary"
              data-testid="regenerate-palette-btn"
              @click="regenerateSuggestedPalette"
            >
              <i
                class="zmdi zmdi-refresh me-1"
                aria-hidden="true"
              />
              Explore Suggestions
            </FinButton>
          </div>
        </div>

        <!-- 1. Palette Size Selector (1–5) -->
        <div class="space-y-2">
          <div class="flex items-center justify-between">
            <span class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
              Primary Color Count
            </span>
            <span class="text-xs font-medium text-sky-300">
              {{ paletteStyleLabel }}
            </span>
          </div>
          <div class="grid grid-cols-5 gap-2">
            <button
              v-for="size in PALETTE_SIZES"
              :key="size"
              type="button"
              :aria-pressed="draftCustom.colorCount === size"
              :data-testid="`color-count-${size}`"
              :class="[
                'rounded-lg border py-2 text-xs font-semibold transition-all',
                draftCustom.colorCount === size
                  ? 'border-sky-400 bg-sky-500/20 text-sky-100 ring-1 ring-sky-400/50'
                  : 'border-[var(--fin-border-subtle)] bg-white/5 text-[var(--fin-text-secondary)] hover:border-[var(--fin-border-strong)]',
              ]"
              @click="setColorCount(size)"
            >
              {{ size }} {{ size === 1 ? 'Color' : 'Colors' }}
            </button>
          </div>
        </div>

        <!-- 2. Custom Color Pickers -->
        <div class="space-y-2">
          <span class="block text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Customize Palette Colors
          </span>
          <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-5">
            <label
              v-for="idx in draftCustom.colorCount"
              :key="idx"
              class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-[var(--fin-border-subtle)] bg-white/5 px-2.5 py-2 hover:border-[var(--fin-border-strong)]"
            >
              <input
                type="color"
                :value="draftCustom.colors[idx - 1] ?? '#1e1b4b'"
                :aria-label="`Primary color ${idx}`"
                class="h-7 w-7 shrink-0 cursor-pointer rounded border border-white/20 bg-transparent p-0"
                @input="updateColorAt(idx - 1, ($event.target as HTMLInputElement).value)"
              >
              <div class="min-w-0">
                <p class="text-[11px] font-medium text-[var(--fin-text-secondary)]">
                  Color {{ idx }}
                </p>
                <p class="fin-tabular truncate text-[11px] uppercase text-[var(--fin-text-muted)]">
                  {{ draftCustom.colors[idx - 1] ?? '#1e1b4b' }}
                </p>
              </div>
            </label>
          </div>
        </div>

        <!-- 3. Curated Color Combinations for Selected Size -->
        <div class="space-y-2">
          <span class="block text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
            Suggested Color Combinations
          </span>
          <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
            <button
              v-for="combo in suggestedPalettes"
              :key="combo.id"
              type="button"
              class="flex items-center justify-between gap-3 rounded-lg border border-[var(--fin-border-subtle)] bg-black/25 px-3 py-2.5 text-left transition-all hover:border-sky-400/60 hover:bg-white/5"
              @click="applyCuratedPalette(combo.colors, combo.pattern)"
            >
              <div class="min-w-0">
                <p class="truncate text-xs font-semibold text-[var(--fin-text-primary)]">
                  {{ combo.name }}
                </p>
                <p class="truncate text-[11px] text-[var(--fin-text-muted)]">
                  {{ combo.tagline }}
                </p>
              </div>
              <div class="flex shrink-0 -space-x-1.5">
                <span
                  v-for="(hex, cIdx) in combo.colors"
                  :key="`${combo.id}-${cIdx}`"
                  class="h-5 w-5 rounded-full border border-white/30 shadow-sm"
                  :style="{ backgroundColor: hex }"
                />
              </div>
            </button>
          </div>
        </div>

        <!-- 4. Suggested Artistic Patterns for Selected Palette Size -->
        <div class="space-y-2">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-xs font-medium uppercase tracking-wider text-[var(--fin-text-muted)]">
              Suggested Artistic Patterns
            </span>
            <div
              v-if="currentPatternMeta?.supportsAngle"
              class="flex items-center gap-2 text-xs text-[var(--fin-text-muted)]"
            >
              <label for="pattern-angle-slider">Angle</label>
              <input
                id="pattern-angle-slider"
                type="range"
                min="0"
                max="360"
                step="5"
                :value="draftCustom.angle"
                class="w-24 accent-sky-400"
                @input="handleAngleInput"
              >
              <span class="fin-tabular w-9 text-right text-[var(--fin-text-secondary)]">
                {{ draftCustom.angle }}°
              </span>
            </div>
          </div>

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <button
              v-for="pattern in suggestedPatterns"
              :key="pattern.id"
              type="button"
              :aria-pressed="draftTheme === 'custom' && draftCustom.backgroundSource === 'pattern' && draftCustom.pattern === pattern.id"
              :class="[
                'flex flex-col overflow-hidden rounded-xl border text-left transition-all',
                draftTheme === 'custom' && draftCustom.backgroundSource === 'pattern' && draftCustom.pattern === pattern.id
                  ? 'border-sky-400 ring-2 ring-sky-400/50'
                  : 'border-[var(--fin-border-subtle)] hover:border-[var(--fin-border-strong)]',
              ]"
              @click="selectPattern(pattern.id)"
            >
              <div
                class="h-20 w-full p-2"
                :style="patternPreviewStyle(pattern.id)"
              >
                <div class="fin-glass h-full w-full rounded border border-white/15 bg-black/25 p-2 flex items-end">
                  <span class="text-[11px] font-semibold text-white/95">
                    {{ pattern.label }}
                  </span>
                </div>
              </div>
              <div class="bg-black/30 px-2.5 py-2">
                <p class="text-[11px] leading-snug text-[var(--fin-text-muted)]">
                  {{ pattern.description }}
                </p>
              </div>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- D. Sticky Action Bar: Reset / Cancel / Apply -->
    <div
      class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[var(--fin-border-subtle)] bg-black/25 px-4 py-3"
    >
      <FinButton
        type="button"
        variant="ghost"
        size="sm"
        data-testid="theme-reset-btn"
        @click="resetToDefault"
      >
        Reset to Default
      </FinButton>

      <div class="flex items-center gap-2">
        <FinButton
          type="button"
          variant="secondary"
          size="sm"
          :disabled="!isDirty || savingTheme"
          data-testid="theme-cancel-btn"
          @click="cancelChanges"
        >
          Cancel
        </FinButton>
        <FinButton
          type="button"
          variant="primary"
          size="sm"
          :loading="savingTheme || uploadingImage"
          :disabled="!isDirty"
          data-testid="theme-apply-btn"
          @click="applyChanges"
        >
          Apply Theme
        </FinButton>
      </div>
    </div>
  </section>
</template>
