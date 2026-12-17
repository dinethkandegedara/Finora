<script setup lang="ts">
import { onMounted, reactive } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinFormGrid from '@/components/ui/FinFormGrid.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinSelect from '@/components/ui/FinSelect.vue';
import AppShell from '@/layouts/AppShell.vue';
import { useAutomationStore } from '@/stores/automation';

const store = useAutomationStore();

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
                  @click="store.deleteRule(rule.id)"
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
                @click="store.deleteSubscription(sub.id)"
              >
                Remove
              </FinButton>
            </li>
          </ul>
        </FinCard>
      </div>
    </div>
  </AppShell>
</template>
