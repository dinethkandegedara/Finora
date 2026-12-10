import { defineStore } from 'pinia';
import { ref } from 'vue';
import type { ThemeId } from '@/types/money';

export const useUiStore = defineStore('ui', () => {
  const theme = ref<ThemeId>('bg-theme1');
  const privacyBlurEnabled = ref<boolean>(false);
  const sidebarCollapsed = ref<boolean>(false);

  function setTheme(nextTheme: ThemeId): void {
    theme.value = nextTheme;
  }

  function togglePrivacyBlur(): void {
    privacyBlurEnabled.value = !privacyBlurEnabled.value;
  }

  function toggleSidebar(): void {
    sidebarCollapsed.value = !sidebarCollapsed.value;
  }

  return {
    theme,
    privacyBlurEnabled,
    sidebarCollapsed,
    setTheme,
    togglePrivacyBlur,
    toggleSidebar,
  };
});
