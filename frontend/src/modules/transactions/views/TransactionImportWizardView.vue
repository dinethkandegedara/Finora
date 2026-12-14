<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinCategorySelect,
  FinCheckbox,
  FinConfirmDialog,
  FinEmptyState,
  FinErrorBanner,
  FinMoneyDisplay,
  FinSelect,
  FinTabs,
  type BadgeTone,
} from '@/components/ui';
import AppShell from '@/layouts/AppShell.vue';
import { apiClient, withIdempotencyKey } from '@/services/api/client';
import { useAccountsStore } from '@/stores/accounts';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import { useTransactionsStore } from '@/stores/transactions';
import type { ApiSuccessResponse } from '@/types/api';
import type { ImportBatchItem, ImportRowItem } from '@/types/transactions';

interface WizardErrorState {
  message: string;
  requestId: string | null;
}

function extractError(err: unknown, fallback: string): WizardErrorState {
  const maybe = err as {
    response?: { data?: { message?: string; meta?: { request_id?: string } } };
    message?: string;
  };
  return {
    message: maybe.response?.data?.message ?? maybe.message ?? fallback,
    requestId: maybe.response?.data?.meta?.request_id ?? null,
  };
}

type WizardStep = 1 | 2 | 3 | 4;
type PreviewTab = 'valid' | 'duplicate' | 'error';

const router = useRouter();
const accountsStore = useAccountsStore();
const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();
const transactionsStore = useTransactionsStore();

const currentStep = ref<WizardStep>(1);
const busy = ref(false);
const errorState = ref<WizardErrorState | null>(null);

// Step 1: Upload
const selectedAccountId = ref<string>('');
const selectedFile = ref<File | null>(null);

// Step 2: Column Mapping
const activeBatch = ref<ImportBatchItem | null>(null);
const headers = ref<string[]>([]);
const sampleRows = ref<Array<Record<string, string>>>([]);
const detectedDelimiter = ref<string>(',');

const amountMode = ref<'signed' | 'split_columns'>('signed');
const dateFormat = ref<string>('auto');
const mapDate = ref<string>('');
const mapDescription = ref<string>('');
const mapAmount = ref<string>('');
const mapDebit = ref<string>('');
const mapCredit = ref<string>('');
const mapPayee = ref<string>('');
const mapReference = ref<string>('');

// Step 3: Preview & Duplicate Resolution
const previewRows = ref<ImportRowItem[]>([]);
const previewTab = ref<PreviewTab>('valid');
const includedDuplicateIds = ref<number[]>([]);
const defaultExpenseCategoryId = ref<number | null>(null);
const defaultIncomeCategoryId = ref<number | null>(null);

// Step 4: Completion & Polling
const commitQueued = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

// Past Batches History & Rollback
const pastBatches = ref<ImportBatchItem[]>([]);
const loadingHistory = ref(false);
const rollbackTarget = ref<ImportBatchItem | null>(null);
const rollbackDialogOpen = ref(false);

const activeAccounts = computed(() => accountsStore.accounts.filter((a) => !a.is_archived));
const accountOptions = computed(() =>
  activeAccounts.value.map((a) => ({
    value: String(a.id),
    label: `${a.name} (${a.currency_code})`,
  })),
);

const headerOptions = computed(() => [
  { value: '', label: '— Not Mapped —' },
  ...headers.value.map((h) => ({ value: h, label: h })),
]);

const dateFormatOptions = [
  { value: 'auto', label: 'Auto-detect' },
  { value: 'Y-m-d', label: 'YYYY-MM-DD (2026-12-14)' },
  { value: 'd/m/Y', label: 'DD/MM/YYYY (14/12/2026)' },
  { value: 'm/d/Y', label: 'MM/DD/YYYY (12/14/2026)' },
  { value: 'Y/m/d', label: 'YYYY/MM/DD (2026/12/14)' },
  { value: 'd-m-Y', label: 'DD-MM-YYYY (14-12-2026)' },
];

const validRows = computed(() => previewRows.value.filter((r) => r.status === 'valid'));
const duplicateRows = computed(() => previewRows.value.filter((r) => r.status === 'duplicate'));
const errorRows = computed(() => previewRows.value.filter((r) => r.status === 'error'));

const previewTabs = computed(() => [
  { id: 'valid', label: `Valid (${validRows.value.length})` },
  { id: 'duplicate', label: `Duplicates (${duplicateRows.value.length})` },
  { id: 'error', label: `Errors (${errorRows.value.length})` },
]);

const activePreviewRows = computed(() => {
  if (previewTab.value === 'duplicate') {
    return duplicateRows.value;
  }
  if (previewTab.value === 'error') {
    return errorRows.value;
  }
  return validRows.value;
});

const selectedAccountCurrency = computed(() => {
  const acc = activeAccounts.value.find((a) => String(a.id) === selectedAccountId.value);
  return acc?.currency_code ?? 'USD';
});

const categoryNameMap = computed(() => {
  const map = new Map<number, string>();
  for (const cat of categoriesStore.flatCategories) {
    map.set(cat.id, cat.name);
  }
  return map;
});

const totalToImportCount = computed(() => validRows.value.length + includedDuplicateIds.value.length);

function guessColumn(candidates: string[]): string {
  for (const cand of candidates) {
    const found = headers.value.find((h) => h.toLowerCase().includes(cand));
    if (found) {
      return found;
    }
  }
  return '';
}

function autoMapColumns(): void {
  mapDate.value = guessColumn(['date', 'posted', 'time']);
  mapDescription.value = guessColumn(['description', 'memo', 'narrative', 'details', 'particulars']);
  mapPayee.value = guessColumn(['payee', 'merchant', 'vendor', 'counterparty']);
  mapReference.value = guessColumn(['reference', 'ref', 'cheque', 'check', 'id']);

  const debitGuess = guessColumn(['debit', 'withdrawal', 'outflow']);
  const creditGuess = guessColumn(['credit', 'deposit', 'inflow']);
  const amountGuess = guessColumn(['amount', 'value', 'total']);

  if (debitGuess && creditGuess && !amountGuess) {
    amountMode.value = 'split_columns';
    mapDebit.value = debitGuess;
    mapCredit.value = creditGuess;
    mapAmount.value = '';
  } else {
    amountMode.value = 'signed';
    mapAmount.value = amountGuess || headers.value[0] || '';
    mapDebit.value = debitGuess;
    mapCredit.value = creditGuess;
  }
}

function handleFileChange(event: Event): void {
  const input = event.target as HTMLInputElement;
  selectedFile.value = input.files?.[0] ?? null;
}

async function fetchHistory(): Promise<void> {
  loadingHistory.value = true;
  try {
    const res = await apiClient.get<ApiSuccessResponse<ImportBatchItem[]>>('/imports/transactions');
    pastBatches.value = res.data.data;
  } catch {
    // Non-blocking history fetch
  } finally {
    loadingHistory.value = false;
  }
}

async function handleUpload(): Promise<void> {
  if (!selectedAccountId.value || !selectedFile.value) {
    toastStore.push({ tone: 'warning', message: 'Select an account and choose a CSV file to upload.' });
    return;
  }

  busy.value = true;
  errorState.value = null;
  try {
    const formData = new FormData();
    formData.append('financial_account_id', selectedAccountId.value);
    formData.append('file', selectedFile.value);

    const res = await apiClient.post<
      ApiSuccessResponse<{
        batch: ImportBatchItem;
        headers: string[];
        sample_rows: Array<Record<string, string>>;
        delimiter: string;
      }>
    >('/imports/transactions/upload', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    activeBatch.value = res.data.data.batch;
    headers.value = res.data.data.headers;
    sampleRows.value = res.data.data.sample_rows;
    detectedDelimiter.value = res.data.data.delimiter;
    autoMapColumns();
    currentStep.value = 2;
    await fetchHistory();
  } catch (err: unknown) {
    errorState.value = extractError(err, 'Failed to upload CSV file.');
  } finally {
    busy.value = false;
  }
}

async function handlePreview(): Promise<void> {
  if (!activeBatch.value) {
    return;
  }
  if (!mapDate.value || !mapDescription.value) {
    toastStore.push({ tone: 'warning', message: 'Date and Description columns are required.' });
    return;
  }
  if (amountMode.value === 'signed' && !mapAmount.value) {
    toastStore.push({ tone: 'warning', message: 'Select the signed Amount column.' });
    return;
  }
  if (amountMode.value === 'split_columns' && !mapDebit.value && !mapCredit.value) {
    toastStore.push({ tone: 'warning', message: 'Select at least a Debit or Credit column.' });
    return;
  }

  busy.value = true;
  errorState.value = null;
  try {
    const res = await apiClient.post<
      ApiSuccessResponse<{
        batch: ImportBatchItem;
        rows: ImportRowItem[];
      }>
    >(`/imports/transactions/${activeBatch.value.id}/preview`, {
      mapping: {
        date: mapDate.value,
        description: mapDescription.value,
        amount_mode: amountMode.value,
        amount: amountMode.value === 'signed' ? mapAmount.value : null,
        debit: amountMode.value === 'split_columns' ? mapDebit.value || null : null,
        credit: amountMode.value === 'split_columns' ? mapCredit.value || null : null,
        payee: mapPayee.value || null,
        reference: mapReference.value || null,
      },
      options: {
        date_format: dateFormat.value,
      },
    });

    activeBatch.value = res.data.data.batch;
    previewRows.value = res.data.data.rows;
    includedDuplicateIds.value = [];
    previewTab.value = validRows.value.length > 0 ? 'valid' : duplicateRows.value.length > 0 ? 'duplicate' : 'error';
    currentStep.value = 3;
    await fetchHistory();
  } catch (err: unknown) {
    errorState.value = extractError(err, 'Failed to generate dry-run preview.');
  } finally {
    busy.value = false;
  }
}

function toggleDuplicateRow(rowId: number, checked: boolean): void {
  if (checked) {
    if (!includedDuplicateIds.value.includes(rowId)) {
      includedDuplicateIds.value = [...includedDuplicateIds.value, rowId];
    }
  } else {
    includedDuplicateIds.value = includedDuplicateIds.value.filter((id) => id !== rowId);
  }
}

function downloadErrorRowsCsv(): void {
  if (errorRows.value.length === 0) {
    return;
  }
  const cols = [...headers.value, 'Error Reason'];
  const escapeCell = (val: string): string => {
    const safe = /^[=+\-@\t\r]/.test(val) ? `'${val}` : val;
    return `"${safe.replace(/"/g, '""')}"`;
  };
  const lines = [cols.map(escapeCell).join(',')];
  for (const row of errorRows.value) {
    const cells = headers.value.map((h) => escapeCell(row.raw_data[h] ?? ''));
    cells.push(escapeCell(row.errors.join('; ')));
    lines.push(cells.join(','));
  }
  const blob = new Blob([lines.join('\r\n')], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = `import-errors-batch-${activeBatch.value?.id ?? 'rows'}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

function stopPolling(): void {
  if (pollTimer !== null) {
    clearInterval(pollTimer);
    pollTimer = null;
  }
}

function startPolling(batchId: number): void {
  stopPolling();
  pollTimer = setInterval(async () => {
    try {
      const res = await apiClient.get<ApiSuccessResponse<{ batch: ImportBatchItem; rows: ImportRowItem[] }>>(
        `/imports/transactions/${batchId}`,
      );
      activeBatch.value = res.data.data.batch;
      if (['completed', 'failed', 'rolled_back'].includes(res.data.data.batch.status)) {
        stopPolling();
        commitQueued.value = false;
        await Promise.all([accountsStore.fetchAccounts(), fetchHistory()]);
      }
    } catch {
      stopPolling();
    }
  }, 2500);
}

async function handleCommit(): Promise<void> {
  if (!activeBatch.value) {
    return;
  }
  if (totalToImportCount.value === 0) {
    toastStore.push({ tone: 'warning', message: 'No valid or opted-in duplicate rows to import.' });
    return;
  }

  busy.value = true;
  errorState.value = null;
  try {
    const res = await apiClient.post<
      ApiSuccessResponse<{
        queued: boolean;
        batch: ImportBatchItem;
      }>
    >(
      `/imports/transactions/${activeBatch.value.id}/commit`,
      {
        include_duplicate_row_ids: includedDuplicateIds.value,
        default_expense_category_id: defaultExpenseCategoryId.value,
        default_income_category_id: defaultIncomeCategoryId.value,
      },
      withIdempotencyKey(),
    );

    activeBatch.value = res.data.data.batch;
    commitQueued.value = res.data.data.queued;
    currentStep.value = 4;

    if (res.data.data.queued) {
      toastStore.push({ tone: 'info', message: 'Large import queued for background processing.' });
      startPolling(res.data.data.batch.id);
    } else {
      toastStore.push({ tone: 'success', message: `Imported ${res.data.data.batch.imported_rows} transactions.` });
      await Promise.all([accountsStore.fetchAccounts(), fetchHistory()]);
    }
  } catch (err: unknown) {
    errorState.value = extractError(err, 'Failed to commit CSV import.');
  } finally {
    busy.value = false;
  }
}

function promptRollback(batch: ImportBatchItem): void {
  rollbackTarget.value = batch;
  rollbackDialogOpen.value = true;
}

async function confirmRollback(): Promise<void> {
  if (!rollbackTarget.value) {
    return;
  }
  busy.value = true;
  errorState.value = null;
  try {
    const res = await apiClient.post<ApiSuccessResponse<ImportBatchItem>>(
      `/imports/transactions/${rollbackTarget.value.id}/rollback`,
    );
    const updated = res.data.data;
    if (activeBatch.value?.id === updated.id) {
      activeBatch.value = updated;
    }
    rollbackDialogOpen.value = false;
    rollbackTarget.value = null;
    toastStore.push({ tone: 'success', message: 'Import batch rolled back and ledger entries reversed.' });
    await Promise.all([accountsStore.fetchAccounts(), transactionsStore.fetchTransactions(), fetchHistory()]);
  } catch (err: unknown) {
    errorState.value = extractError(err, 'Failed to roll back import batch.');
  } finally {
    busy.value = false;
  }
}

function resetWizard(): void {
  stopPolling();
  currentStep.value = 1;
  activeBatch.value = null;
  selectedFile.value = null;
  headers.value = [];
  sampleRows.value = [];
  previewRows.value = [];
  includedDuplicateIds.value = [];
  commitQueued.value = false;
  errorState.value = null;
}

function batchStatusTone(status: ImportBatchItem['status']): BadgeTone {
  switch (status) {
    case 'completed':
      return 'income';
    case 'processing':
    case 'previewed':
    case 'mapped':
      return 'transfer';
    case 'rolled_back':
      return 'warning';
    case 'failed':
      return 'danger';
    default:
      return 'neutral';
  }
}

onMounted(async () => {
  await Promise.all([
    accountsStore.fetchAccounts(),
    categoriesStore.fetchAllFlat(),
    fetchHistory(),
  ]);
  if (!selectedAccountId.value && activeAccounts.value.length > 0) {
    selectedAccountId.value = String(activeAccounts.value[0]!.id);
  }
});

onBeforeUnmount(() => {
  stopPolling();
});
</script>

<template>
  <AppShell page-title="Import Transactions (CSV)">
    <template #header-actions>
      <FinButton
        variant="ghost"
        size="sm"
        @click="router.push({ name: 'transactions.index' })"
      >
        <i class="zmdi zmdi-arrow-left" /> Back to Transactions
      </FinButton>
    </template>

    <div class="space-y-6">
      <FinErrorBanner
        v-if="errorState"
        :message="errorState.message"
        :request-id="errorState.requestId"
        :dismissible="true"
        @dismiss="errorState = null"
      />

      <!-- Stepper Header -->
      <FinCard>
        <ol class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          <li
            v-for="step in [
              { num: 1, title: 'Upload CSV' },
              { num: 2, title: 'Map Columns' },
              { num: 3, title: 'Dry-Run Preview' },
              { num: 4, title: 'Complete' },
            ]"
            :key="step.num"
            :class="[
              'flex items-center gap-2.5 rounded-lg border px-3 py-2.5 text-xs font-medium transition-colors',
              currentStep === step.num
                ? 'border-[var(--fin-accent)] bg-[var(--fin-accent)]/15 text-[var(--fin-text-primary)]'
                : currentStep > step.num
                  ? 'border-emerald-400/40 bg-emerald-500/10 text-emerald-300'
                  : 'border-[var(--fin-border)] text-[var(--fin-text-muted)]',
            ]"
          >
            <span
              :class="[
                'flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold',
                currentStep === step.num
                  ? 'bg-[var(--fin-accent)] text-white'
                  : currentStep > step.num
                    ? 'bg-emerald-500/30 text-emerald-200'
                    : 'bg-white/10 text-[var(--fin-text-muted)]',
              ]"
            >
              <i
                v-if="currentStep > step.num"
                class="zmdi zmdi-check"
              />
              <span v-else>{{ step.num }}</span>
            </span>
            <span>{{ step.title }}</span>
          </li>
        </ol>
      </FinCard>

      <!-- STEP 1: Upload & Target Account -->
      <FinCard
        v-if="currentStep === 1"
        title="Step 1 — Select Account & Upload CSV"
      >
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
          <FinSelect
            v-model="selectedAccountId"
            label="Target Financial Account"
            :options="accountOptions"
            placeholder="Select account..."
            required
          />

          <div class="space-y-1.5">
            <label
              for="csv-file-input"
              class="block text-xs font-medium text-[var(--fin-text-secondary)]"
            >
              Bank / Wallet CSV File (max 10 MB)
            </label>
            <input
              id="csv-file-input"
              data-testid="csv-file-input"
              type="file"
              accept=".csv,.txt,text/csv"
              class="block w-full cursor-pointer rounded-lg border border-[var(--fin-border)] bg-[var(--fin-input-bg)] px-3 py-2 text-xs text-[var(--fin-text-primary)] file:me-3 file:rounded file:border-0 file:bg-[var(--fin-accent)]/20 file:px-3 file:py-1 file:text-xs file:font-semibold file:text-[var(--fin-accent)]"
              @change="handleFileChange"
            >
            <p class="text-[11px] text-[var(--fin-text-muted)]">
              Supports comma, semicolon, and tab delimiters. Nothing is posted until Step 3 confirmation.
            </p>
          </div>
        </div>

        <div class="mt-6 flex justify-end">
          <FinButton
            variant="primary"
            :loading="busy"
            :disabled="!selectedAccountId || !selectedFile"
            data-testid="upload-csv-btn"
            @click="handleUpload"
          >
            Continue to Column Mapping
          </FinButton>
        </div>
      </FinCard>

      <!-- STEP 2: Column Mapping -->
      <FinCard
        v-if="currentStep === 2"
        title="Step 2 — Map CSV Columns"
      >
        <div class="space-y-5">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-[var(--fin-text-muted)]">
            <span>
              File: <strong class="text-[var(--fin-text-primary)]">{{ activeBatch?.original_filename }}</strong>
              · Detected delimiter: <code class="rounded bg-white/10 px-1.5 py-0.5">{{ detectedDelimiter === '\t' ? 'TAB' : detectedDelimiter }}</code>
            </span>
            <FinButton
              variant="ghost"
              size="sm"
              @click="currentStep = 1"
            >
              Change File
            </FinButton>
          </div>

          <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <FinSelect
              v-model="mapDate"
              label="Transaction Date Column *"
              :options="headerOptions"
              required
            />
            <FinSelect
              v-model="mapDescription"
              label="Description Column *"
              :options="headerOptions"
              required
            />
            <FinSelect
              v-model="dateFormat"
              label="Date Format"
              :options="dateFormatOptions"
            />
          </div>

          <!-- Amount Mode Toggle -->
          <div class="rounded-lg border border-[var(--fin-border)] bg-white/[0.02] p-4">
            <div class="mb-3 flex flex-wrap items-center gap-3">
              <span class="text-xs font-semibold text-[var(--fin-text-secondary)]">Amount Columns Mode:</span>
              <div class="inline-flex rounded-lg border border-[var(--fin-border)] p-0.5">
                <button
                  type="button"
                  :class="[
                    'rounded-md px-3 py-1 text-xs font-medium transition-colors',
                    amountMode === 'signed'
                      ? 'bg-[var(--fin-accent)] text-white'
                      : 'text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
                  ]"
                  @click="amountMode = 'signed'"
                >
                  Single Signed Amount
                </button>
                <button
                  type="button"
                  :class="[
                    'rounded-md px-3 py-1 text-xs font-medium transition-colors',
                    amountMode === 'split_columns'
                      ? 'bg-[var(--fin-accent)] text-white'
                      : 'text-[var(--fin-text-secondary)] hover:text-[var(--fin-text-primary)]',
                  ]"
                  @click="amountMode = 'split_columns'"
                >
                  Separate Debit &amp; Credit
                </button>
              </div>
            </div>

            <div
              v-if="amountMode === 'signed'"
              class="grid grid-cols-1 gap-4 md:grid-cols-3"
            >
              <FinSelect
                v-model="mapAmount"
                label="Signed Amount Column *"
                :options="headerOptions"
                required
              />
              <FinSelect
                v-model="mapPayee"
                label="Payee Column (Optional)"
                :options="headerOptions"
              />
              <FinSelect
                v-model="mapReference"
                label="Reference Column (Optional)"
                :options="headerOptions"
              />
            </div>

            <div
              v-else
              class="grid grid-cols-1 gap-4 md:grid-cols-4"
            >
              <FinSelect
                v-model="mapDebit"
                label="Debit / Outflow Column"
                :options="headerOptions"
              />
              <FinSelect
                v-model="mapCredit"
                label="Credit / Inflow Column"
                :options="headerOptions"
              />
              <FinSelect
                v-model="mapPayee"
                label="Payee Column (Optional)"
                :options="headerOptions"
              />
              <FinSelect
                v-model="mapReference"
                label="Reference Column (Optional)"
                :options="headerOptions"
              />
            </div>
          </div>

          <!-- Sample Rows Preview -->
          <div v-if="sampleRows.length > 0">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--fin-text-muted)]">
              First {{ sampleRows.length }} Sample Rows
            </h3>
            <div class="overflow-x-auto rounded-lg border border-[var(--fin-border)]">
              <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
                <thead class="bg-white/[0.04] text-[var(--fin-text-secondary)]">
                  <tr>
                    <th
                      v-for="h in headers"
                      :key="h"
                      class="whitespace-nowrap px-3 py-2 font-semibold"
                    >
                      {{ h }}
                    </th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-[var(--fin-border)]">
                  <tr
                    v-for="(row, idx) in sampleRows"
                    :key="idx"
                  >
                    <td
                      v-for="h in headers"
                      :key="h"
                      class="max-w-[220px] truncate px-3 py-2 text-[var(--fin-text-primary)]"
                    >
                      {{ row[h] ?? '' }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div class="flex justify-between pt-2">
            <FinButton
              variant="ghost"
              @click="currentStep = 1"
            >
              Back
            </FinButton>
            <FinButton
              variant="primary"
              :loading="busy"
              data-testid="run-preview-btn"
              @click="handlePreview"
            >
              Run Dry-Run Preview
            </FinButton>
          </div>
        </div>
      </FinCard>

      <!-- STEP 3: Dry-Run Preview & Duplicate Resolution -->
      <FinCard
        v-if="currentStep === 3"
        title="Step 3 — Dry-Run Preview & Duplicate Resolution"
      >
        <div class="space-y-5">
          <!-- KPI Strip -->
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg border border-[var(--fin-border)] bg-white/[0.03] p-3">
              <p class="text-[11px] text-[var(--fin-text-muted)]">
                Total Rows
              </p>
              <p class="mt-1 font-mono text-lg font-bold text-[var(--fin-text-primary)]">
                {{ activeBatch?.total_rows ?? previewRows.length }}
              </p>
            </div>
            <div class="rounded-lg border border-emerald-400/30 bg-emerald-500/10 p-3">
              <p class="text-[11px] text-emerald-300">
                Valid Rows
              </p>
              <p class="mt-1 font-mono text-lg font-bold text-emerald-200">
                {{ validRows.length }}
              </p>
            </div>
            <div class="rounded-lg border border-amber-400/30 bg-amber-500/10 p-3">
              <p class="text-[11px] text-amber-300">
                Flagged Duplicates
              </p>
              <p class="mt-1 font-mono text-lg font-bold text-amber-200">
                {{ duplicateRows.length }}
              </p>
            </div>
            <div class="rounded-lg border border-rose-400/30 bg-rose-500/10 p-3">
              <p class="text-[11px] text-rose-300">
                Error Rows
              </p>
              <p class="mt-1 font-mono text-lg font-bold text-rose-200">
                {{ errorRows.length }}
              </p>
            </div>
          </div>

          <!-- Optional Fallback Categories -->
          <div class="grid grid-cols-1 gap-4 rounded-lg border border-[var(--fin-border)] bg-white/[0.02] p-4 md:grid-cols-2">
            <FinCategorySelect
              v-model="defaultExpenseCategoryId"
              label="Fallback Expense Category (for unmatched rows)"
              domain-type="expense"
            />
            <FinCategorySelect
              v-model="defaultIncomeCategoryId"
              label="Fallback Income Category (for unmatched rows)"
              domain-type="income"
            />
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3">
            <FinTabs
              :model-value="previewTab"
              :items="previewTabs"
              @update:model-value="previewTab = $event as PreviewTab"
            />
            <FinButton
              v-if="errorRows.length > 0"
              variant="secondary"
              size="sm"
              data-testid="download-errors-btn"
              @click="downloadErrorRowsCsv"
            >
              <i class="zmdi zmdi-download" /> Download Error Rows CSV
            </FinButton>
          </div>

          <!-- Preview Rows Table -->
          <div
            v-if="activePreviewRows.length === 0"
            class="py-6"
          >
            <FinEmptyState
              title="No rows in this tab"
              description="Switch tabs above to review other rows from your CSV."
            />
          </div>
          <div
            v-else
            class="max-h-[400px] overflow-auto rounded-lg border border-[var(--fin-border)]"
          >
            <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
              <thead class="sticky top-0 bg-[var(--fin-surface-elevated)] text-[var(--fin-text-secondary)]">
                <tr>
                  <th
                    v-if="previewTab === 'duplicate'"
                    class="px-3 py-2 font-semibold"
                  >
                    Import Anyway
                  </th>
                  <th class="px-3 py-2 font-semibold">
                    Row #
                  </th>
                  <th class="px-3 py-2 font-semibold">
                    Date
                  </th>
                  <th class="px-3 py-2 font-semibold">
                    Description / Payee
                  </th>
                  <th class="px-3 py-2 font-semibold">
                    Type &amp; Suggested Category
                  </th>
                  <th class="px-3 py-2 text-right font-semibold">
                    Amount
                  </th>
                  <th
                    v-if="previewTab === 'error'"
                    class="px-3 py-2 font-semibold"
                  >
                    Validation Errors
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[var(--fin-border)]">
                <tr
                  v-for="row in activePreviewRows"
                  :key="row.id"
                >
                  <td
                    v-if="previewTab === 'duplicate'"
                    class="px-3 py-2"
                  >
                    <FinCheckbox
                      :model-value="includedDuplicateIds.includes(row.id)"
                      :label="`Include row ${row.row_number}`"
                      @update:model-value="toggleDuplicateRow(row.id, Boolean($event))"
                    />
                  </td>
                  <td class="px-3 py-2 font-mono text-[var(--fin-text-muted)]">
                    {{ row.row_number }}
                  </td>
                  <td class="whitespace-nowrap px-3 py-2 font-mono">
                    {{ row.normalized?.transaction_date ?? '—' }}
                  </td>
                  <td class="px-3 py-2">
                    <div class="font-medium text-[var(--fin-text-primary)]">
                      {{ row.normalized?.description ?? Object.values(row.raw_data).slice(0, 2).join(' · ') }}
                    </div>
                    <div
                      v-if="row.normalized?.payee"
                      class="text-[11px] text-[var(--fin-text-muted)]"
                    >
                      {{ row.normalized.payee }}
                    </div>
                  </td>
                  <td class="px-3 py-2">
                    <template v-if="row.normalized">
                      <FinBadge
                        :label="row.normalized.transaction_type"
                        :tone="row.normalized.transaction_type === 'income' ? 'income' : 'expense'"
                      />
                      <span
                        v-if="row.normalized.suggested_category_id"
                        class="ms-1.5 text-[11px] text-[var(--fin-text-secondary)]"
                      >
                        {{ categoryNameMap.get(row.normalized.suggested_category_id) ?? `#${row.normalized.suggested_category_id}` }}
                      </span>
                    </template>
                    <span
                      v-else
                      class="text-[var(--fin-text-muted)]"
                    >—</span>
                  </td>
                  <td class="whitespace-nowrap px-3 py-2 text-right font-mono">
                    <FinMoneyDisplay
                      v-if="row.normalized"
                      :amount="row.normalized.amount"
                      :currency-code="selectedAccountCurrency"
                      :color-mode="row.normalized.transaction_type === 'income' ? 'income' : 'expense'"
                    />
                    <span v-else>—</span>
                  </td>
                  <td
                    v-if="previewTab === 'error'"
                    class="px-3 py-2 text-rose-300"
                  >
                    {{ row.errors.join('; ') }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
            <FinButton
              variant="ghost"
              @click="currentStep = 2"
            >
              Back to Mapping
            </FinButton>
            <FinButton
              variant="primary"
              :loading="busy"
              :disabled="totalToImportCount === 0"
              data-testid="commit-import-btn"
              @click="handleCommit"
            >
              Import {{ totalToImportCount }} Row{{ totalToImportCount === 1 ? '' : 's' }}
            </FinButton>
          </div>
        </div>
      </FinCard>

      <!-- STEP 4: Completion -->
      <FinCard
        v-if="currentStep === 4 && activeBatch"
        title="Step 4 — Import Summary"
      >
        <div class="space-y-4">
          <div
            v-if="commitQueued || activeBatch.status === 'processing'"
            class="rounded-lg border border-sky-400/30 bg-sky-500/10 p-4 text-sm text-sky-200"
          >
            <i class="zmdi zmdi-refresh zmdi-hc-spin me-2" />
            Processing batch #{{ activeBatch.id }} in the background... This page will update automatically.
          </div>

          <div
            v-else
            class="rounded-lg border border-emerald-400/30 bg-emerald-500/10 p-4 text-sm text-emerald-200"
          >
            <i class="zmdi zmdi-check-circle me-2" />
            Import batch #{{ activeBatch.id }} finished with status
            <strong>{{ activeBatch.status }}</strong> —
            <strong>{{ activeBatch.imported_rows }}</strong> transactions posted to
            <strong>{{ activeBatch.financial_account_name ?? 'Account' }}</strong>.
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <FinButton
              variant="primary"
              @click="router.push({ name: 'transactions.index', query: { import_batch_id: String(activeBatch.id) } })"
            >
              View Imported Transactions
            </FinButton>
            <FinButton
              v-if="activeBatch.status === 'completed'"
              variant="danger"
              @click="promptRollback(activeBatch)"
            >
              Rollback This Batch
            </FinButton>
            <FinButton
              variant="ghost"
              @click="resetWizard"
            >
              Start Another Import
            </FinButton>
          </div>
        </div>
      </FinCard>

      <!-- Past Import Batches History -->
      <FinCard title="Past Import Batches">
        <div
          v-if="loadingHistory && pastBatches.length === 0"
          class="py-6 text-center text-xs text-[var(--fin-text-muted)]"
        >
          Loading import history...
        </div>
        <FinEmptyState
          v-else-if="pastBatches.length === 0"
          title="No CSV imports yet"
          description="Completed and pending CSV imports will appear here with one-click rollback support."
        />
        <div
          v-else
          class="overflow-x-auto"
        >
          <table class="min-w-full divide-y divide-[var(--fin-border)] text-left text-xs">
            <thead class="text-[var(--fin-text-secondary)]">
              <tr>
                <th class="px-3 py-2 font-semibold">
                  Batch
                </th>
                <th class="px-3 py-2 font-semibold">
                  File &amp; Account
                </th>
                <th class="px-3 py-2 font-semibold">
                  Status
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Imported / Total
                </th>
                <th class="px-3 py-2 text-right font-semibold">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--fin-border)]">
              <tr
                v-for="batch in pastBatches"
                :key="batch.id"
              >
                <td class="px-3 py-2 font-mono text-[var(--fin-text-muted)]">
                  #{{ batch.id }}
                </td>
                <td class="px-3 py-2">
                  <div class="font-medium text-[var(--fin-text-primary)]">
                    {{ batch.original_filename }}
                  </div>
                  <div class="text-[11px] text-[var(--fin-text-muted)]">
                    {{ batch.financial_account_name ?? `Account #${batch.financial_account_id}` }}
                  </div>
                </td>
                <td class="px-3 py-2">
                  <FinBadge
                    :label="batch.status"
                    :tone="batchStatusTone(batch.status)"
                  />
                </td>
                <td class="px-3 py-2 text-right font-mono">
                  {{ batch.imported_rows }} / {{ batch.total_rows }}
                </td>
                <td class="px-3 py-2 text-right">
                  <div class="inline-flex items-center gap-2">
                    <FinButton
                      v-if="batch.imported_rows > 0"
                      variant="ghost"
                      size="sm"
                      @click="router.push({ name: 'transactions.index', query: { import_batch_id: String(batch.id) } })"
                    >
                      View
                    </FinButton>
                    <FinButton
                      v-if="batch.status === 'completed'"
                      variant="danger"
                      size="sm"
                      :data-testid="`rollback-batch-${batch.id}`"
                      @click="promptRollback(batch)"
                    >
                      Rollback
                    </FinButton>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </FinCard>
    </div>

    <FinConfirmDialog
      :open="rollbackDialogOpen"
      title="Rollback Import Batch"
      :impact-summary="`This will void all ${rollbackTarget?.imported_rows ?? 0} transactions imported in batch #${rollbackTarget?.id ?? ''} and post reversing ledger entries. Reconciled transactions cannot be rolled back.`"
      confirm-label="Rollback Batch"
      tier="standard"
      :loading="busy"
      @confirm="confirmRollback"
      @cancel="rollbackDialogOpen = false"
    />
  </AppShell>
</template>
