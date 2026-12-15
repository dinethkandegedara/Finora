<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinEmptyState,
  FinMoneyDisplay,
} from '@/components/ui';
import MatchOccurrenceModal from '@/modules/calendar/components/MatchOccurrenceModal.vue';
import PayOccurrenceModal from '@/modules/calendar/components/PayOccurrenceModal.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useCalendarStore } from '@/stores/calendar';
import type { CalendarEventItem } from '@/types/calendar';

const emit = defineEmits<{
  (e: 'refresh'): void;
}>();

const router = useRouter();
const accountsStore = useAccountsStore();
const calendarStore = useCalendarStore();

const selectedDays = ref(30);
const payTarget = ref<CalendarEventItem | null>(null);
const matchTarget = ref<CalendarEventItem | null>(null);

const overdueItems = computed(() => calendarStore.upcomingQueue?.overdue ?? []);
const upcomingItems = computed(() => calendarStore.upcomingQueue?.upcoming ?? []);

async function changeHorizon(days: number): Promise<void> {
  selectedDays.value = days;
  await calendarStore.fetchUpcoming(days);
}

async function handleSkip(ev: CalendarEventItem): Promise<void> {
  await calendarStore.skipOccurrence(ev.source_id, 'Skipped from action queue');
  await refreshAll();
}

async function handleSnooze(ev: CalendarEventItem): Promise<void> {
  const nextDate = new Date(ev.due_date);
  nextDate.setDate(nextDate.getDate() + 3);
  await calendarStore.snoozeOccurrence(ev.source_id, nextDate.toISOString().slice(0, 10));
  await refreshAll();
}

async function refreshAll(): Promise<void> {
  await Promise.all([
    calendarStore.fetchUpcoming(selectedDays.value),
    accountsStore.fetchAccounts(),
  ]);
  emit('refresh');
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-lg font-semibold text-white">Upcoming Bills &amp; Overdue Action Queue</h2>
        <p class="text-xs text-white/60">
          Confirm payments, match imported bank transactions, snooze, or skip scheduled obligations.
        </p>
      </div>
      <div class="flex gap-2">
        <FinButton
          v-for="d in [7, 30, 90]"
          :key="d"
          :variant="selectedDays === d ? 'primary' : 'secondary'"
          size="sm"
          @click="changeHorizon(d)"
        >
          Next {{ d }} Days
        </FinButton>
      </div>
    </div>

    <!-- Overdue Section -->
    <FinCard
      v-if="overdueItems.length > 0"
      title="Overdue Attention Needed"
      class="border-rose-500/40"
    >
      <div class="space-y-3">
        <div
          v-for="ev in overdueItems"
          :key="ev.event_key"
          class="flex flex-col gap-3 rounded-lg border border-rose-500/25 bg-rose-500/10 p-3 sm:flex-row sm:items-center sm:justify-between"
        >
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-sm font-semibold text-white">{{ ev.title }}</span>
              <FinBadge
                label="Overdue"
                tone="expense"
              />
              <FinBadge
                :label="ev.source_type.replace(/_/g, ' ')"
                tone="neutral"
              />
            </div>
            <p class="mt-0.5 text-xs text-rose-200/80">Was due {{ ev.due_date }}</p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <FinMoneyDisplay
              :amount="ev.expected_amount"
              :currency-code="ev.currency_code"
              :color-mode="ev.direction === 'inflow' ? 'income' : 'expense'"
            />
            <template v-if="ev.source_type === 'schedule_occurrence'">
              <FinButton
                variant="primary"
                size="sm"
                @click="payTarget = ev"
              >
                Pay
              </FinButton>
              <FinButton
                variant="secondary"
                size="sm"
                @click="matchTarget = ev"
              >
                Match
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="handleSnooze(ev)"
              >
                +3d
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="handleSkip(ev)"
              >
                Skip
              </FinButton>
            </template>
            <FinButton
              v-else
              variant="secondary"
              size="sm"
              @click="router.push(ev.action_url)"
            >
              Open Module
            </FinButton>
          </div>
        </div>
      </div>
    </FinCard>

    <!-- Due Soon Section -->
    <FinCard
      v-if="upcomingItems.length > 0"
      title="Due Soon"
    >
      <div class="space-y-3">
        <div
          v-for="ev in upcomingItems"
          :key="ev.event_key"
          class="flex flex-col gap-3 rounded-lg border border-white/10 bg-white/5 p-3 sm:flex-row sm:items-center sm:justify-between"
        >
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-sm font-semibold text-white">{{ ev.title }}</span>
              <FinBadge
                :label="ev.source_type.replace(/_/g, ' ')"
                tone="transfer"
              />
            </div>
            <p class="mt-0.5 text-xs text-white/55">Due {{ ev.due_date }}</p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <FinMoneyDisplay
              :amount="ev.expected_amount"
              :currency-code="ev.currency_code"
              :color-mode="ev.direction === 'inflow' ? 'income' : 'expense'"
            />
            <template v-if="ev.source_type === 'schedule_occurrence'">
              <FinButton
                variant="primary"
                size="sm"
                @click="payTarget = ev"
              >
                Pay
              </FinButton>
              <FinButton
                variant="secondary"
                size="sm"
                @click="matchTarget = ev"
              >
                Match
              </FinButton>
              <FinButton
                variant="ghost"
                size="sm"
                @click="handleSkip(ev)"
              >
                Skip
              </FinButton>
            </template>
            <FinButton
              v-else
              variant="secondary"
              size="sm"
              @click="router.push(ev.action_url)"
            >
              Open Module
            </FinButton>
          </div>
        </div>
      </div>
    </FinCard>

    <FinEmptyState
      v-if="overdueItems.length === 0 && upcomingItems.length === 0"
      icon="zmdi zmdi-check-circle"
      title="All caught up!"
      description="No overdue or upcoming bills in this horizon."
    />

    <PayOccurrenceModal
      :open="payTarget !== null"
      :event="payTarget"
      @close="payTarget = null"
      @paid="refreshAll"
    />

    <MatchOccurrenceModal
      :open="matchTarget !== null"
      :event="matchTarget"
      @close="matchTarget = null"
      @matched="refreshAll"
    />
  </div>
</template>
