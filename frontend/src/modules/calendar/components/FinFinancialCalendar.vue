<script setup lang="ts">
import '@fullcalendar/vue3/skeleton.css';
import '@fullcalendar/vue3/themes/classic/theme.css';
import '@fullcalendar/vue3/themes/classic/palette.css';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import interactionPlugin from '@fullcalendar/vue3/interaction';
import listPlugin from '@fullcalendar/vue3/list';
import classicTheme from '@fullcalendar/vue3/themes/classic';
import { computed } from 'vue';
import { useUiStore } from '@/stores/ui';
import type { CalendarEventItem } from '@/types/calendar';

const props = defineProps<{
  events: CalendarEventItem[];
  mobileListDefault?: boolean;
}>();

const emit = defineEmits<{
  (e: 'rangeChange', range: { dateFrom: string; dateTo: string }): void;
  (e: 'selectEvent', event: CalendarEventItem): void;
}>();

function colorForEvent(ev: CalendarEventItem): string {
  if (ev.status === 'overdue') {
    return '#e11d48';
  }
  if (ev.status === 'completed') {
    return '#10b981';
  }
  if (ev.direction === 'inflow') {
    return '#0ea5e9';
  }
  if (ev.source_type === 'gold_pawn_maturity') {
    return '#d97706';
  }
  if (ev.source_type === 'loan_installment') {
    return '#8b5cf6';
  }
  return '#3b82f6';
}

const fcEvents = computed(() =>
  props.events.map((ev) => ({
    id: ev.event_key,
    title: `${ev.title} (${ev.currency_code} ${Number(ev.expected_amount).toFixed(2)})`,
    start: ev.due_date,
    allDay: true,
    backgroundColor: colorForEvent(ev),
    borderColor: colorForEvent(ev),
    extendedProps: { rawEvent: ev },
  })),
);

const uiStore = useUiStore();
const colorScheme = computed<'light' | 'dark'>(() => (uiStore.theme === 'theme-light' ? 'light' : 'dark'));

const isMobile = typeof window !== 'undefined' && window.innerWidth < 640;

const calendarOptions = computed(() => ({
  plugins: [classicTheme, dayGridPlugin, listPlugin, interactionPlugin],
  initialView: props.mobileListDefault || isMobile ? 'listMonth' : 'dayGridMonth',
  headerToolbar: {
    left: 'prev,next today',
    center: 'title',
    right: 'dayGridMonth,dayGridWeek,listMonth',
  },
  height: isMobile ? 'auto' : '100%',
  expandRows: true,
  dayMaxEvents: 3,
  moreLinkClick: 'popover',
  events: fcEvents.value,
  datesSet(arg: { startStr: string; endStr: string }) {
    emit('rangeChange', {
      dateFrom: arg.startStr.slice(0, 10),
      dateTo: arg.endStr.slice(0, 10),
    });
  },
  eventClick(info: { event: { extendedProps: Record<string, unknown> } }) {
    const raw = info.event.extendedProps?.rawEvent as CalendarEventItem | undefined;
    if (raw) {
      emit('selectEvent', raw);
    }
  },
}));
</script>

<template>
  <div
    class="fin-calendar-wrapper rounded-xl border border-[var(--fin-border)] bg-[var(--fin-bg-surface)] p-3 sm:p-4"
    :data-color-scheme="colorScheme"
  >
    <FullCalendar :options="calendarOptions" />
  </div>
</template>

<style scoped>
.fin-calendar-wrapper {
  height: clamp(500px, calc(100vh - 280px), 740px);
  --fc-classic-background: transparent;
  --fc-classic-faint: var(--fin-bg-input, rgba(255, 255, 255, 0.04));
  --fc-classic-muted: rgba(255, 255, 255, 0.08);
  --fc-classic-strong: rgba(255, 255, 255, 0.14);
  --fc-classic-foreground: var(--fin-text-primary, #f8fafc);
  --fc-classic-faint-foreground: var(--fin-text-muted, rgba(248, 250, 252, 0.45));
  --fc-classic-muted-foreground: var(--fin-text-secondary, rgba(248, 250, 252, 0.68));
  --fc-classic-border: var(--fin-border, rgba(255, 255, 255, 0.14));
  --fc-classic-strong-border: var(--fin-border, rgba(255, 255, 255, 0.24));
  --fc-classic-today: rgba(14, 165, 233, 0.16);
  --fc-classic-primary: #0284c7;
  --fc-classic-primary-foreground: #ffffff;
  --fc-classic-button: var(--fin-bg-input, rgba(255, 255, 255, 0.1));
  --fc-classic-button-border: var(--fin-border, rgba(255, 255, 255, 0.18));
  --fc-classic-button-strong: #0284c7;
  --fc-classic-button-strong-border: #0284c7;
  --fc-classic-button-foreground: var(--fin-text-primary, #ffffff);
}

@media (max-width: 639px) {
  .fin-calendar-wrapper {
    height: auto;
  }
}
</style>
