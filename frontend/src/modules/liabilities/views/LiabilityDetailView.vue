<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinConfirmDialog,
  FinErrorBanner,
  FinMetricStrip,
  FinMoneyDisplay,
  FinProgressBar,
  FinTabs,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import EarlySettlementModal from '@/modules/liabilities/components/EarlySettlementModal.vue';
import FinEntityDocumentsSection from '@/modules/documents/components/FinEntityDocumentsSection.vue';
import RecordLoanRepaymentDrawer from '@/modules/liabilities/components/RecordLoanRepaymentDrawer.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useLiabilitiesStore } from '@/stores/liabilities';
import { useToastStore } from '@/stores/toast';
import type { LiabilityPaymentItem, LiabilityScheduleItem } from '@/types/liabilities';

const route = useRoute();
const router = useRouter();
const accountsStore = useAccountsStore();
const liabilitiesStore = useLiabilitiesStore();
const toastStore = useToastStore();

const activeTab = ref<'schedule' | 'payments'>('schedule');
const showRepayDrawer = ref(false);
const showSettlementModal = ref(false);
const prefillSchedule = ref<LiabilityScheduleItem | null>(null);
const voidTarget = ref<LiabilityPaymentItem | null>(null);

const loan = computed(() => liabilitiesStore.activeLiability);
const isClosed = computed(() =>
  loan.value !== null && ['paid_off', 'settled_early', 'closed'].includes(loan.value.status),
);

const tabs = computed(() => [
  { id: 'schedule', label: `Amortization Schedule (${loan.value?.schedules?.length ?? 0})` },
  { id: 'payments', label: `Payment History (${loan.value?.payments?.length ?? 0})` },
]);

const payoffPct = computed(() => {
  if (!loan.value) return 0;
  const orig = Number(loan.value.principal_original) || 0;
  if (orig <= 0) return 0;
  return Math.min(100, Math.round(((orig - (Number(loan.value.principal_outstanding) || 0)) / orig) * 100));
});

const kpiItems = computed<MetricStripItem[]>(() => {
  if (!loan.value) return [];
  const cur = loan.value.currency_code;
  const unpaidExtras =
    (Number(loan.value.accrued_interest_unpaid) || 0) + (Number(loan.value.unpaid_fees) || 0);
  return [
    {
      id: 'original',
      label: 'Original Principal',
      value: formatDecimalMoney(loan.value.principal_original, { currencyCode: cur }),
      caption: `${Number(loan.value.interest_rate).toFixed(2)}% ${loan.value.interest_convention.replace('_', ' ')}`,
      tone: 'neutral',
    },
    {
      id: 'remaining',
      label: 'Remaining Principal',
      value: formatDecimalMoney(loan.value.principal_outstanding, { currencyCode: cur }),
      caption: `${payoffPct.value}% paid off`,
      tone: isClosed.value ? 'income' : 'expense',
    },
    {
      id: 'unpaid-extras',
      label: 'Accrued Interest & Fees',
      value: formatDecimalMoney(unpaidExtras.toFixed(4), { currencyCode: cur }),
      caption: `Fees: ${formatDecimalMoney(loan.value.unpaid_fees, { currencyCode: cur })}`,
      tone: unpaidExtras > 0 ? 'warning' : 'neutral',
    },
    {
      id: 'maturity',
      label: 'Maturity Date',
      value: loan.value.maturity_date ?? 'Open-ended',
      caption: `Started ${loan.value.start_date}`,
      tone: 'transfer',
    },
  ];
});

function openRepayment(sched: LiabilityScheduleItem | null = null): void {
  prefillSchedule.value = sched;
  showRepayDrawer.value = true;
}

async function confirmVoid(): Promise<void> {
  if (!loan.value || !voidTarget.value) return;
  try {
    await liabilitiesStore.voidRepayment(loan.value.id, voidTarget.value.id, 'Voided by user');
    toastStore.push({ tone: 'success', message: 'Repayment voided and principal restored.' });
  } catch (err: unknown) {
    toastStore.push({
      tone: 'error',
      message: err instanceof Error ? err.message : 'Unable to void repayment.',
    });
  } finally {
    voidTarget.value = null;
  }
}

onMounted(async () => {
  const id = Number(route.params.id);
  if (Number.isFinite(id) && id > 0) {
    await Promise.all([liabilitiesStore.fetchLiabilityDetail(id), accountsStore.fetchAccounts()]);
  }
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <button
            type="button"
            class="mb-1 text-xs text-sky-300 hover:text-sky-200"
            @click="router.push({ name: 'liabilities.index' })"
          >
            &larr; Back to Liabilities
          </button>
          <div class="flex items-center gap-2.5">
            <h1 class="text-2xl font-semibold text-white">{{ loan?.name ?? 'Liability Detail' }}</h1>
            <FinBadge
              v-if="loan"
              :label="isClosed ? 'Paid Off' : loan.status"
              :tone="isClosed ? 'income' : 'warning'"
            />
          </div>
          <p
            v-if="loan"
            class="text-xs text-white/60"
          >
            {{ loan.lender_name || loan.liability_type.replace('_', ' ') }}
          </p>
        </div>

        <div
          v-if="loan && !isClosed"
          class="flex flex-wrap gap-2"
        >
          <FinButton
            variant="secondary"
            size="sm"
            @click="showSettlementModal = true"
          >
            Early Settlement Quote
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            @click="openRepayment(null)"
          >
            Record Payment
          </FinButton>
        </div>
      </div>

      <FinErrorBanner
        v-if="liabilitiesStore.error"
        :message="liabilitiesStore.error"
      />

      <template v-if="loan">
        <FinMetricStrip :items="kpiItems" />

        <FinCard title="Payoff Progress">
          <FinProgressBar
            :value-pct="payoffPct"
            :show-overflow="false"
          />
        </FinCard>

        <FinTabs
          v-model="activeTab"
          :items="tabs"
        />

        <!-- Amortization Schedule -->
        <FinCard
          v-if="activeTab === 'schedule'"
          title="Amortization Schedule"
        >
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs tabular-nums">
              <thead class="border-b border-white/10 text-white/60">
                <tr>
                  <th class="px-3 py-2">#</th>
                  <th class="px-3 py-2">Due Date</th>
                  <th class="px-3 py-2 text-right">Principal</th>
                  <th class="px-3 py-2 text-right">Interest</th>
                  <th class="px-3 py-2 text-right">Total</th>
                  <th class="px-3 py-2 text-right">Closing Balance</th>
                  <th class="px-3 py-2">Status</th>
                  <th class="px-3 py-2 text-right">Action</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-white/10 text-white/85">
                <tr
                  v-for="row in loan.schedules ?? []"
                  :key="row.id"
                >
                  <td class="px-3 py-2">{{ row.installment_number }}</td>
                  <td class="px-3 py-2">{{ row.due_date }}</td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="row.scheduled_principal"
                      :currency-code="loan.currency_code"
                      color-mode="neutral"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="row.scheduled_interest"
                      :currency-code="loan.currency_code"
                      color-mode="expense"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="row.scheduled_total"
                      :currency-code="loan.currency_code"
                      color-mode="neutral"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="row.closing_principal"
                      :currency-code="loan.currency_code"
                      color-mode="neutral"
                    />
                  </td>
                  <td class="px-3 py-2">
                    <FinBadge
                      :label="row.status"
                      :tone="
                        row.status === 'paid'
                          ? 'income'
                          : row.status === 'overdue'
                            ? 'danger'
                            : 'neutral'
                      "
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinButton
                      v-if="!isClosed && !['paid', 'waived'].includes(row.status)"
                      variant="secondary"
                      size="sm"
                      @click="openRepayment(row)"
                    >
                      Pay
                    </FinButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </FinCard>

        <!-- Payment History -->
        <FinCard
          v-else
          title="Payment History"
        >
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs tabular-nums">
              <thead class="border-b border-white/10 text-white/60">
                <tr>
                  <th class="px-3 py-2">Date</th>
                  <th class="px-3 py-2">Type</th>
                  <th class="px-3 py-2 text-right">Principal</th>
                  <th class="px-3 py-2 text-right">Interest</th>
                  <th class="px-3 py-2 text-right">Fees</th>
                  <th class="px-3 py-2 text-right">Total Paid</th>
                  <th class="px-3 py-2 text-right">Action</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-white/10 text-white/85">
                <tr
                  v-for="p in loan.payments ?? []"
                  :key="p.id"
                >
                  <td class="px-3 py-2">{{ p.payment_date }}</td>
                  <td class="px-3 py-2">
                    <FinBadge
                      :label="p.payment_type.replace('_', ' ')"
                      tone="transfer"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.principal_component"
                      :currency-code="loan.currency_code"
                      color-mode="income"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.interest_component"
                      :currency-code="loan.currency_code"
                      color-mode="expense"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.fee_component"
                      :currency-code="loan.currency_code"
                      color-mode="expense"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="p.total_paid"
                      :currency-code="loan.currency_code"
                      color-mode="neutral"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <button
                      type="button"
                      class="text-rose-300 hover:text-rose-200"
                      @click="voidTarget = p"
                    >
                      Void
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </FinCard>

        <FinEntityDocumentsSection
          attachable-type="liability"
          :attachable-id="loan.id"
          default-category="loan_agreement"
          title="Loan / Lease Agreement & Supporting Documents"
        />

        <RecordLoanRepaymentDrawer
          :open="showRepayDrawer"
          :liability="loan"
          :prefill-schedule="prefillSchedule"
          @close="showRepayDrawer = false"
        />

        <EarlySettlementModal
          :open="showSettlementModal"
          :liability="loan"
          @close="showSettlementModal = false"
        />
      </template>
    </div>

    <FinConfirmDialog
      :open="voidTarget !== null"
      title="Void Loan Repayment?"
      impact-summary="This will post an offsetting reversal journal entry and restore the principal balance on this loan."
      confirm-label="Void Repayment"
      tier="standard"
      @cancel="voidTarget = null"
      @confirm="confirmVoid"
    />
  </AppShell>
</template>
