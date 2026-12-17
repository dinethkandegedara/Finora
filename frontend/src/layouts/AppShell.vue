<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import AppFooter from '@/layouts/AppFooter.vue';
import AppSidebar from '@/layouts/AppSidebar.vue';
import AppTopbar from '@/layouts/AppTopbar.vue';
import BackToTopButton from '@/layouts/BackToTopButton.vue';
import TransactionEntryDrawer from '@/modules/transactions/components/TransactionEntryDrawer.vue';
import { useAuthStore } from '@/stores/auth';
import { useAutomationStore } from '@/stores/automation';
import { useTransactionsStore } from '@/stores/transactions';
import { useUiStore } from '@/stores/ui';
import type { ExperienceMode } from '@/types/money';

const props = withDefaults(
  defineProps<{
    pageTitle?: string;
    pageSubtitle?: string;
    sandboxBanner?: boolean;
    experienceMode?: ExperienceMode;
    userName?: string;
    userEmail?: string;
    unreadCount?: number;
  }>(),
  {
    pageTitle: '',
    pageSubtitle: '',
    sandboxBanner: false,
    experienceMode: undefined,
    userName: undefined,
    userEmail: undefined,
    unreadCount: 0,
  },
);

const emit = defineEmits<{
  (e: 'open-quick-add'): void;
  (e: 'open-search'): void;
  (e: 'logout'): void;
}>();

const router = useRouter();
const authStore = useAuthStore();
const automationStore = useAutomationStore();
const transactionsStore = useTransactionsStore();
const uiStore = useUiStore();
const scrolled = ref(false);

function handleOpenQuickAdd(): void {
  emit('open-quick-add');
  transactionsStore.openCreateDrawer();
}

const resolvedUserName = computed<string>(() => props.userName ?? authStore.user?.name ?? 'Finora User');
const resolvedUserEmail = computed<string>(() => props.userEmail ?? authStore.user?.email ?? 'account@finora.local');
const resolvedExperienceMode = computed<ExperienceMode>(
  () => props.experienceMode ?? authStore.experienceMode,
);

async function handleLogout(): Promise<void> {
  emit('logout');
  if (authStore.isAuthenticated) {
    await authStore.logout();
    if (router.hasRoute('login')) {
      await router.push({ name: 'login' });
    }
  }
}

function handleScroll(): void {
  scrolled.value = window.scrollY > 60;
}

function handleToggleSidebar(): void {
  if (typeof window !== 'undefined' && window.innerWidth < 1024) {
    uiStore.toggleMobileSidebar();
  } else {
    uiStore.toggleSidebar();
  }
}

function handleKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && uiStore.mobileSidebarOpen) {
    uiStore.toggleMobileSidebar(false);
  }
}

onMounted(() => {
  window.addEventListener('scroll', handleScroll, { passive: true });
  document.addEventListener('keydown', handleKeydown);
  handleScroll();
  if (authStore.isAuthenticated && uiStore.customTheme.hasCustomImage && !uiStore.customImageLoaded) {
    void uiStore.loadCustomBackgroundImage();
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleScroll);
  document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <div
    id="wrapper"
    :class="['flex min-h-screen flex-col', uiStore.sidebarCollapsed ? 'toggled' : '']"
  >
    <a
      href="#main-content"
      class="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[var(--fin-z-tooltip)] focus:rounded focus:bg-sky-600 focus:px-3 focus:py-2 focus:text-sm focus:font-medium focus:text-white"
    >
      Skip to main content
    </a>

    <AppSidebar
      :collapsed="uiStore.sidebarCollapsed"
      :mobile-open="uiStore.mobileSidebarOpen"
      :experience-mode="resolvedExperienceMode"
      @close-mobile="uiStore.toggleMobileSidebar(false)"
    />

    <div
      v-if="uiStore.mobileSidebarOpen"
      class="overlay fixed inset-0 z-[var(--fin-z-backdrop)] bg-black/50 lg:hidden"
      data-testid="mobile-sidebar-overlay"
      aria-hidden="true"
      @click="uiStore.toggleMobileSidebar(false)"
    />

    <AppTopbar
      :scrolled="scrolled"
      :user-name="resolvedUserName"
      :user-email="resolvedUserEmail"
      :unread-count="props.unreadCount || automationStore.unreadCount"
      @toggle-sidebar="handleToggleSidebar"
      @open-quick-add="handleOpenQuickAdd"
      @open-search="emit('open-search')"
      @logout="handleLogout"
    >
      <template #quick-add>
        <slot name="quick-add" />
      </template>
      <template #notifications>
        <slot name="notifications" />
      </template>
      <template #language>
        <slot name="language" />
      </template>
    </AppTopbar>

    <div
      :class="[
        'flex flex-1 flex-col pt-[60px] transition-all duration-200',
        uiStore.sidebarCollapsed ? 'lg:ms-0' : 'lg:ms-[250px]',
      ]"
    >
      <div
        v-if="props.sandboxBanner"
        role="status"
        class="border-b border-amber-400/40 bg-amber-500/20 px-4 py-2 text-center text-xs font-semibold tracking-wide text-[var(--fin-warning)]"
      >
        SANDBOX MODE — Changes here never affect real balances
      </div>

      <main
        id="main-content"
        class="flex-1 p-4 sm:p-6"
      >
        <div
          v-if="props.pageTitle || $slots['header-actions']"
          class="mb-5 flex flex-wrap items-center justify-between gap-3"
        >
          <h1
            v-if="props.pageTitle"
            class="text-xl font-bold tracking-tight text-[var(--fin-text-primary)]"
          >
            {{ props.pageTitle }}
          </h1>
          <div class="flex items-center gap-2">
            <slot name="header-actions" />
          </div>
        </div>

        <slot />
      </main>

      <AppFooter />
    </div>

    <TransactionEntryDrawer />
    <BackToTopButton />
  </div>
</template>
