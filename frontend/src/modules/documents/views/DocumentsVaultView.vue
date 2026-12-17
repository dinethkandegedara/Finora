<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinFilterBar from '@/components/ui/FinFilterBar.vue';
import FinFormGrid from '@/components/ui/FinFormGrid.vue';
import FinMetricStrip from '@/components/ui/FinMetricStrip.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinProgressBar from '@/components/ui/FinProgressBar.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import EditDocumentMetadataModal from '@/modules/documents/components/EditDocumentMetadataModal.vue';
import FinDocumentPreviewModal from '@/modules/documents/components/FinDocumentPreviewModal.vue';
import FinDocumentUploader from '@/modules/documents/components/FinDocumentUploader.vue';
import AppShell from '@/layouts/AppShell.vue';
import { useDocumentsStore } from '@/stores/documents';
import { DOCUMENT_CATEGORY_OPTIONS, type FinancialDocumentItem } from '@/types/documents';

const store = useDocumentsStore();

const filters = reactive({
  search: '',
  document_category: '',
  expiration_status: '',
  unattached_only: false,
});

const editingDoc = ref<FinancialDocumentItem | null>(null);
const deletingDoc = ref<FinancialDocumentItem | null>(null);
const previewingDoc = ref<FinancialDocumentItem | null>(null);
const uploadModalOpen = ref(false);

const categoryOptions = [
  { value: '', label: 'All Categories' },
  ...DOCUMENT_CATEGORY_OPTIONS,
];

const expiryOptions = [
  { value: '', label: 'All Expirations' },
  { value: 'expired', label: 'Expired' },
  { value: 'expiring_30d', label: 'Expiring <= 30 Days' },
  { value: 'valid', label: 'Valid (> 30 Days)' },
  { value: 'no_expiry', label: 'No Expiry Date' },
];

const unattachedCount = computed(() =>
  store.documents.filter((d) => (d.attachments_count ?? 0) === 0).length,
);

const metrics = computed(() => [
  {
    id: 'total-docs',
    label: 'Total Vault Documents',
    value: String(store.storageUsage.document_count),
  },
  {
    id: 'storage-used',
    label: 'Private Storage Used',
    value: `${formatBytes(store.storageUsage.used_bytes)} / ${formatBytes(store.storageUsage.quota_bytes)}`,
  },
  {
    id: 'expiring',
    label: 'Expiring <= 30 Days',
    value: String(store.expiringDocuments.length),
  },
  {
    id: 'unattached',
    label: 'Unattached Inbox',
    value: String(unattachedCount.value),
  },
]);

function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function categoryLabel(cat: string): string {
  return DOCUMENT_CATEGORY_OPTIONS.find((o) => o.value === cat)?.label ?? cat;
}

function expiryBadge(expiresAt: string | null): { label: string; tone: 'neutral' | 'warning' | 'danger' | 'income' } {
  if (!expiresAt) return { label: 'No Expiry', tone: 'neutral' };
  const diffDays = Math.ceil((new Date(expiresAt).getTime() - Date.now()) / (1000 * 60 * 60 * 24));
  if (diffDays < 0) return { label: `Expired (${Math.abs(diffDays)}d ago)`, tone: 'danger' };
  if (diffDays <= 30) return { label: `Expires in ${diffDays}d`, tone: 'warning' };
  return { label: expiresAt.slice(0, 10), tone: 'income' };
}

const activeFilterChips = computed(() => {
  const chips: { key: string; label: string }[] = [];
  if (filters.document_category) {
    chips.push({ key: 'document_category', label: `Category: ${categoryLabel(filters.document_category)}` });
  }
  if (filters.expiration_status) {
    chips.push({ key: 'expiration_status', label: `Expiry: ${filters.expiration_status}` });
  }
  if (filters.unattached_only) {
    chips.push({ key: 'unattached_only', label: 'Unattached Only' });
  }
  return chips;
});

async function clearFilters(): Promise<void> {
  filters.search = '';
  filters.document_category = '';
  filters.expiration_status = '';
  filters.unattached_only = false;
  await applyFilters();
}

async function removeFilterChip(key: string): Promise<void> {
  if (key === 'document_category') filters.document_category = '';
  if (key === 'expiration_status') filters.expiration_status = '';
  if (key === 'unattached_only') filters.unattached_only = false;
  await applyFilters();
}

async function applyFilters(): Promise<void> {
  await store.fetchDocuments({
    search: filters.search || undefined,
    document_category: filters.document_category || undefined,
    expiration_status: filters.expiration_status || undefined,
    unattached_only: filters.unattached_only || undefined,
  });
}

async function confirmDelete(): Promise<void> {
  if (!deletingDoc.value) return;
  await store.deleteDocument(deletingDoc.value.id);
  deletingDoc.value = null;
}

onMounted(async () => {
  await Promise.all([
    store.fetchDocuments(),
    store.fetchStorageUsage(),
    store.fetchExpiring(30),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-white">
            Financial Document Vault
          </h1>
          <p class="text-xs text-white/60">
            Private, policy-authorized storage for receipts, pawn tickets, loan agreements, and statements.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <FinButton
            variant="primary"
            size="sm"
            @click="uploadModalOpen = true"
          >
            + Upload Document
          </FinButton>
          <slot name="header-actions" />
        </div>
      </div>

      <FinMetricStrip :items="metrics" />

      <FinCard title="Private Storage Quota">
        <div class="space-y-2">
          <div class="flex items-center justify-between text-xs text-white/70">
            <span>{{ formatBytes(store.storageUsage.used_bytes) }} used</span>
            <span>{{ store.storageUsage.usage_percent }}% of {{ formatBytes(store.storageUsage.quota_bytes) }}</span>
          </div>
          <FinProgressBar :value-pct="store.storageUsage.usage_percent" />
        </div>
      </FinCard>

      <FinFilterBar
        v-model:search="filters.search"
        search-placeholder="Search title, filename, reference #..."
        :active-count="activeFilterChips.length"
        :chips="activeFilterChips"
        @submit="applyFilters"
        @clear="clearFilters"
        @remove-chip="removeFilterChip"
      >
        <template #advanced>
          <FinFormGrid
            :cols="3"
            compact
          >
            <FinSelect
              v-model="filters.document_category"
              label="Category"
              :options="categoryOptions"
              @update:model-value="applyFilters"
            />
            <FinSelect
              v-model="filters.expiration_status"
              label="Expiration"
              :options="expiryOptions"
              @update:model-value="applyFilters"
            />
            <FinCheckbox
              v-model="filters.unattached_only"
              label="Unattached Only"
              @update:model-value="applyFilters"
            />
          </FinFormGrid>
        </template>
      </FinFilterBar>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="applyFilters"
      />

      <FinSkeleton
        v-if="store.loading"
        :lines="5"
      />

      <FinEmptyState
        v-else-if="store.documents.length === 0"
        title="No documents found"
        description="Upload receipts, pawn tickets, or bank statements to store them privately in your Finora Vault."
      />

      <FinCard
        v-else
        title="Vault Records"
      >
        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs text-[var(--fin-text-secondary)]">
            <thead class="border-b border-[var(--fin-border)] text-[11px] uppercase text-[var(--fin-text-muted)]">
              <tr>
                <th
                  scope="col"
                  class="px-3 py-2"
                >
                  Document
                </th>
                <th
                  scope="col"
                  class="px-3 py-2"
                >
                  Category
                </th>
                <th
                  scope="col"
                  class="px-3 py-2"
                >
                  Date
                </th>
                <th
                  scope="col"
                  class="px-3 py-2"
                >
                  Expiration
                </th>
                <th
                  scope="col"
                  class="px-3 py-2"
                >
                  Links
                </th>
                <th
                  scope="col"
                  class="px-3 py-2 text-right"
                >
                  Size
                </th>
                <th
                  scope="col"
                  class="px-3 py-2 text-right"
                >
                  Actions
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--fin-border)]">
              <tr
                v-for="doc in store.documents"
                :key="doc.id"
                class="hover:bg-[var(--fin-bg-input)]"
              >
                <td class="px-3 py-2.5">
                  <div class="font-medium text-[var(--fin-text-primary)]">
                    {{ doc.title }}
                  </div>
                  <div class="text-[11px] text-[var(--fin-text-muted)]">
                    {{ doc.original_filename }}
                    <span v-if="doc.reference_number"> · #{{ doc.reference_number }}</span>
                  </div>
                </td>
                <td class="px-3 py-2.5">
                  <FinBadge
                    tone="neutral"
                    :label="categoryLabel(doc.document_category)"
                  />
                </td>
                <td class="px-3 py-2.5 font-mono tabular-nums">
                  {{ doc.document_date ? doc.document_date.slice(0, 10) : '—' }}
                </td>
                <td class="px-3 py-2.5">
                  <FinBadge
                    :tone="expiryBadge(doc.expires_at).tone"
                    :label="expiryBadge(doc.expires_at).label"
                  />
                </td>
                <td class="px-3 py-2.5">
                  <FinBadge
                    tone="neutral"
                    :label="`${doc.attachments_count ?? 0} linked`"
                  />
                </td>
                <td class="px-3 py-2.5 text-right font-mono tabular-nums">
                  {{ formatBytes(doc.file_size_bytes) }}
                </td>
                <td class="px-3 py-2.5 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <FinButton
                      variant="ghost"
                      size="sm"
                      @click="previewingDoc = doc"
                    >
                      Preview
                    </FinButton>
                    <slot
                      name="row-preview-action"
                      :doc="doc"
                    />
                    <FinButton
                      variant="ghost"
                      size="sm"
                      @click="store.downloadDocument(doc)"
                    >
                      Download
                    </FinButton>
                    <FinButton
                      variant="ghost"
                      size="sm"
                      @click="editingDoc = doc"
                    >
                      Edit
                    </FinButton>
                    <FinButton
                      variant="danger"
                      size="sm"
                      @click="deletingDoc = doc"
                    >
                      Delete
                    </FinButton>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </FinCard>

      <FinModal
        :open="uploadModalOpen"
        title="Upload Private Document"
        @close="uploadModalOpen = false"
      >
        <FinDocumentUploader
          @uploaded="() => { uploadModalOpen = false; void applyFilters(); }"
        />
      </FinModal>

      <EditDocumentMetadataModal
        :open="editingDoc !== null"
        :document="editingDoc"
        @close="editingDoc = null"
      />

      <FinDocumentPreviewModal
        :open="previewingDoc !== null"
        :document="previewingDoc"
        @close="previewingDoc = null"
      />

      <FinConfirmDialog
        :open="deletingDoc !== null"
        title="Delete Document Permanently"
        :impact-summary="`Are you sure you want to permanently delete '${deletingDoc?.title ?? ''}' from private storage?`"
        confirm-label="Delete"
        @cancel="deletingDoc = null"
        @confirm="confirmDelete"
      />
    </div>
  </AppShell>
</template>
