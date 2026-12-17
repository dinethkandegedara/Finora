import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type {
  AutomationRuleItem,
  FinancialAlertItem,
  NotificationPreferenceItem,
  ScheduledReportSubscriptionItem,
} from '@/types/automation';

export const useAutomationStore = defineStore('automation', () => {
  const alerts = ref<FinancialAlertItem[]>([]);
  const unreadCount = ref(0);
  const preferences = ref<NotificationPreferenceItem[]>([]);
  const rules = ref<AutomationRuleItem[]>([]);
  const subscriptions = ref<ScheduledReportSubscriptionItem[]>([]);
  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchNotifications(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<{ data: FinancialAlertItem[]; meta?: { unread_count: number } }>('/notifications');
      alerts.value = res.data.data ?? [];
      unreadCount.value = res.data.meta?.unread_count ?? 0;
    } catch {
      error.value = 'Unable to load notifications.';
    } finally {
      loading.value = false;
    }
  }

  async function markRead(id: number): Promise<void> {
    await apiClient.post(`/notifications/${id}/read`);
    const item = alerts.value.find((a) => a.id === id);
    if (item && !item.read_at) {
      item.read_at = new Date().toISOString();
      unreadCount.value = Math.max(0, unreadCount.value - 1);
    }
  }

  async function markAllRead(): Promise<void> {
    await apiClient.post('/notifications/read-all');
    const now = new Date().toISOString();
    alerts.value.forEach((a) => {
      if (!a.read_at) a.read_at = now;
    });
    unreadCount.value = 0;
  }

  async function dispatchReminders(): Promise<number> {
    const res = await apiClient.post<{ data: { dispatched_count: number } }>('/notifications/dispatch-reminders');
    await fetchNotifications();
    return res.data.data?.dispatched_count ?? 0;
  }

  async function fetchPreferences(): Promise<void> {
    const res = await apiClient.get<{ data: NotificationPreferenceItem[] }>('/notifications/preferences');
    preferences.value = res.data.data ?? [];
  }

  async function fetchRulesAndSubscriptions(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const [rRes, sRes] = await Promise.all([
        apiClient.get<{ data: AutomationRuleItem[] }>('/automation-rules'),
        apiClient.get<{ data: ScheduledReportSubscriptionItem[] }>('/report-subscriptions'),
      ]);
      rules.value = rRes.data.data ?? [];
      subscriptions.value = sRes.data.data ?? [];
    } catch {
      error.value = 'Unable to load automation rules.';
    } finally {
      loading.value = false;
    }
  }

  async function createRule(payload: {
    name: string;
    priority: number;
    conditions_json: { field: string; op: string; value: string }[];
    actions_json: { type: string; category_id?: number; tag_id?: number }[];
  }): Promise<void> {
    const res = await apiClient.post<{ data: AutomationRuleItem }>('/automation-rules', payload);
    rules.value.push(res.data.data);
  }

  async function toggleRule(rule: AutomationRuleItem): Promise<void> {
    const res = await apiClient.patch<{ data: AutomationRuleItem }>(`/automation-rules/${rule.id}`, {
      is_active: !rule.is_active,
    });
    rule.is_active = res.data.data.is_active;
  }

  async function deleteRule(id: number): Promise<void> {
    await apiClient.delete(`/automation-rules/${id}`);
    rules.value = rules.value.filter((r) => r.id !== id);
  }

  async function createSubscription(payload: {
    name: string;
    report_type: string;
    cadence: 'weekly' | 'monthly';
    format: 'csv' | 'pdf';
  }): Promise<void> {
    const res = await apiClient.post<{ data: ScheduledReportSubscriptionItem }>('/report-subscriptions', payload);
    subscriptions.value.unshift(res.data.data);
  }

  async function deleteSubscription(id: number): Promise<void> {
    await apiClient.delete(`/report-subscriptions/${id}`);
    subscriptions.value = subscriptions.value.filter((s) => s.id !== id);
  }

  return {
    alerts,
    unreadCount,
    preferences,
    rules,
    subscriptions,
    loading,
    error,
    fetchNotifications,
    markRead,
    markAllRead,
    dispatchReminders,
    fetchPreferences,
    fetchRulesAndSubscriptions,
    createRule,
    toggleRule,
    deleteRule,
    createSubscription,
    deleteSubscription,
  };
});
