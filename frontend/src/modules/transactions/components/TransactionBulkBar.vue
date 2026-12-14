<script setup lang="ts">
import { ref } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCategorySelect from '@/components/ui/FinCategorySelect.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinTagInput from '@/components/ui/FinTagInput.vue';
import { apiClient } from '@/services/api/client';
import { useToastStore } from '@/stores/toast';
import { useTransactionsStore } from '@/stores/transactions';

const transactionsStore = useTransactionsStore();
const toastStore = useToastStore();

const busy = ref<boolean>(false);
const recatOpen = ref<boolean>(false);
const recatCategoryId = ref<number | null>(null);

const tagsOpen = ref<boolean>(false);
const selectedTagIds = ref<number[]>([]);

const voidOpen = ref<boolean>(false);
const voidReason = ref<string>('');

async function applyRecategorize(): Promise<void> {
  if (!recatCategoryId.value) return;
  busy.value = true;
  try {
    await transactionsStore.runBulkAction({
      action: 'recategorize',
      transaction_ids: transactionsStore.selectedIds,
      category_id: recatCategoryId.value,
    });
    toastStore.success('Recategorized', 'Selected transactions have been updated.');
    recatOpen.value = false;
    recatCategoryId.value = null;
  } catch (err: unknown) {
    toastStore.error('Bulk recategorize failed', err instanceof Error ? err.message : 'Unable to recategorize.');
  } finally {
    busy.value = false;
  }
}

async function applyAddTags(): Promise<void> {
  if (selectedTagIds.value.length === 0) return;
  busy.value = true;
  try {
    await transactionsStore.runBulkAction({
      action: 'add_tags',
      transaction_ids: transactionsStore.selectedIds,
      tag_ids: selectedTagIds.value,
    });
    toastStore.success('Tags added', 'Tags attached to selected transactions.');
    tagsOpen.value = false;
    selectedTagIds.value = [];
  } catch (err: unknown) {
    toastStore.error('Tagging failed', err instanceof Error ? err.message : 'Unable to add tags.');
  } finally {
    busy.value = false;
  }
}

async function applyBulkVoid(): Promise<void> {
  if (voidReason.value.trim().length < 3) return;
  busy.value = true;
  try {
    await transactionsStore.runBulkAction({
      action: 'void',
      transaction_ids: transactionsStore.selectedIds,
      reason: voidReason.value.trim(),
    });
    toastStore.success('Voided', 'Selected transactions have been reversed and voided.');
    voidOpen.value = false;
    voidReason.value = '';
  } catch (err: unknown) {
    toastStore.error('Bulk void failed', err instanceof Error ? err.message : 'Unable to void selected transactions.');
  } finally {
    busy.value = false;
  }
}

async function exportCsv(): Promise<void> {
  busy.value = true;
  try {
    const res = await apiClient.post<string>(
      '/transactions/bulk',
      { action: 'export_csv', transaction_ids: transactionsStore.selectedIds },
      { responseType: 'text' },
    );
    const blob = new Blob([res.data], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'finora-transactions-export.csv';
    link.click();
    URL.revokeObjectURL(url);
    toastStore.success('CSV Exported', 'Your selected transactions have been downloaded.');
  } catch (err: unknown) {
    toastStore.error('Export failed', err instanceof Error ? err.message : 'Unable to export CSV.');
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div
    v-if="transactionsStore.selectedIds.length > 0"
    class="sticky top-16 z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-sky-400/40 bg-[var(--fin-bg-card)] px-4 py-3 shadow-lg backdrop-blur-md"
    role="region"
    aria-label="Bulk transaction actions"
  >
    <span class="text-sm font-medium text-[var(--fin-text-primary)]">
      {{ transactionsStore.selectedIds.length }} transaction(s) selected
    </span>

    <div class="flex flex-wrap items-center gap-2">
      <FinButton
        variant="secondary"
        size="sm"
        :disabled="busy"
        @click="recatOpen = true"
      >
        Recategorize
      </FinButton>
      <FinButton
        variant="secondary"
        size="sm"
        :disabled="busy"
        @click="tagsOpen = true"
      >
        Add Tags
      </FinButton>
      <FinButton
        variant="secondary"
        size="sm"
        :disabled="busy"
        @click="exportCsv"
      >
        Export CSV
      </FinButton>
      <FinButton
        variant="danger"
        size="sm"
        :disabled="busy"
        @click="voidOpen = true"
      >
        Void Selected
      </FinButton>
      <FinButton
        variant="ghost"
        size="sm"
        @click="transactionsStore.selectedIds = []"
      >
        Clear
      </FinButton>
    </div>

    <FinModal
      v-model:open="recatOpen"
      title="Bulk Recategorize"
      size="sm"
    >
      <div class="space-y-4">
        <FinCategorySelect
          v-model="recatCategoryId"
          label="New Category"
        />
        <div class="flex justify-end gap-2">
          <FinButton
            variant="ghost"
            @click="recatOpen = false"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="primary"
            :loading="busy"
            :disabled="!recatCategoryId"
            @click="applyRecategorize"
          >
            Apply
          </FinButton>
        </div>
      </div>
    </FinModal>

    <FinModal
      v-model:open="tagsOpen"
      title="Add Tags to Selected"
      size="sm"
    >
      <div class="space-y-4">
        <FinTagInput v-model="selectedTagIds" />
        <div class="flex justify-end gap-2">
          <FinButton
            variant="ghost"
            @click="tagsOpen = false"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="primary"
            :loading="busy"
            :disabled="selectedTagIds.length === 0"
            @click="applyAddTags"
          >
            Apply Tags
          </FinButton>
        </div>
      </div>
    </FinModal>

    <FinModal
      v-model:open="voidOpen"
      title="Void Selected Transactions"
      size="sm"
    >
      <div class="space-y-4">
        <p class="text-xs text-[var(--fin-text-muted)]">
          Voiding posts balanced ledger reversals for all {{ transactionsStore.selectedIds.length }} selected transaction(s) and restores account balances.
        </p>
        <FinInput
          v-model="voidReason"
          label="Void Reason"
          placeholder="e.g., Duplicate bank import"
          required
        />
        <div class="flex justify-end gap-2">
          <FinButton
            variant="ghost"
            @click="voidOpen = false"
          >
            Cancel
          </FinButton>
          <FinButton
            variant="danger"
            :loading="busy"
            :disabled="voidReason.trim().length < 3"
            @click="applyBulkVoid"
          >
            Confirm Void
          </FinButton>
        </div>
      </div>
    </FinModal>
  </div>
</template>
