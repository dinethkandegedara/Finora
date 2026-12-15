<script setup lang="ts">
import { computed } from 'vue';
import { FinCard, FinMoneyDisplay } from '@/components/ui';
import { useCalendarStore } from '@/stores/calendar';

const calendarStore = useCalendarStore();

const completedItems = computed(() =>
  (calendarStore.eventsPayload?.events ?? []).filter(
    (e) => e.status === 'completed' && e.actual_amount !== null,
  ),
);
</script>

<template>
  <FinCard title="Expected vs Actual Obligations Variance">
    <div
      v-if="completedItems.length > 0"
      class="overflow-x-auto"
    >
      <table class="w-full text-left text-xs">
        <thead>
          <tr class="border-b border-white/10 text-white/55">
            <th class="pb-2">Obligation</th>
            <th class="pb-2">Paid Date</th>
            <th class="pb-2 text-right">Expected</th>
            <th class="pb-2 text-right">Actual Paid</th>
            <th class="pb-2 text-right">Variance</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="item in completedItems"
            :key="item.event_key"
            class="border-b border-white/5 text-white/85"
          >
            <td class="py-2 font-medium">{{ item.title }}</td>
            <td class="py-2 text-white/60">{{ item.actual_date ?? item.due_date }}</td>
            <td class="py-2 text-right">
              <FinMoneyDisplay
                :amount="item.expected_amount"
                :currency-code="item.currency_code"
                color-mode="neutral"
              />
            </td>
            <td class="py-2 text-right">
              <FinMoneyDisplay
                :amount="item.actual_amount ?? '0'"
                :currency-code="item.currency_code"
                color-mode="neutral"
              />
            </td>
            <td class="py-2 text-right">
              <FinMoneyDisplay
                :amount="(Number(item.actual_amount ?? 0) - Number(item.expected_amount)).toFixed(4)"
                :currency-code="item.currency_code"
                :color-mode="Number(item.actual_amount ?? 0) > Number(item.expected_amount) ? 'expense' : 'income'"
              />
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p
      v-else
      class="text-xs text-white/55"
    >
      No completed obligations with recorded actuals in this period yet.
    </p>
  </FinCard>
</template>
