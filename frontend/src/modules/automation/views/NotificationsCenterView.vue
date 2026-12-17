<script setup lang="ts">
import { onMounted } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import AppShell from '@/layouts/AppShell.vue';
import { useAutomationStore } from '@/stores/automation';

const store = useAutomationStore();

function toneForSeverity(sev: string): 'neutral' | 'warning' | 'danger' {
  if (sev === 'critical') return 'danger';
  if (sev === 'warning') return 'warning';
  return 'neutral';
}

onMounted(async () => {
  await Promise.all([store.fetchNotifications(), store.fetchPreferences()]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-[var(--fin-text-primary)]">
            Notification Center
          </h1>
          <p class="text-xs text-[var(--fin-text-secondary)]">
            Due bills, gold pawn maturities, expiring documents, and anomaly alerts ({{ store.unreadCount }} unread).
          </p>
        </div>
        <div class="flex items-center gap-2">
          <FinButton
            size="sm"
            variant="ghost"
            @click="store.dispatchReminders()"
          >
            Scan Reminders
          </FinButton>
          <FinButton
            size="sm"
            variant="primary"
            :disabled="store.unreadCount === 0"
            @click="store.markAllRead()"
          >
            Mark All Read
          </FinButton>
        </div>
      </div>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="store.fetchNotifications()"
      />

      <FinSkeleton
        v-if="store.loading && store.alerts.length === 0"
        :lines="5"
      />

      <FinEmptyState
        v-else-if="store.alerts.length === 0"
        title="You're all caught up"
        description="No active financial alerts or reminders right now."
      />

      <FinCard
        v-else
        title="Recent Alerts"
      >
        <ul class="divide-y divide-white/10">
          <li
            v-for="alert in store.alerts"
            :key="alert.id"
            class="flex flex-wrap items-center justify-between gap-3 py-3 text-xs"
            :class="alert.read_at ? 'opacity-65' : ''"
          >
            <div class="space-y-1">
              <div class="flex items-center gap-2">
                <FinBadge
                  :tone="toneForSeverity(alert.severity)"
                  :label="alert.severity.toUpperCase()"
                />
                <span class="font-medium text-white">{{ alert.title }}</span>
              </div>
              <p class="text-white/60">
                {{ alert.body }}
              </p>
            </div>
            <FinButton
              v-if="!alert.read_at"
              size="sm"
              variant="ghost"
              @click="store.markRead(alert.id)"
            >
              Mark Read
            </FinButton>
          </li>
        </ul>
      </FinCard>
    </div>
  </AppShell>
</template>
