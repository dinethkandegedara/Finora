<script setup lang="ts">
import { computed } from 'vue';
import type { ApiPaginationMeta } from '@/types/api';
import FinButton from './FinButton.vue';
import FinEmptyState from './FinEmptyState.vue';
import FinSkeleton from './FinSkeleton.vue';

export type SortDirection = 'asc' | 'desc';

export interface DataTableColumn {
  key: string;
  label: string;
  sortable?: boolean;
  align?: 'left' | 'right' | 'center';
  numeric?: boolean;
  widthClass?: string;
  hideOnMobile?: boolean;
}

export interface DataTableSort {
  key: string;
  dir: SortDirection;
}

export type TableRow = Record<string, unknown>;

interface Props {
  columns: DataTableColumn[];
  rows: TableRow[];
  rowKey?: string;
  loading?: boolean;
  loadingRows?: number;
  selectable?: boolean;
  selectedIds?: (string | number)[];
  sortBy?: string | null;
  sortDir?: SortDirection;
  pagination?: ApiPaginationMeta | null;
  emptyTitle?: string;
  emptyDescription?: string;
  caption?: string;
}

const props = withDefaults(defineProps<Props>(), {
  rowKey: 'id',
  loading: false,
  loadingRows: 5,
  selectable: false,
  selectedIds: () => [],
  sortBy: null,
  sortDir: 'asc',
  pagination: null,
  emptyTitle: 'No records found',
  emptyDescription: 'Adjust your filters or add a new record to get started.',
  caption: undefined,
});

const emit = defineEmits<{
  (e: 'update:sort', value: DataTableSort): void;
  (e: 'update:page', page: number): void;
  (e: 'update:selectedIds', ids: (string | number)[]): void;
  (e: 'row-click', row: TableRow): void;
}>();

function getRowId(row: TableRow, index: number): string | number {
  const raw = row[props.rowKey];
  if (typeof raw === 'string' || typeof raw === 'number') {
    return raw;
  }
  return index;
}

const pageRowIds = computed<(string | number)[]>(() =>
  props.rows.map((row, idx) => getRowId(row, idx)),
);

const allCurrentPageSelected = computed<boolean>(
  () =>
    pageRowIds.value.length > 0 &&
    pageRowIds.value.every((id) => props.selectedIds.includes(id)),
);

function isSelected(id: string | number): boolean {
  return props.selectedIds.includes(id);
}

function toggleSelectAll(event: Event): void {
  const checked = (event.target as HTMLInputElement).checked;
  if (checked) {
    const merged = Array.from(new Set([...props.selectedIds, ...pageRowIds.value]));
    emit('update:selectedIds', merged);
  } else {
    const pageSet = new Set(pageRowIds.value);
    emit(
      'update:selectedIds',
      props.selectedIds.filter((id) => !pageSet.has(id)),
    );
  }
}

function toggleRowSelection(id: string | number): void {
  if (isSelected(id)) {
    emit(
      'update:selectedIds',
      props.selectedIds.filter((item) => item !== id),
    );
  } else {
    emit('update:selectedIds', [...props.selectedIds, id]);
  }
}

function handleSort(column: DataTableColumn): void {
  if (!column.sortable) {
    return;
  }
  const nextDir: SortDirection =
    props.sortBy === column.key && props.sortDir === 'asc' ? 'desc' : 'asc';
  emit('update:sort', { key: column.key, dir: nextDir });
}

function ariaSortFor(column: DataTableColumn): 'ascending' | 'descending' | 'none' | undefined {
  if (!column.sortable) {
    return undefined;
  }
  if (props.sortBy !== column.key) {
    return 'none';
  }
  return props.sortDir === 'asc' ? 'ascending' : 'descending';
}

function alignmentClass(column: DataTableColumn): string {
  const align = column.align ?? (column.numeric ? 'right' : 'left');
  if (align === 'right') return 'text-right';
  if (align === 'center') return 'text-center';
  return 'text-left';
}

function formatCell(row: TableRow, key: string): string {
  const val = row[key];
  if (val === null || val === undefined) {
    return '—';
  }
  return String(val);
}
</script>

<template>
  <div class="fin-card overflow-hidden">
    <div
      v-if="loading"
      class="p-2"
    >
      <FinSkeleton
        variant="table-row"
        :count="loadingRows"
        :columns="Math.max(1, columns.length + (selectable ? 1 : 0))"
      />
    </div>

    <div v-else-if="rows.length === 0">
      <slot name="empty">
        <FinEmptyState
          variant="filtered"
          :title="emptyTitle"
          :description="emptyDescription"
        />
      </slot>
    </div>

    <template v-else>
      <div class="table-responsive">
        <table class="w-full border-collapse text-sm">
          <caption
            v-if="caption"
            class="sr-only"
          >
            {{ caption }}
          </caption>
          <thead>
            <tr class="border-b border-[var(--fin-border-subtle)] bg-[var(--fin-bg-card-elevated)] text-xs font-medium uppercase tracking-wider text-[var(--fin-text-secondary)]">
              <th
                v-if="selectable"
                scope="col"
                class="w-11 px-4 py-3 text-left"
              >
                <input
                  type="checkbox"
                  :checked="allCurrentPageSelected"
                  aria-label="Select all rows on this page"
                  class="h-4 w-4 accent-sky-400"
                  @change="toggleSelectAll"
                >
              </th>

              <th
                v-for="col in columns"
                :key="col.key"
                scope="col"
                :aria-sort="ariaSortFor(col)"
                class="px-4 py-3 font-medium"
                :class="[
                  alignmentClass(col),
                  col.widthClass ?? '',
                  col.hideOnMobile ? 'hidden md:table-cell' : '',
                ]"
              >
                <button
                  v-if="col.sortable"
                  type="button"
                  class="inline-flex items-center gap-1.5 uppercase tracking-wider transition-colors hover:text-[var(--fin-text-primary)]"
                  @click="handleSort(col)"
                >
                  <span>{{ col.label }}</span>
                  <i
                    class="zmdi text-sm"
                    :class="
                      sortBy === col.key
                        ? sortDir === 'asc'
                          ? 'zmdi-caret-up text-[var(--fin-transfer)]'
                          : 'zmdi-caret-down text-[var(--fin-transfer)]'
                        : 'zmdi-unfold-more opacity-50'
                    "
                    aria-hidden="true"
                  />
                </button>
                <span v-else>{{ col.label }}</span>
              </th>
            </tr>
          </thead>

          <tbody class="divide-y divide-[var(--fin-border-subtle)]">
            <tr
              v-for="(row, rowIndex) in rows"
              :key="String(getRowId(row, rowIndex))"
              class="transition-colors hover:bg-[var(--fin-bg-card-hover)]"
              @click="emit('row-click', row)"
            >
              <td
                v-if="selectable"
                class="w-11 px-4 py-3"
                @click.stop
              >
                <input
                  type="checkbox"
                  :checked="isSelected(getRowId(row, rowIndex))"
                  :aria-label="`Select row ${String(getRowId(row, rowIndex))}`"
                  class="h-4 w-4 accent-sky-400"
                  @change="toggleRowSelection(getRowId(row, rowIndex))"
                >
              </td>

              <td
                v-for="col in columns"
                :key="col.key"
                class="px-4 py-3 text-[var(--fin-text-primary)]"
                :class="[
                  alignmentClass(col),
                  col.numeric ? 'fin-tabular font-medium' : '',
                  col.hideOnMobile ? 'hidden md:table-cell' : '',
                ]"
              >
                <slot
                  :name="`cell-${col.key}`"
                  :row="row"
                  :value="row[col.key]"
                >
                  {{ formatCell(row, col.key) }}
                </slot>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <footer
        v-if="pagination"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--fin-border-subtle)] px-4 py-3 text-xs text-[var(--fin-text-muted)]"
      >
        <p class="fin-tabular">
          Showing
          <strong class="text-[var(--fin-text-primary)]">{{ pagination.from ?? 0 }}</strong>–<strong
            class="text-[var(--fin-text-primary)]"
          >{{ pagination.to ?? 0 }}</strong>
          of
          <strong class="text-[var(--fin-text-primary)]">{{ pagination.total }}</strong>
        </p>

        <div class="flex items-center gap-2">
          <FinButton
            variant="secondary"
            size="sm"
            :disabled="pagination.current_page <= 1"
            @click="emit('update:page', pagination.current_page - 1)"
          >
            Previous
          </FinButton>
          <span class="fin-tabular px-2 text-[var(--fin-text-secondary)]">
            Page {{ pagination.current_page }} / {{ Math.max(1, pagination.last_page) }}
          </span>
          <FinButton
            variant="secondary"
            size="sm"
            :disabled="pagination.current_page >= pagination.last_page"
            @click="emit('update:page', pagination.current_page + 1)"
          >
            Next
          </FinButton>
        </div>
      </footer>
    </template>
  </div>
</template>
