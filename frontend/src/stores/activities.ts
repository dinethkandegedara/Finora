import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type {
  ActivityUnitEconomicsPayload,
  IncomeActivityItem,
  VehicleComponentHealthItem,
  VehicleItem,
  VehicleReservePayload,
} from '@/types/activities';

export const useActivitiesStore = defineStore('activities', () => {
  const activities = ref<IncomeActivityItem[]>([]);
  const vehicles = ref<VehicleItem[]>([]);
  const activeEconomics = ref<ActivityUnitEconomicsPayload | null>(null);
  const activeComponentHealth = ref<VehicleComponentHealthItem[]>([]);
  const activeReserve = ref<VehicleReservePayload | null>(null);

  const loading = ref(false);
  const error = ref<string | null>(null);

  async function fetchActivities(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const res = await apiClient.get<ApiSuccessResponse<IncomeActivityItem[]>>('/activities');
      activities.value = res.data.data;
    } catch (err: unknown) {
      error.value = err instanceof Error ? err.message : 'Unable to load activities.';
      throw err;
    } finally {
      loading.value = false;
    }
  }

  async function createActivity(payload: Record<string, unknown>): Promise<void> {
    const res = await apiClient.post<ApiSuccessResponse<IncomeActivityItem>>('/activities', payload);
    activities.value = [res.data.data, ...activities.value];
  }

  async function logSummary(activityId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/activities/${activityId}/summaries`, payload, withIdempotencyKey());
    await fetchActivities();
  }

  async function fetchUnitEconomics(activityId: number): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<ActivityUnitEconomicsPayload>>(
      `/activities/${activityId}/unit-economics`,
    );
    activeEconomics.value = res.data.data;
  }

  async function fetchVehicles(): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<VehicleItem[]>>('/vehicles');
    vehicles.value = res.data.data;
  }

  async function createVehicle(payload: Record<string, unknown>): Promise<void> {
    const res = await apiClient.post<ApiSuccessResponse<VehicleItem>>('/vehicles', payload);
    vehicles.value = [res.data.data, ...vehicles.value];
  }

  async function logOdometer(vehicleId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/vehicles/${vehicleId}/odometer`, payload);
    await fetchVehicles();
  }

  async function logFuel(vehicleId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/vehicles/${vehicleId}/fuel`, payload);
    await fetchVehicles();
  }

  async function upsertComponentRule(vehicleId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/vehicles/${vehicleId}/component-rules`, payload);
    await Promise.all([fetchComponentHealth(vehicleId), fetchReserve(vehicleId)]);
  }

  async function recordService(vehicleId: number, payload: Record<string, unknown>): Promise<void> {
    await apiClient.post(`/vehicles/${vehicleId}/services`, payload, withIdempotencyKey());
    await Promise.all([fetchVehicles(), fetchComponentHealth(vehicleId)]);
  }

  async function fetchComponentHealth(vehicleId: number): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<VehicleComponentHealthItem[]>>(
      `/vehicles/${vehicleId}/component-health`,
    );
    activeComponentHealth.value = res.data.data;
  }

  async function fetchReserve(vehicleId: number): Promise<void> {
    const res = await apiClient.get<ApiSuccessResponse<VehicleReservePayload>>(
      `/vehicles/${vehicleId}/reserve-calculator`,
    );
    activeReserve.value = res.data.data;
  }

  return {
    activities,
    vehicles,
    activeEconomics,
    activeComponentHealth,
    activeReserve,
    loading,
    error,
    fetchActivities,
    createActivity,
    logSummary,
    fetchUnitEconomics,
    fetchVehicles,
    createVehicle,
    logOdometer,
    logFuel,
    upsertComponentRule,
    recordService,
    fetchComponentHealth,
    fetchReserve,
  };
});
