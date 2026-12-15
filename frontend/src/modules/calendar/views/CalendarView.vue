<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinErrorBanner,
  FinMetricStrip,
  FinModal,
  FinMoneyDisplay,
  FinTabs,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import CalendarBalanceStrip from '@/modules/calendar/components/CalendarBalanceStrip.vue';
import FinFinancialCalendar from '@/modules/calendar/components/FinFinancialCalendar.vue';
import ObligationVarianceCard from '@/modules/calendar/components/ObligationVarianceCard.vue';
import RecurringSchedulesTab from '@/modules/calendar/components/RecurringSchedulesTab.vue';
import UpcomingObligationsTab from '@/modules/calendar/components/UpcomingObligationsTab.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAuthStore } from '@/stores/auth';
import { useCalendarStore } from '@/stores/calendar';
import type { CalendarEventItem, CalendarEventSourceType } from '@/types/calendar';

type CalendarTab = 'grid' | 'upcoming' | 'schedules';

const router = useRouter();
const accountsStore = useAccountsStore();
const authStore = useAuthStore();
const calendarStore = useCalendarStore();

const activeTab = ref<CalendarTab>('grid');
const selectedEvent = ref<CalendarEventItem | null>(null);
const activeFilters = ref<Set<CalendarEventSourceType>>(new Set());

const now = new Date();
const defaultFrom = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().slice(0, 10);
const defaultTo = new Date(now.getFullYear(), now.getMonth() + 1, 0).toISOString().slice(0, 10);
const currentRange = ref({ dateFrom: defaultFrom, dateTo: defaultTo });

const filterOptions: Array<{ value: CalendarEventSourceType; label: string }> = [
  { value: 'schedule_occurrence', label: 'Recurring Bills & Income' },
  { value: 'subscription', label: 'Subscriptions' },
  { value: 'loan_installment', label: 'Loan Installments' },
  { value: 'gold_pawn_maturity', label: 'Gold Pawn Maturities' },
  { value: 'fd_maturity', label: 'FD Maturities' },
  { value: 'credit_card_due', label: 'Credit Cards' },
  { value: 'expected_income', label: 'Expected Income' },
];

const baseCurrency = computed(
  () =>
    calendarStore.eventsPayload?.base_currency_code ??
    authStore.user?.financial_profile?.base_currency_code ??
    'USD',
);

const tabs = computed(() => [
  { id: 'grid', label: 'Calendar Grid' },
  {
    id: 'upcoming',
    label: `Upcoming & Overdue (${(calendarStore.upcomingQueue?.overdue_count ?? 0) + (calendarStore.upcomingQueue?.upcoming_count ?? 0)})`,
  },
  { id: 'schedules', label: `Recurring Schedules (${calendarStore.schedules.length})` },
]);

const kpiItems = computed<MetricStripItem[]>(() => {
  const p = calendarStore.eventsPayload;
  const cur = baseCurrency.value;
  return [
    {
      id: 'cal-inflows',
      label: 'Scheduled Inflows',
      value: formatDecimalMoney(p?.total_expected_inflows_base ?? '0', { currencyCode: cur }),
      caption: `${currentRange.value.dateFrom} to ${currentRange.value.dateTo}`,
      tone: 'income',
    },
    {
      id: 'cal-outflows',
      label: 'Scheduled Outflows',
      value: formatDecimalMoney(p?.total_expected_outflows_base ?? '0', { currencyCode: cur }),
      caption: 'Bills, loans, subscriptions & pawns',
      tone: 'expense',
    },
    {
      id: 'cal-net',
      label: 'Net Scheduled Flow',
      value: formatDecimalMoney(p?.net_scheduled_flow_base ?? '0', { currencyCode: cur }),
      caption: 'Inflows − Outflows',
      tone: p && Number(p.net_scheduled_flow_base) < 0 ? 'expense' : 'transfer',
    },
    {
      id: 'cal-overdue',
      label: 'Overdue Obligations',
      value: String(p?.overdue_count ?? 0),
      caption: 'Needs attention',
      tone: (p?.overdue_count ?? 0) > 0 ? 'expense' : 'income',
    },
  ];
});

const visibleEvents = computed(() => calendarStore.eventsPayload?.events ?? []);

async function loadRange(dateFrom: string, dateTo: string): Promise<void> {
  currentRange.value = { dateFrom, dateTo };
  const types = Array.from(activeFilters.value);
  await Promise.all([
    calendarStore.fetchEvents(dateFrom, dateTo, types),
    calendarStore.fetchBalanceOverlay(dateFrom, dateTo),
  ]);
}

async function toggleFilter(type: CalendarEventSourceType): Promise<void> {
  const next = new Set(activeFilters.value);
  if (next.has(type)) {
    next.delete(type);
  } else {
    next.add(type);
  }
  activeFilters.value = next;
  await loadRange(currentRange.value.dateFrom, currentRange.value.dateTo);
}

function openLinkedPage(url: string): void {
  selectedEvent.value = null;
  void router.push(url);
}

onMounted(async () => {
  await Promise.all([
    loadRange(defaultFrom, defaultTo),
    calendarStore.fetchUpcoming(30),
    calendarStore.fetchSchedules(),
    accountsStore.fetchAccounts(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 class="text-2xl font-semibold text-white">Recurring Payments &amp; Financial Calendar</h1>
          <p class="text-sm text-white/60">
            Unified schedule of bills, income, subscriptions, loan installments, gold pawn &amp; FD maturities.
          </p>
        </div>
      </div>

      <FinErrorBanner
        v-if="calendarStore.error"
        :message="calendarStore.error"
      />

      <FinMetricStrip :items="kpiItems" />

      <FinTabs
        v-model="activeTab"
        :items="tabs"
      />

      <!-- TAB 1: Calendar Grid -->
      <div
        v-if="activeTab === 'grid'"
        class="space-y-4"
      >
        <div class="flex flex-wrap gap-2">
          <button
            v-for="opt in filterOptions"
            :key="opt.value"
            type="button"
            class="rounded-full border px-3 py-1 text-xs font-medium transition"
            :class="
              activeFilters.has(opt.value)
                ? 'border-sky-400 bg-sky-500/20 text-sky-200'
                : 'border-white/15 bg-white/5 text-white/70 hover:bg-white/10'
            "
            @click="toggleFilter(opt.value)"
          >
            {{ opt.label }}
          </button>
        </div>

        <FinFinancialCalendar
          :events="visibleEvents"
          @range-change="({ dateFrom, dateTo }) => loadRange(dateFrom, dateTo)"
          @select-event="(ev) => (selectedEvent = ev)"
        />

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
          <CalendarBalanceStrip />
          <ObligationVarianceCard />
        </div>
      </div>

      <!-- TAB 2: Upcoming & Overdue Action Queue -->
      <UpcomingObligationsTab
        v-else-if="activeTab === 'upcoming'"
        @refresh="loadRange(currentRange.dateFrom, currentRange.dateTo)"
      />

      <!-- TAB 3: Recurring Schedules -->
      <RecurringSchedulesTab
        v-else-if="activeTab === 'schedules'"
        :default-currency="baseCurrency"
        @refresh="loadRange(currentRange.dateFrom, currentRange.dateTo)"
      />
    </div>

    <!-- Quick-Action Event Inspector Modal -->
    <FinModal
      :open="selectedEvent !== null"
      :title="selectedEvent?.title ?? 'Scheduled Event'"
      :subtitle="selectedEvent ? `Due ${selectedEvent.due_date}` : ''"
      size="sm"
      @close="selectedEvent = null"
    >
      <div
        v-if="selectedEvent"
        class="space-y-4"
      >
        <div class="flex items-center justify-between">
          <FinBadge
            :label="selectedEvent.source_type.replace(/_/g, ' ')"
            tone="transfer"
          />
          <FinBadge
            :label="selectedEvent.status"
            :tone="selectedEvent.status === 'overdue' ? 'expense' : selectedEvent.status === 'completed' ? 'income' : 'neutral'"
          />
        </div>

        <div class="rounded-lg border border-white/10 bg-white/5 p-3">
          <span class="block text-xs text-white/55">Expected Amount</span>
          <FinMoneyDisplay
            :amount="selectedEvent.expected_amount"
            :currency-code="selectedEvent.currency_code"
            :color-mode="selectedEvent.direction === 'inflow' ? 'income' : 'expense'"
          />
        </div>

        <div class="flex justify-end gap-2">
          <FinButton
            variant="ghost"
            @click="selectedEvent = null"
          >
            Close
          </FinButton>
          <FinButton
            v-if="selectedEvent.action_url && selectedEvent.action_url !== '/calendar'"
            variant="primary"
            @click="openLinkedPage(selectedEvent.action_url)"
          >
            Open Linked Module
          </FinButton>
        </div>
      </div>
    </FinModal>
  </AppShell>
</template>
