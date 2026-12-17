<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinFormGrid from '@/components/ui/FinFormGrid.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import AppShell from '@/layouts/AppShell.vue';
import { useAutomationStore } from '@/stores/automation';
import { useToastStore } from '@/stores/toast';
import type { AutomationRuleItem, ScheduledReportSubscriptionItem } from '@/types/automation';

const store = useAutomationStore();
const toastStore = useToastStore();

const deletingRule = ref<AutomationRuleItem | null>(null);
const deletingSub = ref<ScheduledReportSubscriptionItem | null>(null);

const ruleForm = reactive({
  name: '',
  matchText: '',
  priority: '10',
});

const subForm = reactive<{
  name: string;
  report_type: string;
  cadence: 'weekly' | 'monthly';
  format: 'csv' | 'pdf';
}>({
  name: '',
  report_type: 'income_statement',
  cadence: 'monthly',
  format: 'pdf',
});

async function submitRule(): Promise<void> {
  if (!ruleForm.name || !ruleForm.matchText) return;
  await store.createRule({
    name: ruleForm.name,
    priority: Number(ruleForm.priority) || 10,
    conditions_json: [{ field: 'description', op: 'contains', value: ruleForm.matchText }],
    actions_json: [{ type: 'flag_alert' }],
  });
  ruleForm.name = '';
  ruleForm.matchText = '';
}

async function submitSub(): Promise<void> {
  if (!subForm.name) return;
  await store.createSubscription({ ...subForm });
  subForm.name = '';
}

async function confirmDeleteRule(): Promise<void> {
  if (!deletingRule.value) return;
  await store.deleteRule(deletingRule.value.id);
  toastStore.success('Automation rule deleted.');
  deletingRule.value = null;
}

async function confirmDeleteSub(): Promise<void> {
  if (!deletingSub.value) return;
  await store.deleteSubscription(deletingSub.value.id);
  toastStore.success('Scheduled subscription removed.');
  deletingSub.value = null;
}

onMounted(() => {
  void store.fetchRulesAndSubscriptions();
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div>
        <h1 class="text-xl font-semibold text-white">
          Automation Rules Studio & Scheduled Digests
        </h1>
        <p class="text-xs text-white/60">
          Deterministic IF/THEN transaction rules and recurring financial summary subscriptions.
        </p>
      </div>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="store.fetchRulesAndSubscriptions()"
      />

      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <FinCard title="Automation Rules">
          <form
            class="mb-4"
            @submit.prevent="submitRule"
          >
            <FinFormGrid
              :cols="3"
              compact
            >
              <FinInput
                v-model="ruleForm.name"
                label="Rule Name"
                placeholder="e.g. Uber Fuel"
                required
              />
              <FinInput
                v-model="ruleForm.matchText"
                label="If Description Contains"
                placeholder="e.g. Fuel"
                required
              />
              <FinButton
                type="submit"
                variant="primary"
                size="sm"
              >
                + Add Rule
              </FinButton>
            </FinFormGrid>
          </form>

          <ul class="space-y-2 text-xs">
            <li
              v-for="rule in store.rules"
              :key="rule.id"
              class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3 py-2"
            >
              <div>
                <div class="font-medium text-white">
                  {{ rule.name }}
                </div>
                <div class="text-[11px] text-white/50">
                  Priority {{ rule.priority }} · {{ rule.execution_count }} runs
                </div>
              </div>
              <div class="flex items-center gap-1.5">
                <FinBadge
                  :tone="rule.is_active ? 'income' : 'neutral'"
                  :label="rule.is_active ? 'Active' : 'Paused'"
                />
                <FinButton
                  size="sm"
                  variant="ghost"
                  @click="store.toggleRule(rule)"
                >
                  {{ rule.is_active ? 'Pause' : 'Enable' }}
                </FinButton>
                <FinButton
                  size="sm"
                  variant="danger"
                  @click="deletingRule = rule"
                >
                  Delete
                </FinButton>
              </div>
            </li>
          </ul>
        </FinCard>

        <FinCard title="Scheduled Financial Summary Subscriptions">
          <form
            class="mb-4"
            @submit.prevent="submitSub"
          >
            <FinFormGrid
              :cols="3"
              compact
            >
              <FinInput
                v-model="subForm.name"
                label="Digest Name"
                placeholder="e.g. Monthly P&L"
                required
              />
              <FinSelect
                v-model="subForm.cadence"
                label="Cadence"
                :options="[{ value: 'weekly', label: 'Weekly' }, { value: 'monthly', label: 'Monthly' }]"
              />
              <FinButton
                type="submit"
                variant="primary"
                size="sm"
              >
                + Subscribe
              </FinButton>
            </FinFormGrid>
          </form>

          <ul class="space-y-2 text-xs">
            <li
              v-for="sub in store.subscriptions"
              :key="sub.id"
              class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3 py-2"
            >
              <div>
                <div class="font-medium text-white">
                  {{ sub.name }}
                </div>
                <div class="text-[11px] text-white/50">
                  {{ sub.report_type }} · {{ sub.cadence }} · {{ sub.format.toUpperCase() }}
                </div>
              </div>
              <FinButton
                size="sm"
                variant="danger"
                @click="deletingSub = sub"
              >
                Remove
              </FinButton>
            </li>
          </ul>
        </FinCard>
      </div>
    </div>

    <FinConfirmDialog
      :open="deletingRule !== null"
      title="Delete Automation Rule"
      :impact-summary="`Delete automation rule '${deletingRule?.name ?? ''}'? Future transactions will no longer be evaluated against it.`"
      confirm-label="Delete Rule"
      @cancel="deletingRule = null"
      @confirm="confirmDeleteRule"
    />

    <FinConfirmDialog
      :open="deletingSub !== null"
      title="Remove Scheduled Subscription"
      :impact-summary="`Remove digest subscription '${deletingSub?.name ?? ''}'?`"
      confirm-label="Remove"
      @cancel="deletingSub = null"
      @confirm="confirmDeleteSub"
    />
  </AppShell>
</template>
