<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import { RouterLink } from 'vue-router';
import { useEducationStore } from '@/stores/education';

export type InfoTipPlacement = 'top' | 'bottom' | 'left' | 'right';

interface Props {
  title?: string;
  text: string;
  helpSlug?: string;
  placement?: InfoTipPlacement;
  ariaLabel?: string;
  forceShow?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  title: undefined,
  helpSlug: undefined,
  placement: 'top',
  ariaLabel: undefined,
  forceShow: false,
});

const educationStore = useEducationStore();
const tooltipId = useId();
const triggerRef = ref<HTMLButtonElement | null>(null);
const popoverRef = ref<HTMLDivElement | null>(null);
const isOpen = ref<boolean>(false);
const pinnedByClick = ref<boolean>(false);
const suppressNextFocusOpen = ref<boolean>(false);
const coords = ref<{ top: number; left: number }>({ top: 0, left: 0 });
let closeTimer: ReturnType<typeof setTimeout> | null = null;

const visible = computed<boolean>(() => props.forceShow || educationStore.showInfoTips);

const computedAriaLabel = computed<string>(
  () => props.ariaLabel ?? (props.title ? `Help: ${props.title}` : 'More information'),
);

function clearCloseTimer(): void {
  if (closeTimer !== null) {
    clearTimeout(closeTimer);
    closeTimer = null;
  }
}

function updatePosition(): void {
  if (!triggerRef.value || typeof window === 'undefined') {
    return;
  }
  const rect = triggerRef.value.getBoundingClientRect();
  const popWidth = popoverRef.value?.offsetWidth ?? 260;
  const popHeight = popoverRef.value?.offsetHeight ?? 96;
  const margin = 10;
  const vw = window.innerWidth;
  const vh = window.innerHeight;

  let top = rect.top - popHeight - 8;
  let left = rect.left + rect.width / 2 - popWidth / 2;

  if (props.placement === 'bottom' || top < margin) {
    top = rect.bottom + 8;
  }
  if (props.placement === 'left') {
    top = rect.top + rect.height / 2 - popHeight / 2;
    left = rect.left - popWidth - 8;
  } else if (props.placement === 'right') {
    top = rect.top + rect.height / 2 - popHeight / 2;
    left = rect.right + 8;
  }

  // Clamp strictly within viewport boundaries (safe on 390px mobile screens)
  left = Math.max(margin, Math.min(vw - popWidth - margin, left));
  top = Math.max(margin, Math.min(vh - popHeight - margin, top));

  coords.value = { top: Math.round(top), left: Math.round(left) };
}

function openPopover(): void {
  clearCloseTimer();
  isOpen.value = true;
  void nextTick(() => {
    updatePosition();
  });
}

function scheduleClose(): void {
  if (pinnedByClick.value) {
    return;
  }
  clearCloseTimer();
  closeTimer = setTimeout(() => {
    isOpen.value = false;
  }, 130);
}

function closePopover(): void {
  clearCloseTimer();
  pinnedByClick.value = false;
  isOpen.value = false;
}

function handleTriggerClick(): void {
  if (isOpen.value && pinnedByClick.value) {
    closePopover();
  } else {
    pinnedByClick.value = true;
    openPopover();
  }
}

function handleDocumentClick(event: MouseEvent): void {
  if (!isOpen.value) {
    return;
  }
  const target = event.target as Node | null;
  if (
    target &&
    !triggerRef.value?.contains(target) &&
    !popoverRef.value?.contains(target)
  ) {
    closePopover();
  }
}

function handleFocus(): void {
  if (suppressNextFocusOpen.value) {
    suppressNextFocusOpen.value = false;
    return;
  }
  openPopover();
}

function handleKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && isOpen.value) {
    closePopover();
    suppressNextFocusOpen.value = true;
    triggerRef.value?.focus();
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick);
  document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  clearCloseTimer();
  document.removeEventListener('click', handleDocumentClick);
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <span
    v-if="visible"
    class="inline-flex items-center align-middle"
  >
    <button
      ref="triggerRef"
      type="button"
      class="inline-flex h-4 w-4 items-center justify-center rounded-full text-[var(--fin-text-muted)] transition-colors hover:bg-white/10 hover:text-sky-300 focus-visible:text-sky-300"
      :aria-label="computedAriaLabel"
      :aria-expanded="isOpen"
      :aria-describedby="isOpen ? tooltipId : undefined"
      data-testid="fin-info-tip-trigger"
      @mouseenter="openPopover"
      @mouseleave="scheduleClose"
      @focus="handleFocus"
      @blur="scheduleClose"
      @click.stop="handleTriggerClick"
    >
      <i
        class="zmdi zmdi-info-outline text-[14px] leading-none"
        aria-hidden="true"
      />
    </button>

    <Teleport to="body">
      <div
        v-if="isOpen"
        :id="tooltipId"
        ref="popoverRef"
        role="tooltip"
        data-testid="fin-info-tip-popover"
        class="fin-glass fixed z-[var(--fin-z-tooltip)] w-64 max-w-[calc(100vw-20px)] rounded-lg border border-[var(--fin-border-strong)] bg-[rgba(10,15,28,0.94)] p-3 text-left text-xs text-[var(--fin-text-secondary)] shadow-xl"
        :style="{ top: `${coords.top}px`, left: `${coords.left}px` }"
        @mouseenter="clearCloseTimer"
        @mouseleave="scheduleClose"
      >
        <p
          v-if="props.title"
          class="mb-1 text-xs font-semibold text-[var(--fin-text-primary)]"
        >
          {{ props.title }}
        </p>
        <p class="leading-relaxed">
          {{ props.text }}
        </p>
        <div
          v-if="props.helpSlug"
          class="mt-2 border-t border-[var(--fin-border-subtle)] pt-1.5"
        >
          <RouterLink
            :to="`/help/${props.helpSlug}`"
            class="inline-flex items-center gap-1 text-[11px] font-medium text-sky-300 hover:text-sky-200 hover:underline"
            data-testid="fin-info-tip-link"
            @click="closePopover"
          >
            <span>Learn more</span>
            <span aria-hidden="true">→</span>
          </RouterLink>
        </div>
      </div>
    </Teleport>
  </span>
</template>
