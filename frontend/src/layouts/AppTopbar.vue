<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useUiStore } from '@/stores/ui';

const props = withDefaults(
  defineProps<{
    scrolled?: boolean;
    userName?: string;
    userEmail?: string;
    unreadCount?: number;
  }>(),
  {
    scrolled: false,
    userName: 'Finora User',
    userEmail: 'account@finora.local',
    unreadCount: 0,
  },
);

const emit = defineEmits<{
  (e: 'toggle-sidebar'): void;
  (e: 'open-quick-add'): void;
  (e: 'open-search'): void;
  (e: 'logout'): void;
}>();

const uiStore = useUiStore();
const userMenuOpen = ref(false);
const userMenuRef = ref<HTMLElement | null>(null);

function closeMenus(): void {
  userMenuOpen.value = false;
}

function handleDocumentClick(event: MouseEvent): void {
  if (userMenuRef.value && !userMenuRef.value.contains(event.target as Node)) {
    closeMenus();
  }
}

function handleKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    closeMenus();
  }
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick);
  document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick);
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <header
    :class="[
      'topbar-nav fixed top-0 end-0 start-0 z-[var(--fin-z-topbar)] h-[60px] border-b border-[var(--fin-border-subtle)] transition-colors duration-200',
      uiStore.sidebarCollapsed ? 'lg:start-0' : 'lg:start-[250px]',
      props.scrolled
        ? 'bg-[var(--fin-bg-topbar-scrolled)] shadow-md backdrop-blur-md'
        : 'bg-[var(--fin-bg-card)] backdrop-blur-sm',
    ]"
  >
    <div class="flex h-full items-center justify-between gap-2 px-3 sm:px-5">
      <div class="flex items-center gap-2 sm:gap-3">
        <button
          type="button"
          class="rounded p-2 text-[var(--fin-text-primary)] hover:bg-[var(--fin-bg-card-hover)]"
          aria-label="Toggle navigation sidebar"
          :aria-expanded="!uiStore.sidebarCollapsed || uiStore.mobileSidebarOpen"
          aria-controls="sidebar-wrapper"
          @click="emit('toggle-sidebar')"
        >
          <span
            class="block h-0.5 w-5 bg-current mb-1"
            aria-hidden="true"
          />
          <span
            class="block h-0.5 w-5 bg-current mb-1"
            aria-hidden="true"
          />
          <span
            class="block h-0.5 w-5 bg-current"
            aria-hidden="true"
          />
        </button>

        <button
          type="button"
          class="hidden items-center gap-2 rounded border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-input)] px-3 py-1.5 text-sm text-[var(--fin-text-muted)] hover:border-[var(--fin-border-strong)] sm:inline-flex"
          aria-label="Open global search"
          @click="emit('open-search')"
        >
          <span>Search Finora...</span>
          <kbd class="rounded border border-[var(--fin-border-subtle)] px-1.5 text-[11px]">Ctrl+K</kbd>
        </button>
      </div>

      <div class="flex items-center gap-1.5 sm:gap-2.5">
        <slot name="quick-add">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded bg-sky-600 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-sky-500 sm:px-3 sm:text-sm"
            aria-label="Add new transaction"
            @click="emit('open-quick-add')"
          >
            <span aria-hidden="true">+</span>
            <span class="hidden sm:inline">Transaction</span>
          </button>
        </slot>

        <button
          type="button"
          class="rounded p-2 text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] hover:text-[var(--fin-text-primary)]"
          :aria-label="uiStore.privacyBlur ? 'Show monetary balances' : 'Hide monetary balances'"
          :aria-pressed="uiStore.privacyBlur"
          data-testid="privacy-blur-toggle"
          @click="uiStore.togglePrivacyBlur()"
        >
          <span aria-hidden="true">{{ uiStore.privacyBlur ? '🙈' : '👁' }}</span>
        </button>

        <slot name="notifications">
          <button
            type="button"
            class="relative rounded p-2 text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-card-hover)] hover:text-[var(--fin-text-primary)]"
            aria-label="View notifications"
          >
            <span aria-hidden="true">🔔</span>
            <span
              v-if="props.unreadCount > 0"
              class="absolute end-1 top-1 flex h-4 min-w-[1rem] items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white"
            >
              {{ props.unreadCount }}
            </span>
          </button>
        </slot>

        <slot name="language" />

        <div
          ref="userMenuRef"
          class="relative"
        >
          <button
            type="button"
            class="flex items-center gap-2 rounded-full border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-hover)] px-2.5 py-1 text-sm text-[var(--fin-text-primary)]"
            aria-label="Open user profile menu"
            :aria-expanded="userMenuOpen"
            data-testid="user-menu-toggle"
            @click.stop="userMenuOpen = !userMenuOpen"
          >
            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-sky-600 text-xs font-bold text-white">
              {{ props.userName.charAt(0).toUpperCase() }}
            </span>
            <span class="hidden max-w-[110px] truncate md:inline">{{ props.userName }}</span>
          </button>

          <div
            v-if="userMenuOpen"
            role="menu"
            data-testid="user-menu-dropdown"
            class="fin-card absolute end-0 mt-2 w-56 rounded p-2 shadow-[var(--fin-shadow-drawer)] backdrop-blur-md"
          >
            <div class="border-b border-[var(--fin-border-subtle)] px-3 py-2">
              <p class="truncate text-sm font-medium text-[var(--fin-text-primary)]">
                {{ props.userName }}
              </p>
              <p class="truncate text-xs text-[var(--fin-text-muted)]">
                {{ props.userEmail }}
              </p>
            </div>
            <div class="mt-1 space-y-0.5">
              <RouterLink
                to="/settings/profile"
                role="menuitem"
                class="flex w-full items-center rounded px-3 py-2 text-start text-sm text-[var(--fin-text-primary)] hover:bg-[var(--fin-bg-card-hover)]"
                @click="closeMenus()"
              >
                Profile &amp; Settings
              </RouterLink>
              <button
                type="button"
                role="menuitem"
                class="flex w-full items-center rounded px-3 py-2 text-start text-sm text-rose-400 hover:bg-[var(--fin-bg-card-hover)]"
                @click="
                  closeMenus();
                  emit('logout');
                "
              >
                Logout
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </header>
</template>
