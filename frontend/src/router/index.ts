import { createRouter, createWebHistory } from 'vue-router';

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'home',
      component: () => import('@/modules/dashboard/views/HomePlaceholderView.vue'),
    },
    {
      path: '/system-status',
      name: 'system-status',
      component: () => import('@/modules/dashboard/views/SystemStatusView.vue'),
    },
  ],
});

export default router;
