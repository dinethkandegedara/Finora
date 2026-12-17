<script setup lang="ts">
import { onMounted, ref } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import AppShell from '@/layouts/AppShell.vue';
import { apiClient } from '@/services/api/client';

const summary = ref<{
  filename: string;
  sha256: string;
  size_bytes: number;
  counts: Record<string, number>;
} | null>(null);
const loading = ref(false);
const downloading = ref(false);
const error = ref<string | null>(null);

async function loadSummary(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const res = await apiClient.get<{ data: typeof summary.value }>('/portability/summary');
    summary.value = res.data.data;
  } catch {
    error.value = 'Unable to load data portability summary.';
  } finally {
    loading.value = false;
  }
}

async function downloadArchive(): Promise<void> {
  downloading.value = true;
  try {
    const res = await apiClient.get('/portability/download', { responseType: 'blob' });
    const url = URL.createObjectURL(new Blob([res.data], { type: 'application/json' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = summary.value?.filename ?? 'finora-export.json';
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
  } finally {
    downloading.value = false;
  }
}

onMounted(loadSummary);
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div>
        <h1 class="text-xl font-semibold text-[var(--fin-text-primary)]">
          Data Portability & Full Archive Export
        </h1>
        <p class="text-xs text-[var(--fin-text-secondary)]">
          You own your financial data. Export a complete, SHA-256 verified JSON archive of all accounts, transactions, budgets, debts, assets, goals, and document metadata.
        </p>
      </div>

      <FinErrorBanner
        v-if="error"
        :message="error"
        @retry="loadSummary"
      />

      <FinCard
        v-if="summary"
        title="Full Finora Archive Summary"
      >
        <div class="space-y-4 text-xs">
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div
              v-for="(count, key) in summary.counts"
              :key="key"
              class="rounded-lg border border-white/10 bg-white/5 p-3"
            >
              <div class="capitalize text-white/50">
                {{ key }}
              </div>
              <div class="mt-1 text-lg font-semibold text-white">
                {{ count }}
              </div>
            </div>
          </div>

          <div class="rounded-lg bg-black/20 p-3 font-mono text-[11px] text-white/70">
            SHA-256: {{ summary.sha256 }}
          </div>

          <FinButton
            variant="primary"
            size="sm"
            :disabled="downloading"
            @click="downloadArchive"
          >
            {{ downloading ? 'Preparing Archive...' : 'Download Full JSON Archive' }}
          </FinButton>
        </div>
      </FinCard>
    </div>
  </AppShell>
</template>
