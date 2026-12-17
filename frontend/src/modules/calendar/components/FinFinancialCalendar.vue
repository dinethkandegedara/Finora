<script setup lang="ts">
import '@fullcalendar/vue3/skeleton.css';
import '@fullcalendar/vue3/themes/classic/theme.css';
import FullCalendar from '@fullcalendar/vue3';
import dayGridPlugin from '@fullcalendar/vue3/daygrid';
import interactionPlugin from '@fullcalendar/vue3/interaction';
import listPlugin from '@fullcalendar/vue3/list';
import { computed } from 'vue';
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

const isMobile = typeof window !== 'undefined' && window.innerWidth < 640;

const calendarOptions = computed(() => ({
  plugins: [dayGridPlugin, listPlugin, interactionPlugin],
  initialView: props.mobileListDefault || isMobile ? 'listMonth' : 'dayGridMonth',
  headerToolbar: {
    left: 'prev,next today',
    center: 'title',
    right: 'dayGridMonth,dayGridWeek,listMonth',
  },
  height: 'auto',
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
  <div class="fin-calendar-wrapper rounded-xl border border-white/10 bg-white/5 p-4">
    <FullCalendar :options="calendarOptions" />
  </div>
</template>

<style scoped>
.fin-calendar-wrapper :deep(.fc) {
  --fc-border-color: rgba(255, 255, 255, 0.12);
  --fc-page-bg-color: transparent;
  --fc-neutral-bg-color: rgba(255, 255, 255, 0.05);
  --fc-list-event-hover-bg-color: rgba(255, 255, 255, 0.08);
  --fc-today-bg-color: rgba(14, 165, 233, 0.14);
  color: var(--fin-text-primary, #f8fafc);
  font-size: 0.85rem;
}

.fin-calendar-wrapper :deep(.fc-toolbar-title) {
  font-size: 1.1rem;
  font-weight: 600;
}

.fin-calendar-wrapper :deep(.fc-button) {
  background: rgba(255, 255, 255, 0.1);
  border: 1px solid rgba(255, 255, 255, 0.16);
  color: inherit;
  text-transform: capitalize;
  font-size: 0.78rem;
}

.fin-calendar-wrapper :deep(.fc-button-active) {
  background: #0284c7;
  border-color: #0284c7;
  color: #ffffff;
}
</style>
