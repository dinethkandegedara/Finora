<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinErrorBanner,
  FinInput,
  FinMoneyDisplay,
  FinMoneyInput,
  FinProgressBar,
} from '@/components/ui';
import AppShell from '@/layouts/AppShell.vue';
import AdjustGoalModal from '@/modules/goals/components/AdjustGoalModal.vue';
import GoalContributionModal from '@/modules/goals/components/GoalContributionModal.vue';
import GoalProjectionSimulatorCard from '@/modules/goals/components/GoalProjectionSimulatorCard.vue';
import GoalWithdrawModal from '@/modules/goals/components/GoalWithdrawModal.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useGoalsStore } from '@/stores/goals';

const route = useRoute();
const router = useRouter();
const accountsStore = useAccountsStore();
const goalsStore = useGoalsStore();

const goalId = computed(() => Number(route.params.id));
const goal = computed(() => goalsStore.activeGoal);

const showContributeModal = ref(false);
const showWithdrawModal = ref(false);
const showAdjustModal = ref(false);
const addingMilestone = ref(false);

const newMilestone = reactive({
  title: '',
  target_amount: '',
});

const progressPct = computed(() => {
  if (!goal.value || Number(goal.value.target_amount) <= 0) return 0;
  return Math.min(100, Math.round((Number(goal.value.current_amount) / Number(goal.value.target_amount)) * 100));
});

async function submitCustomMilestone(): Promise<void> {
  if (!goal.value || !newMilestone.title.trim() || !newMilestone.target_amount) return;
  addingMilestone.value = true;
  try {
    await goalsStore.createMilestone(goal.value.id, newMilestone.title.trim(), newMilestone.target_amount);
    newMilestone.title = '';
    newMilestone.target_amount = '';
  } finally {
    addingMilestone.value = false;
  }
}

onMounted(async () => {
  await Promise.all([
    goalsStore.fetchGoalDetail(goalId.value),
    goalsStore.fetchProjection(goalId.value),
    accountsStore.fetchAccounts(),
  ]);
});
</script>

<template>
  <AppShell>
    <div
      v-if="goal"
      class="space-y-6"
    >
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <button
            type="button"
            class="mb-1 text-xs text-sky-300 hover:underline"
            @click="router.push({ name: 'goals.index' })"
          >
            &larr; Back to Goals
          </button>
          <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-2xl font-semibold text-white">{{ goal.name }}</h1>
            <FinBadge
              :label="goal.status"
              :tone="goal.status === 'completed' ? 'income' : 'transfer'"
            />
          </div>
          <p class="text-xs capitalize text-white/60">
            {{ goal.goal_type.replace(/_/g, ' ') }} &middot; Priority #{{ goal.priority }}
            <span v-if="goal.target_date">&middot; Target {{ goal.target_date }}</span>
          </p>
        </div>

        <div class="flex flex-wrap gap-2">
          <FinButton
            v-if="goal.goal_type === 'debt_free' && goal.linked_liability_id"
            variant="primary"
            @click="router.push(`/liabilities/${goal.linked_liability_id}`)"
          >
            Go to Linked Loan to Record Payment
          </FinButton>
          <template v-else>
            <FinButton
              variant="primary"
              @click="showContributeModal = true"
            >
              Contribute
            </FinButton>
            <FinButton
              variant="secondary"
              @click="showWithdrawModal = true"
            >
              Release Funds
            </FinButton>
          </template>
          <FinButton
            variant="ghost"
            @click="showAdjustModal = true"
          >
            Adjust Target
          </FinButton>
        </div>
      </div>

      <FinErrorBanner
        v-if="goalsStore.error"
        :message="goalsStore.error"
      />

      <!-- Progress Header Card -->
      <FinCard title="Goal Progress">
        <div class="space-y-3">
          <div class="flex flex-wrap items-baseline justify-between gap-2">
            <div class="text-2xl font-bold text-white">
              <FinMoneyDisplay
                :amount="goal.current_amount"
                :currency-code="goal.currency_code"
                color-mode="income"
              />
            </div>
            <div class="text-sm text-white/60">
              Target:
              <FinMoneyDisplay
                :amount="goal.target_amount"
                :currency-code="goal.currency_code"
                color-mode="neutral"
              />
              ({{ progressPct }}%)
            </div>
          </div>
          <FinProgressBar :value-pct="progressPct" />
        </div>
      </FinCard>

      <GoalProjectionSimulatorCard :goal="goal" />

      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <!-- Funding Accounts Breakdown -->
        <FinCard title="Funding Accounts Breakdown">
          <div
            v-if="(goal.funding_accounts ?? []).length > 0"
            class="space-y-2.5"
          >
            <div
              v-for="fa in goal.funding_accounts"
              :key="fa.id"
              class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs"
            >
              <span class="font-medium text-white">
                {{ fa.financial_account?.name ?? `Account #${fa.financial_account_id}` }}
              </span>
              <FinMoneyDisplay
                :amount="fa.earmarked_amount"
                :currency-code="goal.currency_code"
                color-mode="income"
              />
            </div>
          </div>
          <p
            v-else
            class="text-xs text-white/55"
          >
            No funding accounts linked yet.
          </p>
        </FinCard>

        <!-- Milestone Timeline -->
        <FinCard title="Milestones">
          <div class="space-y-2.5">
            <div
              v-for="m in goal.milestones ?? []"
              :key="m.id"
              class="flex items-center justify-between rounded-lg border border-white/10 bg-white/5 px-3 py-2 text-xs"
            >
              <div class="flex items-center gap-2">
                <i
                  class="zmdi"
                  :class="m.is_reached ? 'zmdi-check-circle text-emerald-400' : 'zmdi-circle-o text-white/40'"
                />
                <span class="font-medium text-white">{{ m.title }}</span>
              </div>
              <FinMoneyDisplay
                :amount="m.target_amount"
                :currency-code="goal.currency_code"
                :color-mode="m.is_reached ? 'income' : 'neutral'"
              />
            </div>

            <form
              class="mt-3 grid grid-cols-1 gap-2 border-t border-white/10 pt-3 sm:grid-cols-3"
              @submit.prevent="submitCustomMilestone"
            >
              <FinInput
                v-model="newMilestone.title"
                label="Custom Milestone"
                placeholder="e.g., Deposit Ready"
              />
              <FinMoneyInput
                v-model="newMilestone.target_amount"
                label="Target"
                :currency-code="goal.currency_code"
              />
              <div class="flex items-end">
                <FinButton
                  type="submit"
                  variant="secondary"
                  size="sm"
                  :loading="addingMilestone"
                >
                  + Add Milestone
                </FinButton>
              </div>
            </form>
          </div>
        </FinCard>
      </div>

      <!-- Contribution History -->
      <FinCard title="Contribution &amp; Release History">
        <div
          v-if="(goal.contributions ?? []).length > 0"
          class="overflow-x-auto"
        >
          <table class="w-full text-left text-xs">
            <thead>
              <tr class="border-b border-white/10 text-white/55">
                <th class="pb-2">Date</th>
                <th class="pb-2">Type</th>
                <th class="pb-2">Notes</th>
                <th class="pb-2 text-right">Amount</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="c in goal.contributions"
                :key="c.id"
                class="border-b border-white/5 text-white/85"
              >
                <td class="py-2">{{ c.contribution_date }}</td>
                <td class="py-2 capitalize">{{ c.contribution_type.replace('_', ' ') }}</td>
                <td class="py-2 text-white/60">{{ c.notes ?? '—' }}</td>
                <td class="py-2 text-right">
                  <FinMoneyDisplay
                    :amount="c.amount"
                    :currency-code="goal.currency_code"
                    :color-mode="c.contribution_type === 'release' ? 'expense' : 'income'"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p
          v-else
          class="text-xs text-white/55"
        >
          No contributions recorded yet.
        </p>
      </FinCard>

      <GoalContributionModal
        :open="showContributeModal"
        :goal="goal"
        @close="showContributeModal = false"
      />
      <GoalWithdrawModal
        :open="showWithdrawModal"
        :goal="goal"
        @close="showWithdrawModal = false"
      />
      <AdjustGoalModal
        :open="showAdjustModal"
        :goal="goal"
        @close="showAdjustModal = false"
      />
    </div>
  </AppShell>
</template>
