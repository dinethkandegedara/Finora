import type { ExperienceMode } from '@/types/money';

export interface NavItem {
  key: string;
  label: string;
  icon: string;
  to?: string;
  minTier: ExperienceMode;
  implemented?: boolean;
}

export interface NavGroup {
  key: string;
  label: string;
  items: NavItem[];
}

export const SIDEBAR_NAV_GROUPS: NavGroup[] = [
  {
    key: 'core',
    label: 'Core',
    items: [
      { key: 'dashboard', label: 'Dashboard', icon: 'zmdi zmdi-view-dashboard', to: '/', minTier: 'essential', implemented: true },
      { key: 'accounts', label: 'Accounts', icon: 'zmdi zmdi-balance-wallet', to: '/accounts', minTier: 'essential', implemented: true },
      { key: 'transactions', label: 'Transactions', icon: 'zmdi zmdi-swap', to: '/transactions', minTier: 'essential', implemented: true },
      { key: 'calendar', label: 'Financial Calendar', icon: 'zmdi zmdi-calendar', to: '/calendar', minTier: 'essential', implemented: true },
    ],
  },
  {
    key: 'cashflow',
    label: 'Cash Flow & Control',
    items: [
      { key: 'income', label: 'Income', icon: 'zmdi zmdi-trending-up', to: '/income', minTier: 'essential', implemented: true },
      { key: 'expenses', label: 'Expenses & Subscriptions', icon: 'zmdi zmdi-shopping-cart', to: '/expenses', minTier: 'essential', implemented: true },
      { key: 'budgets', label: 'Budgets', icon: 'zmdi zmdi-chart-donut', to: '/budgets', minTier: 'essential', implemented: true },
      { key: 'goals', label: 'Savings & Goals', icon: 'zmdi zmdi-flag', to: '/goals', minTier: 'essential', implemented: true },
    ],
  },
  {
    key: 'wealth',
    label: 'Wealth & Debt',
    items: [
      { key: 'liabilities', label: 'Liabilities & Gold Pawn', icon: 'zmdi zmdi-balance', to: '/liabilities', minTier: 'balanced', implemented: true },
      { key: 'assets', label: 'Assets & Net Worth', icon: 'zmdi zmdi-layers', to: '/assets', minTier: 'balanced', implemented: true },
      { key: 'planning', label: 'Cash-Flow & What-If', icon: 'zmdi zmdi-compass', to: '/planning', minTier: 'balanced', implemented: true },
    ],
  },
  {
    key: 'work',
    label: 'Work & Records',
    items: [
      { key: 'activities', label: 'Activities & Vehicles', icon: 'zmdi zmdi-car', to: '/activities', minTier: 'advanced', implemented: true },
      { key: 'reports', label: 'Reports & Analytics', icon: 'zmdi zmdi-chart', to: '/reports', minTier: 'essential', implemented: true },
      { key: 'documents', label: 'Document Vault', icon: 'zmdi zmdi-folder-outline', to: '/documents', minTier: 'essential', implemented: true },
    ],
  },
  {
    key: 'system',
    label: 'Intelligence & System',
    items: [
      { key: 'categories', label: 'Categories & Tags', icon: 'zmdi zmdi-label', to: '/categories', minTier: 'essential', implemented: true },
      { key: 'notifications', label: 'Notification Center', icon: 'zmdi zmdi-notifications', to: '/notifications', minTier: 'essential', implemented: true },
      { key: 'automation', label: 'Automation & Rules', icon: 'zmdi zmdi-settings', to: '/automation', minTier: 'essential', implemented: true },
      { key: 'ai', label: 'AI Assistant', icon: 'zmdi zmdi-sparkles', to: '/assistant', minTier: 'essential', implemented: true },
      { key: 'portability', label: 'Data Portability', icon: 'zmdi zmdi-download', to: '/portability', minTier: 'essential', implemented: true },
      { key: 'settings', label: 'Settings', icon: 'zmdi zmdi-tune', to: '/settings/profile', minTier: 'essential', implemented: true },
    ],
  },
];
