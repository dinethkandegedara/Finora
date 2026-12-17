import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import {
  DEFAULT_EDUCATION_STATE,
  type HelpPreferencesState,
  type OnboardingChecklistStepKey,
  type UpdateEducationStatePayload,
  type UserEducationStateData,
  type WalkthroughTourId,
} from '@/types/education';

function cloneDefaults(): UserEducationStateData {
  return {
    onboarding_checklist: {
      dismissed: DEFAULT_EDUCATION_STATE.onboarding_checklist.dismissed,
      steps: { ...DEFAULT_EDUCATION_STATE.onboarding_checklist.steps },
    },
    completed_tours: {
      completed: [],
      skipped: [],
    },
    dismissed_tips: [],
    help_preferences: { ...DEFAULT_EDUCATION_STATE.help_preferences },
    updated_at: null,
  };
}

export const useEducationStore = defineStore('education', () => {
  const state = ref<UserEducationStateData>(cloneDefaults());
  const loaded = ref<boolean>(false);
  const loading = ref<boolean>(false);
  const activeTourId = ref<WalkthroughTourId | null>(null);
  const activeTourStepIndex = ref<number>(0);
  const pausedTour = ref<{ tourId: WalkthroughTourId; stepIndex: number } | null>(null);
  const helpDrawerOpen = ref<boolean>(false);

  const showInfoTips = computed<boolean>(() => state.value.help_preferences.show_info_tips);

  const checklistSteps = computed(() => state.value.onboarding_checklist.steps);
  const checklistDismissed = computed<boolean>(() => state.value.onboarding_checklist.dismissed);

  const checklistCompletedCount = computed<number>(
    () => Object.values(state.value.onboarding_checklist.steps).filter(Boolean).length,
  );
  const checklistTotalCount = computed<number>(
    () => Object.keys(state.value.onboarding_checklist.steps).length,
  );
  const checklistAllComplete = computed<boolean>(
    () => checklistCompletedCount.value >= checklistTotalCount.value,
  );

  async function fetchState(force = false): Promise<UserEducationStateData> {
    if (loaded.value && !force) {
      return state.value;
    }
    loading.value = true;
    try {
      const res = await apiClient.get<ApiSuccessResponse<UserEducationStateData>>('/education/state');
      state.value = res.data.data;
      loaded.value = true;
      return state.value;
    } catch {
      return state.value;
    } finally {
      loading.value = false;
    }
  }

  async function patchState(payload: UpdateEducationStatePayload): Promise<UserEducationStateData> {
    try {
      const res = await apiClient.patch<ApiSuccessResponse<UserEducationStateData>>(
        '/education/state',
        payload,
      );
      state.value = res.data.data;
      loaded.value = true;
      return state.value;
    } catch {
      return state.value;
    }
  }

  async function markChecklistStep(step: OnboardingChecklistStepKey, done = true): Promise<void> {
    state.value = {
      ...state.value,
      onboarding_checklist: {
        ...state.value.onboarding_checklist,
        steps: {
          ...state.value.onboarding_checklist.steps,
          [step]: done,
        },
      },
    };
    await patchState({
      onboarding_checklist: {
        steps: { [step]: done },
      },
    });
  }

  async function dismissChecklist(dismissed = true): Promise<void> {
    state.value = {
      ...state.value,
      onboarding_checklist: {
        ...state.value.onboarding_checklist,
        dismissed,
      },
    };
    await patchState({
      onboarding_checklist: { dismissed },
    });
  }

  async function updateHelpPreferences(patch: Partial<HelpPreferencesState>): Promise<void> {
    state.value = {
      ...state.value,
      help_preferences: {
        ...state.value.help_preferences,
        ...patch,
      },
    };
    await patchState({ help_preferences: patch });
  }

  async function completeTour(tourId: WalkthroughTourId): Promise<void> {
    if (!state.value.completed_tours.completed.includes(tourId)) {
      state.value.completed_tours.completed = [...state.value.completed_tours.completed, tourId];
    }
    state.value.completed_tours.skipped = state.value.completed_tours.skipped.filter(
      (id) => id !== tourId,
    );
    activeTourId.value = null;
    activeTourStepIndex.value = 0;
    pausedTour.value = null;
    await patchState({ complete_tour: tourId });
  }

  async function skipTour(tourId: WalkthroughTourId): Promise<void> {
    if (
      !state.value.completed_tours.skipped.includes(tourId) &&
      !state.value.completed_tours.completed.includes(tourId)
    ) {
      state.value.completed_tours.skipped = [...state.value.completed_tours.skipped, tourId];
    }
    activeTourId.value = null;
    activeTourStepIndex.value = 0;
    pausedTour.value = null;
    await patchState({ skip_tour: tourId });
  }

  function startTour(tourId: WalkthroughTourId, startIndex = 0): void {
    activeTourId.value = tourId;
    activeTourStepIndex.value = startIndex;
    pausedTour.value = null;
  }

  function pauseTour(): void {
    if (activeTourId.value) {
      pausedTour.value = {
        tourId: activeTourId.value,
        stepIndex: activeTourStepIndex.value,
      };
      activeTourId.value = null;
    }
  }

  function resumePausedTour(): void {
    if (pausedTour.value) {
      activeTourId.value = pausedTour.value.tourId;
      activeTourStepIndex.value = pausedTour.value.stepIndex;
      pausedTour.value = null;
    }
  }

  function setTourStep(index: number): void {
    activeTourStepIndex.value = Math.max(0, index);
  }

  function isTourCompleted(tourId: WalkthroughTourId): boolean {
    return state.value.completed_tours.completed.includes(tourId);
  }

  function isTourSkipped(tourId: WalkthroughTourId): boolean {
    return state.value.completed_tours.skipped.includes(tourId);
  }

  async function resetEducation(): Promise<void> {
    const res = await apiClient.post<ApiSuccessResponse<UserEducationStateData>>('/education/reset');
    state.value = res.data.data;
    loaded.value = true;
    activeTourId.value = null;
    activeTourStepIndex.value = 0;
    pausedTour.value = null;
  }

  function openHelpDrawer(): void {
    helpDrawerOpen.value = true;
  }

  function closeHelpDrawer(): void {
    helpDrawerOpen.value = false;
  }

  function toggleHelpDrawer(): void {
    helpDrawerOpen.value = !helpDrawerOpen.value;
  }

  function resetLocal(): void {
    state.value = cloneDefaults();
    loaded.value = false;
    activeTourId.value = null;
    activeTourStepIndex.value = 0;
    pausedTour.value = null;
    helpDrawerOpen.value = false;
  }

  return {
    state,
    loaded,
    loading,
    activeTourId,
    activeTourStepIndex,
    pausedTour,
    helpDrawerOpen,
    showInfoTips,
    checklistSteps,
    checklistDismissed,
    checklistCompletedCount,
    checklistTotalCount,
    checklistAllComplete,
    fetchState,
    patchState,
    markChecklistStep,
    dismissChecklist,
    updateHelpPreferences,
    completeTour,
    skipTour,
    startTour,
    pauseTour,
    resumePausedTour,
    setTourStep,
    isTourCompleted,
    isTourSkipped,
    resetEducation,
    openHelpDrawer,
    closeHelpDrawer,
    toggleHelpDrawer,
    resetLocal,
  };
});
