<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinMoneyDisplay from '@/components/ui/FinMoneyDisplay.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import FinTabs, { type TabItem } from '@/components/ui/FinTabs.vue';
import AppShell from '@/layouts/AppShell.vue';
import CategoryFormModal from '@/modules/categories/components/CategoryFormModal.vue';
import CategoryMergeModal from '@/modules/categories/components/CategoryMergeModal.vue';
import CategorySectionNav from '@/modules/categories/components/CategorySectionNav.vue';
import { useCategoriesStore } from '@/stores/categories';
import { useToastStore } from '@/stores/toast';
import type { CategoryDomainType, CategoryNode, CategorySummaryNode } from '@/types/categories';

const categoriesStore = useCategoriesStore();
const toastStore = useToastStore();

const activeDomain = ref<CategoryDomainType>('expense');
const searchQuery = ref<string>('');
const expandedIds = ref<Set<number>>(new Set());

const formModalOpen = ref<boolean>(false);
const editingCategory = ref<CategoryNode | null>(null);
const defaultParentId = ref<number | null>(null);

const mergeModalOpen = ref<boolean>(false);
const mergingCategory = ref<CategoryNode | null>(null);

const archiveDialogOpen = ref<boolean>(false);
const archivingCategory = ref<CategoryNode | null>(null);
const archiveLoading = ref<boolean>(false);

const domainTabs: TabItem[] = [
  { id: 'expense', label: 'Expense' },
  { id: 'income', label: 'Income' },
  { id: 'asset', label: 'Asset' },
  { id: 'liability', label: 'Liability' },
];

const showArchivedToggle = computed<boolean>({
  get: () => categoriesStore.includeArchived,
  set: (val: boolean) => {
    void categoriesStore.fetchTree(activeDomain.value, val);
  },
});

const summaryLookup = computed<Map<number, CategorySummaryNode>>(() => {
  const map = new Map<number, CategorySummaryNode>();
  const summary = categoriesStore.summaryByDomain[activeDomain.value];
  const walk = (nodes: CategorySummaryNode[]): void => {
    for (const n of nodes) {
      map.set(n.id, n);
      if (n.children.length > 0) walk(n.children);
    }
  };
  if (summary) walk(summary.categories);
  return map;
});

const baseCurrency = computed<string>(
  () => categoriesStore.summaryByDomain[activeDomain.value]?.base_currency_code ?? 'USD',
);

interface FlattenedRow {
  node: CategoryNode;
  hasChildren: boolean;
  childCount: number;
}

const visibleRows = computed<FlattenedRow[]>(() => {
  const needle = searchQuery.value.trim().toLowerCase();
  const rows: FlattenedRow[] = [];

  const matchesSearch = (node: CategoryNode): boolean => {
    if (!needle) return true;
    if (node.name.toLowerCase().includes(needle)) return true;
    return (node.children ?? []).some(matchesSearch);
  };

  const walk = (nodes: CategoryNode[]): void => {
    for (const node of nodes) {
      if (!matchesSearch(node)) continue;
      const kids = node.children ?? [];
      rows.push({
        node,
        hasChildren: kids.length > 0,
        childCount: kids.length,
      });
      if (kids.length > 0 && (needle !== '' || expandedIds.value.has(node.id))) {
        walk(kids);
      }
    }
  };

  walk(categoriesStore.treeByDomain[activeDomain.value] ?? []);
  return rows;
});

function toggleExpand(id: number): void {
  const next = new Set(expandedIds.value);
  if (next.has(id)) next.delete(id);
  else next.add(id);
  expandedIds.value = next;
}

function openCreate(parentId: number | null = null): void {
  editingCategory.value = null;
  defaultParentId.value = parentId;
  formModalOpen.value = true;
}

function openEdit(node: CategoryNode): void {
  editingCategory.value = node;
  defaultParentId.value = node.parent_id;
  formModalOpen.value = true;
}

function openMerge(node: CategoryNode): void {
  mergingCategory.value = node;
  mergeModalOpen.value = true;
}

function requestArchive(node: CategoryNode): void {
  archivingCategory.value = node;
  archiveDialogOpen.value = true;
}

async function confirmArchive(): Promise<void> {
  if (!archivingCategory.value) return;
  archiveLoading.value = true;
  try {
    const hasKids = (archivingCategory.value.children?.length ?? 0) > 0;
    await categoriesStore.archiveCategory(archivingCategory.value.id, activeDomain.value, hasKids);
    toastStore.success('Category archived', `${archivingCategory.value.name} has been archived.`);
    archiveDialogOpen.value = false;
    archivingCategory.value = null;
  } catch (err: unknown) {
    toastStore.error('Archive failed', err instanceof Error ? err.message : 'Unable to archive category.');
  } finally {
    archiveLoading.value = false;
  }
}

async function handleUnarchive(node: CategoryNode): Promise<void> {
  try {
    await categoriesStore.unarchiveCategory(node.id, activeDomain.value);
    toastStore.success('Category restored', `${node.name} is active again.`);
  } catch (err: unknown) {
    toastStore.error('Restore failed', err instanceof Error ? err.message : 'Unable to restore category.');
  }
}

async function loadDomainData(): Promise<void> {
  const now = new Date();
  const dateFrom = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-01`;
  const dateTo = now.toISOString().slice(0, 10);

  await Promise.all([
    categoriesStore.fetchTree(activeDomain.value),
    categoriesStore.fetchSummary(activeDomain.value, dateFrom, dateTo).catch(() => undefined),
  ]);
}

watch(activeDomain, () => {
  void loadDomainData();
});

onMounted(() => {
  void loadDomainData();
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <CategorySectionNav />
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight text-[var(--fin-text-primary)]">
            Categories &amp; Organization
          </h1>
          <p class="text-sm text-[var(--fin-text-muted)]">
            Organize income, expenses, assets, and liabilities in a 3-level hierarchy linked to your ledger.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <FinButton
            variant="primary"
            @click="openCreate(null)"
          >
            <i
              class="zmdi zmdi-plus mr-1.5"
              aria-hidden="true"
            />
            Add Category
          </FinButton>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-4">
        <FinTabs
          :model-value="activeDomain"
          :items="domainTabs"
          @update:model-value="activeDomain = $event as CategoryDomainType"
        />

        <div class="flex flex-wrap items-center gap-3">
          <FinInput
            v-model="searchQuery"
            placeholder="Search categories…"
            class="w-56"
          />
          <FinCheckbox
            v-model="showArchivedToggle"
            label="Show Archived"
          />
        </div>
      </div>

      <FinErrorBanner
        v-if="categoriesStore.error"
        :message="categoriesStore.error"
      />

      <FinCard v-if="categoriesStore.loading && visibleRows.length === 0">
        <div class="space-y-3">
          <FinSkeleton
            v-for="n in 5"
            :key="n"
            height="44px"
          />
        </div>
      </FinCard>

      <FinEmptyState
        v-else-if="visibleRows.length === 0"
        icon="zmdi zmdi-label"
        title="No categories found"
        description="Create a custom category or clear your search filter."
      >
        <template #action>
          <FinButton
            variant="primary"
            @click="openCreate(null)"
          >
            Add Category
          </FinButton>
        </template>
      </FinEmptyState>

      <FinCard v-else>
        <div class="divide-y divide-[var(--fin-border-subtle)]">
          <div
            v-for="row in visibleRows"
            :key="row.node.id"
            class="flex flex-wrap items-center justify-between gap-3 py-3"
            :style="{ paddingLeft: `${row.node.depth * 24}px` }"
          >
            <div class="flex items-center gap-3">
              <button
                v-if="row.hasChildren"
                type="button"
                class="flex h-6 w-6 items-center justify-center rounded text-[var(--fin-text-muted)] hover:bg-[var(--fin-bg-elevated)]"
                :aria-label="expandedIds.has(row.node.id) ? `Collapse ${row.node.name}` : `Expand ${row.node.name}`"
                @click="toggleExpand(row.node.id)"
              >
                <i
                  :class="expandedIds.has(row.node.id) ? 'zmdi zmdi-chevron-down' : 'zmdi zmdi-chevron-right'"
                  aria-hidden="true"
                />
              </button>
              <span
                v-else
                class="inline-block w-6"
              />

              <span
                class="flex h-8 w-8 items-center justify-center rounded-lg text-white"
                :style="{ backgroundColor: row.node.color_token }"
              >
                <i
                  :class="`zmdi ${row.node.icon_key}`"
                  aria-hidden="true"
                />
              </span>

              <div>
                <div class="flex items-center gap-2">
                  <span class="font-medium text-[var(--fin-text-primary)]">{{ row.node.name }}</span>
                  <FinBadge
                    v-if="row.childCount > 0"
                    :label="`${row.childCount} sub`"
                    tone="neutral"
                  />
                  <FinBadge
                    v-if="row.node.is_archived"
                    label="Archived"
                    tone="neutral"
                  />
                </div>
                <p
                  v-if="row.node.description"
                  class="text-xs text-[var(--fin-text-muted)]"
                >
                  {{ row.node.description }}
                </p>
              </div>
            </div>

            <div class="flex items-center gap-3">
              <FinMoneyDisplay
                :amount="summaryLookup.get(row.node.id)?.rolled_up_base_total ?? '0.0000'"
                :currency-code="baseCurrency"
                class="text-sm font-medium text-[var(--fin-text-secondary)]"
              />

              <div class="flex items-center gap-1">
                <FinButton
                  v-if="row.node.depth < 2 && !row.node.is_archived"
                  variant="ghost"
                  size="sm"
                  @click="openCreate(row.node.id)"
                >
                  + Subcategory
                </FinButton>
                <FinButton
                  variant="ghost"
                  size="sm"
                  @click="openEdit(row.node)"
                >
                  Edit
                </FinButton>
                <FinButton
                  v-if="!row.node.is_archived"
                  variant="ghost"
                  size="sm"
                  @click="openMerge(row.node)"
                >
                  Merge
                </FinButton>
                <FinButton
                  v-if="!row.node.is_archived"
                  variant="ghost"
                  size="sm"
                  @click="requestArchive(row.node)"
                >
                  Archive
                </FinButton>
                <FinButton
                  v-else
                  variant="ghost"
                  size="sm"
                  @click="handleUnarchive(row.node)"
                >
                  Restore
                </FinButton>
              </div>
            </div>
          </div>
        </div>
      </FinCard>
    </div>

    <CategoryFormModal
      v-model:open="formModalOpen"
      :domain-type="activeDomain"
      :category="editingCategory"
      :default-parent-id="defaultParentId"
    />

    <CategoryMergeModal
      v-model:open="mergeModalOpen"
      :source-category="mergingCategory"
    />

    <FinConfirmDialog
      v-model:open="archiveDialogOpen"
      title="Archive Category"
      :impact-summary="archivingCategory ? `Archiving ${archivingCategory.name} hides it from new entries while preserving historical reports.` : ''"
      confirm-label="Archive Category"
      :loading="archiveLoading"
      @confirm="confirmArchive"
    />
  </AppShell>
</template>
