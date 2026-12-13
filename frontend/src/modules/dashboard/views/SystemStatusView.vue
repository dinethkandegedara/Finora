<script setup lang="ts">
import { onMounted, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinErrorBanner,
  FinSkeleton,
} from '@/components/ui';
import AppShell from '@/layouts/AppShell.vue';
import { apiClient, ensureCsrfCookie } from '@/services/api/client';
import { useToastStore } from '@/stores/toast';
import { useUiStore } from '@/stores/ui';
import { FinoraApiError, type ApiSuccessResponse } from '@/types/api';

export interface HealthCheckPayload {
  status: string;
  checks: {
    database: string;
    storage: string;
  };
  version: string;
  timezone: string;
  timestamp_utc: string;
}

const uiStore = useUiStore();
const toastStore = useToastStore();

const loading = ref<boolean>(true);
const csrfLoading = ref<boolean>(false);
const healthData = ref<HealthCheckPayload | null>(null);
const requestId = ref<string | null>(null);
const csrfVerified = ref<boolean | null>(null);
const errorMessage = ref<string | null>(null);
const errorRequestId = ref<string | null>(null);

async function fetchHealth(): Promise<void> {
  loading.value = true;
  errorMessage.value = null;
  errorRequestId.value = null;

  try {
    const response = await apiClient.get<ApiSuccessResponse<HealthCheckPayload>>('/health');
    healthData.value = response.data.data;
    requestId.value = response.data.meta.request_id ?? null;
  } catch (err: unknown) {
    healthData.value = null;
    if (err instanceof FinoraApiError) {
      errorMessage.value = err.message;
      errorRequestId.value = err.requestId;
    } else {
      errorMessage.value = 'Unable to reach /api/v1/health.';
    }
  } finally {
    loading.value = false;
  }
}

async function verifyCsrfHandshake(): Promise<void> {
  csrfLoading.value = true;
  try {
    await ensureCsrfCookie();
    csrfVerified.value = true;
    toastStore.success('Sanctum CSRF cookie handshake succeeded (204 No Content).', 'CSRF Verified');
  } catch (err: unknown) {
    csrfVerified.value = false;
    const msg = err instanceof FinoraApiError ? err.message : 'Sanctum CSRF handshake failed.';
    toastStore.error(msg, 'CSRF Failed');
  } finally {
    csrfLoading.value = false;
  }
}

onMounted(() => {
  void fetchHealth();
});
</script>

<template>
  <AppShell
    page-title="System Status"
    page-subtitle="Live /api/v1/health & Sanctum CSRF connectivity diagnostics"
  >
    <div class="space-y-5">
      <FinErrorBanner
        v-if="errorMessage"
        title="Health Check Unreachable"
        :message="errorMessage"
        :request-id="errorRequestId"
        :retrying="loading"
        @retry="fetchHealth"
      />

      <FinCard
        title="Backend API Health (/api/v1/health)"
        subtitle="Real-time probe via Vite dev proxy — zero mock data"
      >
        <template #actions>
          <FinButton
            variant="secondary"
            size="sm"
            :loading="loading"
            @click="fetchHealth"
          >
            Refresh
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            :loading="csrfLoading"
            @click="verifyCsrfHandshake"
          >
            Test Sanctum CSRF
          </FinButton>
          <FinButton
            variant="ghost"
            size="sm"
            @click="uiStore.toggleThemeDrawer(true)"
          >
            Theme Studio
          </FinButton>
        </template>

        <FinSkeleton
          v-if="loading && !healthData"
          variant="text-line"
          :count="4"
        />

        <dl
          v-else-if="healthData"
          class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"
        >
          <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-4">
            <dt class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              API Status &amp; Version
            </dt>
            <dd class="mt-1.5 flex items-center gap-2 text-sm font-semibold text-[var(--fin-text-primary)]">
              <FinBadge
                :label="healthData.status"
                :tone="healthData.status === 'ok' ? 'income' : 'danger'"
              />
              <FinBadge
                :label="healthData.version"
                tone="transfer"
              />
            </dd>
          </div>

          <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-4">
            <dt class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              Database Connection
            </dt>
            <dd class="mt-1.5">
              <FinBadge
                :label="healthData.checks.database"
                :tone="healthData.checks.database === 'up' ? 'income' : 'danger'"
              />
            </dd>
          </div>

          <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-4">
            <dt class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              Private Storage Disk
            </dt>
            <dd class="mt-1.5">
              <FinBadge
                :label="healthData.checks.storage"
                :tone="healthData.checks.storage === 'up' ? 'income' : 'danger'"
              />
            </dd>
          </div>

          <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-4">
            <dt class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              X-Request-Id Propagation
            </dt>
            <dd class="fin-tabular mt-1.5 truncate font-mono text-xs text-[var(--fin-text-primary)]">
              {{ requestId ?? '—' }}
            </dd>
          </div>

          <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-4">
            <dt class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              Sanctum CSRF Cookie
            </dt>
            <dd class="mt-1.5">
              <FinBadge
                v-if="csrfVerified === true"
                label="Verified (204)"
                tone="income"
              />
              <FinBadge
                v-else-if="csrfVerified === false"
                label="Failed"
                tone="danger"
              />
              <FinBadge
                v-else
                label="Not tested yet"
                tone="neutral"
              />
            </dd>
          </div>

          <div class="rounded-md border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card)] p-4">
            <dt class="text-xs uppercase tracking-wider text-[var(--fin-text-muted)]">
              Active Theme &amp; Timezone
            </dt>
            <dd class="mt-1.5 text-sm font-medium text-[var(--fin-text-primary)]">
              {{ uiStore.theme }} · {{ healthData.timezone }}
            </dd>
          </div>
        </dl>

        <template #footer>
          <span class="fin-tabular">
            Last verified (UTC): {{ healthData?.timestamp_utc ?? 'Pending' }}
          </span>
        </template>
      </FinCard>
    </div>
  </AppShell>
</template>
