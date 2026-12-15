import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  BalanceOverlayPayload,
  CalendarEventsPayload,
  CalendarUpcomingPayload,
  RecurringScheduleItem,
} from '@/types/calendar';

export const useCalendarStore = defineStore('calendar', () => {
  const eventsPayload = ref<CalendarEventsPayload | null>(null);
  const upcomingQueue = ref<CalendarUpcomingPayload | null>(null);
  const balanceOverlay = ref<BalanceOverlayPayload | null>(null);
  const schedules = ref<RecurringScheduleItem[]>([]);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchEvents(dateFrom: string, dateTo: string, types?: string[]): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<CalendarEventsPayload>>('/calendar/events', {
        params: {
          date_from: dateFrom,
          date_to: dateTo,
          ...(types && types.length > 0 ? { types } : {}),
        },
      });
      eventsPayload.value = res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load calendar events.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function fetchUpcoming(days = 30): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<CalendarUpcomingPayload>>('/calendar/upcoming', {
      params: { days },
    });
    upcomingQueue.value = res.data.data;
  }

  async function fetchBalanceOverlay(dateFrom: string, dateTo: string): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<BalanceOverlayPayload>>('/calendar/balance-overlay', {
      params: { date_from: dateFrom, date_to: dateTo },
    });
    balanceOverlay.value = res.data.data;
  }

  async function fetchSchedules(): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<RecurringScheduleItem[]>>('/recurring-schedules');
    schedules.value = res.data.data;
  }

  async function createSchedule(payload: Record<string, unknown>): Promise<RecurringScheduleItem> {
    const res = await apiClient.post<ApiSuccessResponse<RecurringScheduleItem>>('/recurring-schedules', payload);
    schedules.value = [res.data.data, ...schedules.value];
    return res.data.data;
  }

  async function updateSchedule(id: number, payload: Record<string, unknown>): Promise<RecurringScheduleItem> {
    const res = await apiClient.patch<ApiSuccessResponse<RecurringScheduleItem>>(
      `/recurring-schedules/${id}`,
      payload,
    );
    await fetchSchedules();
    return res.data.data;
  }

  async function pauseSchedule(id: number): Promise<void> {
    await apiClient.post(`/recurring-schedules/${id}/pause`);
    await fetchSchedules();
  }

  async function resumeSchedule(id: number): Promise<void> {
    await apiClient.post(`/recurring-schedules/${id}/resume`);
    await fetchSchedules();
  }

  async function cancelSchedule(id: number): Promise<void> {
    await apiClient.post(`/recurring-schedules/${id}/cancel`);
    await fetchSchedules();
  }

  async function payOccurrence(id: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/schedule-occurrences/${id}/pay`, payload, withIdempotencyKey());
  }

  async function matchOccurrence(id: number, transactionId: number): Promise<void> {
    await apiClient.post(`/schedule-occurrences/${id}/match`, { transaction_id: transactionId });
  }

  async function skipOccurrence(id: number, reason?: string): Promise<void> {
    await apiClient.post(`/schedule-occurrences/${id}/skip`, { reason: reason || null });
  }

  async function snoozeOccurrence(id: number, dueDate: string, notes?: string): Promise<void> {
    await apiClient.post(`/schedule-occurrences/${id}/snooze`, { due_date: dueDate, notes: notes || null });
  }

  return {
    eventsPayload,
    upcomingQueue,
    balanceOverlay,
    schedules,
    loading,
    error,
    fetchEvents,
    fetchUpcoming,
    fetchBalanceOverlay,
    fetchSchedules,
    createSchedule,
    updateSchedule,
    pauseSchedule,
    resumeSchedule,
    cancelSchedule,
    payOccurrence,
    matchOccurrence,
    skipOccurrence,
    snoozeOccurrence,
  };
});
