import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import AppShell from '@/layouts/AppShell.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useUiStore } from '@/stores/ui';

async function createTestRouter() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/', name: 'home', component: { template: '<div>Home</div>' } }],
  });
  await router.push('/');
  await router.isReady();
  return router;
}

describe('Dashtreme Pure Vue 3 AppShell & AuthLayout', () => {
  beforeEach(() => {
    window.localStorage.clear();
    document.body.className = '';
    setActivePinia(createPinia());
  });

  it('toggles desktop sidebar collapse and closes mobile sidebar via overlay click', async () => {
    const router = await createTestRouter();
    const ui = useUiStore();

    Object.defineProperty(window, 'innerWidth', { value: 1440, configurable: true });
    const wrapper = mount(AppShell, {
      props: { pageTitle: 'Dashboard' },
      global: { plugins: [router] },
    });

    await wrapper.find('button[aria-label="Toggle navigation sidebar"]').trigger('click');
    expect(ui.sidebarCollapsed).toBe(true);

    const sidebar = wrapper.find('#sidebar-wrapper');
    expect(sidebar.classes()).toContain('lg:-translate-x-full');
    expect(sidebar.classes()).not.toContain('lg:translate-x-0');

    ui.toggleMobileSidebar(true);
    await wrapper.vm.$nextTick();

    const overlay = wrapper.find('[data-testid="mobile-sidebar-overlay"]');
    expect(overlay.exists()).toBe(true);
    await overlay.trigger('click');
    expect(ui.mobileSidebarOpen).toBe(false);
  });

  it('closes topbar user dropdown and theme drawer when Escape is pressed', async () => {
    const router = await createTestRouter();
    const ui = useUiStore();

    const wrapper = mount(AppShell, {
      props: { pageTitle: 'Accounts', userName: 'Priya', userEmail: 'priya@finora.local' },
      global: { plugins: [router] },
    });

    await wrapper.find('[data-testid="user-menu-toggle"]').trigger('click');
    expect(wrapper.find('[data-testid="user-menu-dropdown"]').exists()).toBe(true);
    expect(wrapper.text()).toContain('Priya');

    await wrapper.find('[data-testid="theme-drawer-toggle"]').trigger('click');
    expect(ui.themeDrawerOpen).toBe(true);

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    await wrapper.vm.$nextTick();

    expect(wrapper.find('[data-testid="user-menu-dropdown"]').exists()).toBe(false);
    expect(ui.themeDrawerOpen).toBe(false);
  });

  it('switches themes via ThemeSwitcherDrawer swatches and toggles privacyBlur', async () => {
    const router = await createTestRouter();
    const ui = useUiStore();

    const wrapper = mount(AppShell, {
      global: { plugins: [router] },
    });

    await wrapper.find('[data-testid="theme-swatch-theme7"]').trigger('click');
    expect(ui.theme).toBe('theme7');
    expect(document.body.className).toBe('bg-theme bg-theme7');

    await wrapper.find('[data-testid="theme-swatch-theme-light"]').trigger('click');
    expect(ui.theme).toBe('theme-light');
    expect(document.body.className).toBe('bg-theme bg-theme-light');

    const blurBtn = wrapper.find('[data-testid="privacy-blur-toggle"]');
    expect(blurBtn.attributes('aria-pressed')).toBe('false');
    await blurBtn.trigger('click');
    expect(ui.privacyBlur).toBe(true);
    expect(blurBtn.attributes('aria-pressed')).toBe('true');
  });

  it('renders AuthLayout with centered card-authentication1 and title', () => {
    const wrapper = mount(AuthLayout, {
      props: { title: 'Sign In', subtitle: 'Manage your finances with clarity' },
      slots: { default: '<form><button type="submit">Login</button></form>' },
    });

    expect(wrapper.find('.card-authentication1').exists()).toBe(true);
    expect(wrapper.text()).toContain('Sign In');
    expect(wrapper.text()).toContain('Login');
  });
});
