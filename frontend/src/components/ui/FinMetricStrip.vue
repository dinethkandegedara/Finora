<script setup lang="ts">
import { useUiStore } from '@/stores/ui';
import FinInfoTip from './FinInfoTip.vue';
import FinProgressBar from './FinProgressBar.vue';

export interface MetricStripItem {
  id: string;
  label: string;
  value: string;
  deltaText?: string;
  deltaTone?: 'income' | 'expense' | 'neutral' | 'warning';
  iconClass?: string;
  progressPct?: number;
  isMonetary?: boolean;
  helpTitle?: string;
  helpText?: string;
  helpSlug?: string;
}

interface Props {
  items: MetricStripItem[];
}

defineProps<Props>();

const uiStore = useUiStore();

function deltaColorClass(tone?: MetricStripItem['deltaTone']): string {
  switch (tone) {
    case 'income':
      return 'text-[var(--fin-income)]';
    case 'expense':
      return 'text-[var(--fin-expense)]';
    case 'warning':
      return 'text-[var(--fin-warning)]';
    case 'neutral':
    default:
      return 'text-[var(--fin-text-muted)]';
  }
}

function shouldMask(item: MetricStripItem): boolean {
  return uiStore.privacyBlur && item.isMonetary !== false;
}
</script>

<template>
  <section
    class="fin-card overflow-hidden"
    aria-label="Key financial metrics"
  >
    <div class="fin-row-group divide-y divide-[var(--fin-border-subtle)] sm:divide-x sm:divide-y-0">
      <article
        v-for="item in items"
        :key="item.id"
        class="flex flex-col justify-between gap-3 p-5"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <p
              v-if="shouldMask(item)"
              class="fin-tabular fin-privacy-masked text-xl font-semibold tracking-tight text-[var(--fin-text-primary)]"
              aria-label="Balance hidden"
            >
              ••••••
            </p>
            <p
              v-else
              class="fin-tabular truncate text-xl font-semibold tracking-tight text-[var(--fin-text-primary)]"
            >
              {{ item.value }}
            </p>
          </div>
          <span
            v-if="item.iconClass"
            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-[var(--fin-bg-card-hover)] text-base text-[var(--fin-text-secondary)]"
            aria-hidden="true"
          >
            <i :class="item.iconClass" />
          </span>
        </div>

        <FinProgressBar
          v-if="typeof item.progressPct === 'number'"
          :value-pct="item.progressPct"
          :height-px="3"
          :show-overflow="false"
          :label="`${item.label} progress`"
        />

        <div class="flex items-center justify-between gap-2 text-xs">
          <span class="inline-flex min-w-0 items-center gap-1.5 text-[var(--fin-text-secondary)]">
            <span class="truncate">{{ item.label }}</span>
            <FinInfoTip
              v-if="item.helpText"
              :title="item.helpTitle ?? item.label"
              :text="item.helpText"
              :help-slug="item.helpSlug"
            />
          </span>
          <span
            v-if="item.deltaText"
            class="fin-tabular shrink-0 font-medium"
            :class="deltaColorClass(item.deltaTone)"
          >
            {{ item.deltaText }}
          </span>
        </div>
      </article>
    </div>
  </section>
</template>
