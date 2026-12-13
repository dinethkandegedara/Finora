<script setup lang="ts">
import { onMounted, ref } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import AppShell from '@/layouts/AppShell.vue';
import CategorizationRuleModal from '@/modules/categories/components/CategorizationRuleModal.vue';
import CategorySectionNav from '@/modules/categories/components/CategorySectionNav.vue';
import RuleDryRunModal from '@/modules/categories/components/RuleDryRunModal.vue';
import { apiClient } from '@/services/api/client';
import { useCategoriesStore } from '@/stores/categories';
import { useTagsStore } from '@/stores/tags';
import { useToastStore } from '@/stores/toast';
import type { ApiSuccessResponse } from '@/types/api';
import type { CategorizationRule } from '@/types/categories';

const categoriesStore = useCategoriesStore();
const tagsStore = useTagsStore();
const toastStore = useToastStore();

const rules = ref<CategorizationRule[]>([]);
const loading = ref<boolean>(false);
const error = ref<string | null>(null);

const ruleModalOpen = ref<boolean>(false);
const editingRule = ref<CategorizationRule | null>(null);
const dryRunOpen = ref<boolean>(false);

const deleteDialogOpen = ref<boolean>(false);
const deletingRule = ref<CategorizationRule | null>(null);
const deleteLoading = ref<boolean>(false);

async function fetchRules(): Promise<void> {
  loading.value = true;
  error.value = null;
  try {
    const res = await apiClient.get<ApiSuccessResponse<CategorizationRule[]>>(
      '/categorization-rules',
    );
    rules.value = res.data.data;
  } catch (err: unknown) {
    error.value = err instanceof Error ? err.message : 'Unable to load categorization rules.';
  } finally {
    loading.value = false;
  }
}

function openCreate(): void {
  editingRule.value = null;
  ruleModalOpen.value = true;
}

function openEdit(rule: CategorizationRule): void {
  editingRule.value = rule;
  ruleModalOpen.value = true;
}

function requestDelete(rule: CategorizationRule): void {
  deletingRule.value = rule;
  deleteDialogOpen.value = true;
}

async function confirmDelete(): Promise<void> {
  if (!deletingRule.value) return;
  deleteLoading.value = true;
  try {
    await apiClient.delete(`/categorization-rules/${deletingRule.value.id}`);
    toastStore.success('Rule deleted', `${deletingRule.value.name} removed.`);
    deleteDialogOpen.value = false;
    deletingRule.value = null;
    await fetchRules();
  } catch (err: unknown) {
    toastStore.error('Delete failed', err instanceof Error ? err.message : 'Unable to delete rule.');
  } finally {
    deleteLoading.value = false;
  }
}

async function toggleActive(rule: CategorizationRule): Promise<void> {
  await apiClient.patch(`/categorization-rules/${rule.id}`, { is_active: !rule.is_active });
  await fetchRules();
}

function conditionSummary(rule: CategorizationRule): string {
  const joiner = rule.match_logic === 'any' ? ' OR ' : ' AND ';
  return rule.conditions_json
    .map((c) => `${c.field} ${c.operator} "${String(c.value)}"`)
    .join(joiner);
}

onMounted(async () => {
  await Promise.all([
    fetchRules(),
    categoriesStore.fetchAllFlat(false),
    tagsStore.fetchTags(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <CategorySectionNav />
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight text-[var(--fin-text-primary)]">
            Categorization Rules
          </h1>
          <p class="text-sm text-[var(--fin-text-muted)]">
            Automatically assign categories and tags during transaction entry and CSV imports.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <FinButton
            variant="secondary"
            @click="dryRunOpen = true"
          >
            Test Rules (Dry Run)
          </FinButton>
          <FinButton
            variant="primary"
            @click="openCreate"
          >
            + Add Rule
          </FinButton>
        </div>
      </div>

      <FinErrorBanner
        v-if="error"
        :message="error"
      />

      <FinEmptyState
        v-if="!loading && rules.length === 0"
        icon="zmdi zmdi-settings"
        title="No categorization rules yet"
        description="Create deterministic rules to auto-categorize recurring merchants, ride-hailing trips, or salary deposits."
      >
        <template #action>
          <FinButton
            variant="primary"
            @click="openCreate"
          >
            Create First Rule
          </FinButton>
        </template>
      </FinEmptyState>

      <div
        v-else
        class="space-y-3"
      >
        <FinCard
          v-for="rule in rules"
          :key="rule.id"
          class="flex flex-wrap items-center justify-between gap-4"
        >
          <div class="space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <FinBadge
                :label="`#${rule.priority}`"
                tone="neutral"
              />
              <span class="font-semibold text-[var(--fin-text-primary)]">{{ rule.name }}</span>
              <FinBadge
                :label="rule.is_active ? 'Active' : 'Paused'"
                :tone="rule.is_active ? 'income' : 'neutral'"
              />
              <FinBadge
                v-if="rule.assign_category_name"
                :label="`→ ${rule.assign_category_name}`"
                tone="transfer"
              />
            </div>
            <p class="text-xs text-[var(--fin-text-muted)]">
              IF {{ conditionSummary(rule) }} · {{ rule.hit_count }} matches
            </p>
          </div>

          <div class="flex items-center gap-1">
            <FinButton
              variant="ghost"
              size="sm"
              @click="toggleActive(rule)"
            >
              {{ rule.is_active ? 'Pause' : 'Enable' }}
            </FinButton>
            <FinButton
              variant="ghost"
              size="sm"
              @click="openEdit(rule)"
            >
              Edit
            </FinButton>
            <FinButton
              variant="ghost"
              size="sm"
              @click="requestDelete(rule)"
            >
              Delete
            </FinButton>
          </div>
        </FinCard>
      </div>
    </div>

    <CategorizationRuleModal
      v-model:open="ruleModalOpen"
      :rule="editingRule"
      @saved="fetchRules"
    />

    <RuleDryRunModal v-model:open="dryRunOpen" />

    <FinConfirmDialog
      v-model:open="deleteDialogOpen"
      title="Delete Categorization Rule"
      :impact-summary="deletingRule ? `Deleting '${deletingRule.name}' stops future auto-categorization for this rule. Existing transactions are unaffected.` : ''"
      confirm-label="Delete Rule"
      :loading="deleteLoading"
      @confirm="confirmDelete"
    />
  </AppShell>
</template>
