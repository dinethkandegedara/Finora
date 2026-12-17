import { createRouter, createWebHistory } from 'vue-router';
import { registerUnauthorizedHandler } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean;
    guestOnly?: boolean;
    isOnboarding?: boolean;
  }
}

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/modules/identity/views/LoginView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/register',
      name: 'register',
      component: () => import('@/modules/identity/views/RegisterView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/forgot-password',
      name: 'forgot-password',
      component: () => import('@/modules/identity/views/ForgotPasswordView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/reset-password',
      name: 'reset-password',
      component: () => import('@/modules/identity/views/ResetPasswordView.vue'),
      meta: { guestOnly: true },
    },
    {
      path: '/system-status',
      name: 'system-status',
      component: () => import('@/modules/dashboard/views/SystemStatusView.vue'),
    },
    {
      path: '/onboarding',
      name: 'onboarding',
      component: () => import('@/modules/identity/views/OnboardingView.vue'),
      meta: { requiresAuth: true, isOnboarding: true },
    },
    {
      path: '/accounts',
      name: 'accounts.index',
      component: () => import('@/modules/accounts/views/AccountsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/accounts/:id',
      name: 'accounts.detail',
      component: () => import('@/modules/accounts/views/AccountDetailView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/transactions',
      name: 'transactions.index',
      component: () => import('@/modules/transactions/views/TransactionsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/transactions/import',
      name: 'transactions.import',
      component: () => import('@/modules/transactions/views/TransactionImportWizardView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/income',
      name: 'income.index',
      component: () => import('@/modules/income/views/IncomeHubView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/expenses',
      name: 'expenses.index',
      component: () => import('@/modules/expenses/views/ExpensesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/budgets',
      name: 'budgets.index',
      component: () => import('@/modules/budgets/views/BudgetsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/liabilities',
      name: 'liabilities.index',
      component: () => import('@/modules/liabilities/views/LiabilitiesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/liabilities/:id',
      name: 'liabilities.detail',
      component: () => import('@/modules/liabilities/views/LiabilityDetailView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/assets',
      name: 'assets.index',
      component: () => import('@/modules/assets/views/AssetsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/assets/:id',
      name: 'assets.detail',
      component: () => import('@/modules/assets/views/AssetDetailView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/categories',
      name: 'categories.index',
      component: () => import('@/modules/categories/views/CategoriesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/categories/tags',
      name: 'categories.tags',
      component: () => import('@/modules/categories/views/TagsManagerView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/categories/rules',
      name: 'categories.rules',
      component: () => import('@/modules/categories/views/CategorizationRulesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/activities',
      name: 'activities.index',
      component: () => import('@/modules/activities/views/ActivitiesView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/planning',
      name: 'planning.index',
      component: () => import('@/modules/planning/views/PlanningView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/goals',
      name: 'goals.index',
      component: () => import('@/modules/goals/views/GoalsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/goals/:id',
      name: 'goals.detail',
      component: () => import('@/modules/goals/views/GoalDetailView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/calendar',
      name: 'calendar.index',
      component: () => import('@/modules/calendar/views/CalendarView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/settings/profile',
      name: 'settings.profile',
      component: () => import('@/modules/identity/views/ProfileSettingsView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/documents',
      name: 'documents',
      component: () => import('@/modules/documents/views/DocumentsVaultView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/reports',
      name: 'reports',
      component: () => import('@/modules/reports/views/ReportsCenterView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/notifications',
      name: 'notifications',
      component: () => import('@/modules/automation/views/NotificationsCenterView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/automation',
      name: 'automation',
      component: () => import('@/modules/automation/views/AutomationStudioView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/assistant',
      name: 'assistant',
      component: () => import('@/modules/intelligence/views/IntelligenceHubView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/portability',
      name: 'portability',
      component: () => import('@/modules/portability/views/DataPortabilityView.vue'),
      meta: { requiresAuth: true },
    },
    {
      path: '/',
      name: 'home',
      component: () => import('@/modules/dashboard/views/DashboardView.vue'),
      meta: { requiresAuth: true },
    },
  ],
});

router.beforeEach(async (to) => {
  const authStore = useAuthStore();

  if ((to.meta.requiresAuth || to.meta.guestOnly) && !authStore.isHydrated) {
    await authStore.hydrate();
  }

  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return {
      name: 'login',
      query: to.fullPath !== '/' ? { redirect: to.fullPath } : undefined,
    };
  }

  if (to.meta.guestOnly && authStore.isAuthenticated) {
    if (!authStore.onboardingCompleted && router.hasRoute('onboarding')) {
      return { name: 'onboarding' };
    }
    return { name: 'home' };
  }

  if (
    to.meta.requiresAuth &&
    !to.meta.isOnboarding &&
    authStore.isAuthenticated &&
    !authStore.onboardingCompleted &&
    router.hasRoute('onboarding')
  ) {
    return { name: 'onboarding' };
  }

  if (to.meta.isOnboarding && authStore.isAuthenticated && authStore.onboardingCompleted) {
    return { name: 'home' };
  }

  return true;
});

registerUnauthorizedHandler(() => {
  const authStore = useAuthStore();
  authStore.clearSession();
  if (router.currentRoute.value.meta.requiresAuth) {
    void router.push({
      name: 'login',
      query: { redirect: router.currentRoute.value.fullPath },
    });
  }
});

export default router;
