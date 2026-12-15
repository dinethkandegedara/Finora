<script setup lang="ts">
import { ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinConfirmDialog,
  FinEmptyState,
  FinMoneyDisplay,
} from '@/components/ui';
import RecurringScheduleModal from '@/modules/calendar/components/RecurringScheduleModal.vue';
import { useCalendarStore } from '@/stores/calendar';
import type { RecurringScheduleItem } from '@/types/calendar';

defineProps<{
  defaultCurrency: string;
}>();

const emit = defineEmits<{
  (e: 'refresh'): void;
}>();

const calendarStore = useCalendarStore();
const showModal = ref(false);
const editingSchedule = ref<RecurringScheduleItem | null>(null);
const cancelTarget = ref<RecurringScheduleItem | null>(null);

function openCreate(): void {
  editingSchedule.value = null;
  showModal.value = true;
}

function openEdit(schedule: RecurringScheduleItem): void {
  editingSchedule.value = schedule;
  showModal.value = true;
}

async function togglePause(schedule: RecurringScheduleItem): Promise<void> {
  if (schedule.status === 'paused') {
    await calendarStore.resumeSchedule(schedule.id);
  } else {
    await calendarStore.pauseSchedule(schedule.id);
  }
  emit('refresh');
}

async function confirmCancel(): Promise<void> {
  if (!cancelTarget.value) return;
  await calendarStore.cancelSchedule(cancelTarget.value.id);
  cancelTarget.value = null;
  emit('refresh');
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h2 class="text-lg font-semibold text-white">Recurring Schedules</h2>
        <p class="text-xs text-white/60">
          Manage recurring bills, income, and reminders with immutable historical versioning.
        </p>
      </div>
      <FinButton
        variant="primary"
        @click="openCreate"
      >
        <i class="zmdi zmdi-plus mr-1" /> New Schedule
      </FinButton>
    </div>

    <div
      v-if="calendarStore.schedules.length > 0"
      class="space-y-3"
    >
      <FinCard
        v-for="schedule in calendarStore.schedules"
        :key="schedule.id"
      >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="text-sm font-semibold text-white">{{ schedule.title }}</h3>
              <FinBadge
                :label="schedule.status"
                :tone="schedule.status === 'active' ? 'income' : schedule.status === 'paused' ? 'warning' : 'neutral'"
              />
              <FinBadge
                v-if="schedule.latest_version"
                :label="schedule.latest_version.recurrence_frequency.replace('_', ' ')"
                tone="transfer"
              />
            </div>
            <p class="mt-1 text-xs capitalize text-white/55">
              {{ schedule.schedule_type.replace('_', ' ') }}
              <span v-if="schedule.latest_version">
                &middot; Effective from {{ schedule.latest_version.effective_from_date }}
              </span>
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <FinMoneyDisplay
              v-if="schedule.latest_version"
              :amount="schedule.latest_version.expected_amount"
              :currency-code="schedule.latest_version.currency_code"
              :color-mode="schedule.direction === 'inflow' ? 'income' : 'expense'"
            />
            <div
              v-if="schedule.status !== 'cancelled'"
              class="flex gap-2"
            >
              <FinButton
                variant="secondary"
                size="sm"
                @click="openEdit(schedule)"
              >
                Edit Future
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="togglePause(schedule)"
              >
                {{ schedule.status === 'paused' ? 'Resume' : 'Pause' }}
              </FinButton>
              <FinButton
                variant="danger"
                size="sm"
                @click="cancelTarget = schedule"
              >
                Cancel
              </FinButton>
            </div>
          </div>
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-calendar-note"
      title="No recurring schedules yet"
      description="Create a recurring bill, salary, rent, or renewal reminder to populate your Financial Calendar."
      action-label="New Schedule"
      @action="openCreate"
    />

    <RecurringScheduleModal
      :open="showModal"
      :default-currency="defaultCurrency"
      :editing-schedule="editingSchedule"
      @close="showModal = false"
      @saved="emit('refresh')"
    />

    <FinConfirmDialog
      :open="cancelTarget !== null"
      title="Cancel Future Schedule Series?"
      impact-summary="Only future unposted occurrences will be cancelled. All past completed or skipped history will remain intact."
      confirm-label="Cancel Future Series"
      @cancel="cancelTarget = null"
      @confirm="confirmCancel"
    />
  </div>
</template>
