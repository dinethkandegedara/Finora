<script setup lang="ts">
import { computed } from 'vue';
import { FinBadge, FinCard, FinMoneyDisplay } from '@/components/ui';
import { useCalendarStore } from '@/stores/calendar';

const calendarStore = useCalendarStore();

const overlay = computed(() => calendarStore.balanceOverlay);

const activeMovementDays = computed(() => {
  if (!overlay.value) return [];
  return overlay.value.days.filter(
    (d) =>
      Number(d.scheduled_inflows_base) > 0 ||
      Number(d.scheduled_outflows_base) > 0 ||
      d.is_negative_balance,
  );
});
</script>

<template>
  <FinCard
    v-if="overlay"
    title="Short-Term Projected Liquid Balance Strip"
  >
    <div class="space-y-4">
      <div
        v-if="overlay.first_negative_date"
        class="rounded-lg border border-rose-500/40 bg-rose-500/15 px-3.5 py-2.5 text-xs text-rose-200"
      >
        <i class="zmdi zmdi-alert-triangle mr-1.5" />
        <strong>Cash Shortfall Warning:</strong> Projected liquid balance drops below zero on
        <strong>{{ overlay.first_negative_date }}</strong>. Consider rescheduling or funding your account before this date.
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-white/70">
        <span>
          Starting Liquid Balance:
          <FinMoneyDisplay
            :amount="overlay.starting_liquid_balance_base"
            :currency-code="overlay.base_currency_code"
            color-mode="income"
          />
        </span>
        <FinBadge
          :label="overlay.first_negative_date ? 'Shortfall Projected' : 'Positive Trajectory'"
          :tone="overlay.first_negative_date ? 'expense' : 'income'"
        />
      </div>

      <div
        v-if="activeMovementDays.length > 0"
        class="overflow-x-auto"
      >
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-white/10 text-white/55">
              <th class="pb-2">Date</th>
              <th class="pb-2 text-right">Scheduled Inflows</th>
              <th class="pb-2 text-right">Scheduled Outflows</th>
              <th class="pb-2 text-right">Projected Closing</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="day in activeMovementDays"
              :key="day.date"
              class="border-b border-white/5"
              :class="day.is_negative_balance ? 'bg-rose-500/10 text-rose-200' : 'text-white/85'"
            >
              <td class="py-2 font-medium">{{ day.date }}</td>
              <td class="py-2 text-right">
                <FinMoneyDisplay
                  :amount="day.scheduled_inflows_base"
                  :currency-code="overlay.base_currency_code"
                  color-mode="income"
                />
              </td>
              <td class="py-2 text-right">
                <FinMoneyDisplay
                  :amount="day.scheduled_outflows_base"
                  :currency-code="overlay.base_currency_code"
                  color-mode="expense"
                />
              </td>
              <td class="py-2 text-right font-semibold">
                <FinMoneyDisplay
                  :amount="day.projected_closing_base"
                  :currency-code="overlay.base_currency_code"
                  :color-mode="day.is_negative_balance ? 'expense' : 'income'"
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
        No unposted scheduled movements in this date range.
      </p>
    </div>
  </FinCard>
</template>
