<script setup lang="ts">
import { ref, watch } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinDrawer from '@/components/ui/FinDrawer.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import { apiClient } from '@/services/api/client';
import type { ApiSuccessResponse } from '@/types/api';
import type { TransactionRevisionItem } from '@/types/transactions';

interface Props {
  open: boolean;
  transactionId: number | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const loading = ref<boolean>(false);
const error = ref<string | null>(null);
const revisions = ref<TransactionRevisionItem[]>([]);

async function loadRevisions(id: number): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const res = await apiClient.get<ApiSuccessResponse<TransactionRevisionItem[]>>(
      `/transactions/${id}/revisions`,
    );
    revisions.value = res.data.data;
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to load revision history.';
  } finally {
    loading.value = false;
  }
}

watch(
  () => [props.open, props.transactionId] as const,
  ([isOpen, id]) => {
    if (isOpen && id) {
      void loadRevisions(id);
    }
  },
  { immediate: true },
);
</script>

<template>
  <FinDrawer
    :open="open"
    title="Transaction Revision Audit Trail"
    @close="emit('close')"
  >
    <div class="space-y-4">
      <FinErrorBanner
        v-if="error"
        :message="error"
      />

      <div
        v-if="loading"
        class="space-y-3"
      >
        <FinSkeleton
          v-for="n in 3"
          :key="n"
          height="68px"
        />
      </div>

      <ol
        v-else
        class="space-y-3"
      >
        <li
          v-for="rev in revisions"
          :key="rev.id"
          class="rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-3.5 text-xs"
        >
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <FinBadge
                :label="`Rev #${rev.revision_number}`"
                tone="neutral"
              />
              <FinBadge
                :label="rev.action"
                :tone="rev.action === 'voided' ? 'danger' : rev.action === 'created' ? 'income' : 'transfer'"
              />
            </div>
            <span class="text-[var(--fin-text-muted)]">{{ rev.created_at.slice(0, 19).replace('T', ' ') }}</span>
          </div>

          <p
            v-if="rev.change_reason"
            class="mt-2 font-medium text-[var(--fin-text-primary)]"
          >
            Reason: {{ rev.change_reason }}
          </p>

          <div class="mt-2 grid grid-cols-2 gap-2 text-[var(--fin-text-muted)]">
            <span>Amount: <strong class="text-[var(--fin-text-primary)]">{{ rev.snapshot_after.amount }}</strong></span>
            <span>Date: <strong class="text-[var(--fin-text-primary)]">{{ rev.snapshot_after.transaction_date }}</strong></span>
          </div>
        </li>
      </ol>
    </div>
  </FinDrawer>
</template>
