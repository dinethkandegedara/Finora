<script setup lang="ts">
import { computed, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import FinBrandLogo from '@/components/ui/FinBrandLogo.vue';
import { SIDEBAR_NAV_GROUPS, type NavItem } from '@/layouts/navigation';
import type { ExperienceMode } from '@/types/money';

const props = withDefaults(
  defineProps<{
    collapsed?: boolean;
    mobileOpen?: boolean;
    experienceMode?: ExperienceMode;
  }>(),
  {
    collapsed: false,
    mobileOpen: false,
    experienceMode: 'essential',
  },
);

const emit = defineEmits<{
  (e: 'close-mobile'): void;
}>();

const route = useRoute();
const showMoreTools = ref(false);

const tierRank: Record<ExperienceMode, number> = {
  essential: 1,
  balanced: 2,
  advanced: 3,
};

function isVisibleByDefault(item: NavItem): boolean {
  return tierRank[item.minTier] <= tierRank[props.experienceMode];
}

const primaryGroups = computed(() =>
  SIDEBAR_NAV_GROUPS.map((group) => ({
    ...group,
    items: group.items.filter(isVisibleByDefault),
  })).filter((group) => group.items.length > 0),
);

const moreToolsItems = computed(() =>
  SIDEBAR_NAV_GROUPS.flatMap((group) => group.items.filter((item) => !isVisibleByDefault(item))),
);

function isActive(to?: string): boolean {
  if (!to) {
    return false;
  }

  return route.path === to || (to !== '/' && route.path.startsWith(`${to}/`));
}
</script>

<template>
  <aside
    id="sidebar-wrapper"
    aria-label="Main navigation"
    :class="[
      'fin-scroll fin-glass fixed top-0 start-0 h-screen w-[250px] overflow-y-auto border-e border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] shadow-[var(--fin-shadow-card)] transition-transform duration-200',
      'z-[var(--fin-z-sidebar)]',
      props.mobileOpen ? 'translate-x-0' : '-translate-x-full',
      props.collapsed ? 'lg:-translate-x-full' : 'lg:translate-x-0',
    ]"
  >
    <div
      class="flex h-[60px] items-center justify-between border-b border-[var(--fin-border-subtle)] px-4"
    >
      <RouterLink
        to="/"
        class="flex items-center gap-2.5 px-1 text-[var(--fin-text-primary)] no-underline"
        aria-label="Finora Home"
        @click="emit('close-mobile')"
      >
        <FinBrandLogo
          variant="mark"
          size="sm"
          alt=""
        />
        <span class="text-[19px] font-semibold tracking-tight leading-none text-[var(--fin-text-primary)]">
          Finora
        </span>
      </RouterLink>

      <button
        type="button"
        class="rounded p-1.5 text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] lg:hidden"
        aria-label="Close navigation menu"
        @click="emit('close-mobile')"
      >
        <span aria-hidden="true">&times;</span>
      </button>
    </div>

    <nav class="px-3 py-4 space-y-5">
      <div
        v-for="group in primaryGroups"
        :key="group.key"
      >
        <p
          class="mb-1.5 px-3 text-[11px] font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]"
        >
          {{ group.label }}
        </p>
        <ul class="space-y-0.5">
          <li
            v-for="item in group.items"
            :key="item.key"
          >
            <RouterLink
              v-if="item.implemented && item.to"
              :to="item.to"
              :class="[
                'flex items-center gap-3 rounded px-3 py-2 text-sm transition-colors',
                isActive(item.to)
                  ? 'bg-[var(--fin-bg-card-hover)] font-medium text-[var(--fin-text-primary)] border-s-2 border-sky-400'
                  : 'text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] hover:text-[var(--fin-text-primary)]',
              ]"
              @click="emit('close-mobile')"
            >
              <i
                :class="[item.icon, 'w-4 text-center opacity-85']"
                aria-hidden="true"
              />
              <span>{{ item.label }}</span>
            </RouterLink>
            <span
              v-else
              class="flex cursor-not-allowed items-center justify-between rounded px-3 py-2 text-sm text-[var(--fin-text-muted)] opacity-75"
              aria-disabled="true"
            >
              <span class="flex items-center gap-3">
                <i
                  :class="[item.icon, 'w-4 text-center opacity-75']"
                  aria-hidden="true"
                />
                <span>{{ item.label }}</span>
              </span>
              <span class="text-[10px] uppercase tracking-wide opacity-75">Soon</span>
            </span>
          </li>
        </ul>
      </div>

      <div
        v-if="moreToolsItems.length > 0"
        class="border-t border-[var(--fin-border-subtle)] pt-3"
      >
        <button
          type="button"
          class="flex w-full items-center justify-between rounded px-3 py-2 text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)]"
          :aria-expanded="showMoreTools"
          aria-controls="more-tools-menu"
          @click="showMoreTools = !showMoreTools"
        >
          <span>More Tools</span>
          <span aria-hidden="true">{{ showMoreTools ? '−' : '+' }}</span>
        </button>

        <ul
          v-show="showMoreTools"
          id="more-tools-menu"
          class="mt-1 space-y-0.5"
        >
          <li
            v-for="item in moreToolsItems"
            :key="item.key"
          >
            <span
              class="flex cursor-not-allowed items-center justify-between rounded px-3 py-2 text-sm text-[var(--fin-text-muted)] opacity-75"
              aria-disabled="true"
            >
              <span class="flex items-center gap-3">
                <i
                  :class="[item.icon, 'w-4 text-center opacity-75']"
                  aria-hidden="true"
                />
                <span>{{ item.label }}</span>
              </span>
              <span class="text-[10px] uppercase tracking-wide opacity-75">Soon</span>
            </span>
          </li>
        </ul>
      </div>
    </nav>
  </aside>
</template>
