<script setup lang="ts">
import { computed, ref } from 'vue';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinEmptyState,
  FinMetricStrip,
  FinMoneyDisplay,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import CreateGoldPawnModal from '@/modules/liabilities/components/CreateGoldPawnModal.vue';
import RedeemGoldPawnModal from '@/modules/liabilities/components/RedeemGoldPawnModal.vue';
import RenewGoldPawnModal from '@/modules/liabilities/components/RenewGoldPawnModal.vue';
import { useLiabilitiesStore } from '@/stores/liabilities';
import type { GoldPawnPledgeItem } from '@/types/liabilities';

const props = defineProps<{
  defaultCurrency: string;
}>();

const liabilitiesStore = useLiabilitiesStore();

const filterStatus = ref<'active' | 'redeemed'>('active');
const showCreateModal = ref(false);
const renewTarget = ref<GoldPawnPledgeItem | null>(null);
const redeemTarget = ref<GoldPawnPledgeItem | null>(null);

const vault = computed(() => liabilitiesStore.goldPawnVault);

const filteredPledges = computed(() => {
  const list = vault.value?.pledges ?? [];
  return filterStatus.value === 'active'
    ? list.filter((p) => p.redemption_status === 'active')
    : list.filter((p) => p.redemption_status !== 'active');
});

const kpiItems = computed<MetricStripItem[]>(() => {
  const s = vault.value?.summary;
  const cur = props.defaultCurrency;
  return [
    {
      id: 'active-pledges',
      label: 'Active Pledges',
      value: String(s?.active_pledges_count ?? 0),
      caption: `${s?.maturing_within_30_days_count ?? 0} maturing ≤ 30 days`,
      tone: (s?.maturing_within_30_days_count ?? 0) > 0 ? 'warning' : 'gold',
    },
    {
      id: 'net-gold-grams',
      label: 'Pledged Net Gold',
      value: `${Number(s?.total_pledged_net_gold_grams ?? '0').toFixed(2)} g`,
      caption: 'Pure net weight after stone',
      tone: 'gold',
    },
    {
      id: 'pawn-principal',
      label: 'Total Pawn Principal',
      value: formatDecimalMoney(s?.total_pawn_principal_base ?? '0', { currencyCode: cur }),
      caption: 'Active principal outstanding',
      tone: 'expense',
    },
    {
      id: 'pawn-accrued',
      label: 'Estimated Accrued Interest',
      value: formatDecimalMoney(s?.total_accrued_interest_base ?? '0', { currencyCode: cur }),
      caption: 'Accrued as of today',
      tone: 'warning',
    },
  ];
});

function maturityTone(pledge: GoldPawnPledgeItem): 'danger' | 'warning' | 'gold' {
  const days = pledge.live_quote?.days_until_maturity ?? 999;
  if (days < 0) return 'danger';
  if (days <= 30) return 'warning';
  return 'gold';
}

function maturityLabel(pledge: GoldPawnPledgeItem): string {
  const days = pledge.live_quote?.days_until_maturity;
  if (days === undefined) return `Matures ${pledge.maturity_date}`;
  if (days < 0) return `Overdue by ${Math.abs(days)}d`;
  return `${days}d to maturity`;
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex gap-2">
        <FinButton
          :variant="filterStatus === 'active' ? 'primary' : 'secondary'"
          size="sm"
          @click="filterStatus = 'active'"
        >
          Active Vault
        </FinButton>
        <FinButton
          :variant="filterStatus === 'redeemed' ? 'primary' : 'secondary'"
          size="sm"
          @click="filterStatus = 'redeemed'"
        >
          Redeemed History
        </FinButton>
      </div>

      <FinButton
        variant="primary"
        size="sm"
        @click="showCreateModal = true"
      >
        <i class="zmdi zmdi-plus mr-1" /> Add Gold Pawn Pledge
      </FinButton>
    </div>

    <FinMetricStrip :items="kpiItems" />

    <div
      v-if="filteredPledges.length > 0"
      class="grid grid-cols-1 gap-4 lg:grid-cols-2"
    >
      <FinCard
        v-for="pledge in filteredPledges"
        :key="pledge.id"
        class="border-amber-400/20"
      >
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-sm font-semibold text-white">
              {{ pledge.lender_name }}
              <span
                v-if="pledge.branch_name"
                class="font-normal text-white/55"
              >
                &middot; {{ pledge.branch_name }}
              </span>
            </h3>
            <p class="mt-0.5 text-xs text-amber-200/80">
              Ticket #{{ pledge.ticket_number }} &middot; Pawned {{ pledge.pawn_date }}
            </p>
          </div>
          <FinBadge
            v-if="pledge.redemption_status === 'active'"
            :label="maturityLabel(pledge)"
            :tone="maturityTone(pledge)"
          />
          <FinBadge
            v-else
            :label="pledge.redemption_status"
            tone="income"
          />
        </div>

        <!-- Pledged Gold Items -->
        <div class="mt-3 space-y-1 rounded-lg bg-black/25 p-2.5 text-xs">
          <div
            v-for="item in pledge.items"
            :key="item.id"
            class="flex items-center justify-between text-white/80"
          >
            <span>{{ item.quantity }}&times; {{ item.item_description }} ({{ Number(item.karat_purity) }}K)</span>
            <span class="tabular-nums text-amber-200">
              Net {{ Number(item.net_gold_weight_grams).toFixed(2) }}g
            </span>
          </div>
        </div>

        <div class="mt-3 grid grid-cols-3 gap-2 text-xs">
          <div>
            <span class="block text-white/50">Principal</span>
            <FinMoneyDisplay
              :amount="pledge.liability.principal_outstanding"
              :currency-code="pledge.liability.currency_code"
              color-mode="neutral"
            />
          </div>
          <div>
            <span class="block text-white/50">Accrued Interest</span>
            <FinMoneyDisplay
              :amount="pledge.live_quote?.accrued_interest ?? '0.0000'"
              :currency-code="pledge.liability.currency_code"
              color-mode="expense"
            />
          </div>
          <div class="text-right">
            <span class="block text-white/50">Rate</span>
            <span class="text-white">{{ Number(pledge.liability.interest_rate).toFixed(2) }}% p.a.</span>
          </div>
        </div>

        <div
          v-if="pledge.renewals.length > 0"
          class="mt-3 border-t border-white/10 pt-2 text-[11px] text-white/60"
        >
          Renewed {{ pledge.renewals.length }} time(s) &middot; Latest: {{ pledge.renewals[0]?.renewal_date }}
        </div>

        <div
          v-if="pledge.redemption_status === 'active'"
          class="mt-4 flex flex-wrap justify-end gap-2 border-t border-white/10 pt-3"
        >
          <FinButton
            variant="secondary"
            size="sm"
            @click="renewTarget = pledge"
          >
            Renew / Pay Interest
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            @click="redeemTarget = pledge"
          >
            Redeem Gold
          </FinButton>
        </div>
      </FinCard>
    </div>

    <FinEmptyState
      v-else
      icon="zmdi zmdi-layers"
      :title="filterStatus === 'active' ? 'No active gold pawn pledges' : 'No redeemed pawn history'"
      description="Track pledged gold jewellery weight, karat purity, ticket numbers, maturity dates, renewals, and exact redemption payoffs."
      :action-label="filterStatus === 'active' ? 'Add Gold Pawn Pledge' : undefined"
      @action="showCreateModal = true"
    />

    <CreateGoldPawnModal
      :open="showCreateModal"
      :default-currency="defaultCurrency"
      @close="showCreateModal = false"
    />

    <RenewGoldPawnModal
      :open="renewTarget !== null"
      :pledge="renewTarget"
      @close="renewTarget = null"
    />

    <RedeemGoldPawnModal
      :open="redeemTarget !== null"
      :pledge="redeemTarget"
      @close="redeemTarget = null"
    />
  </div>
</template>
