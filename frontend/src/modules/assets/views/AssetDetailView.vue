<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  FinBadge,
  FinButton,
  FinCard,
  FinDatePicker,
  FinErrorBanner,
  FinInput,
  FinMetricStrip,
  FinModal,
  FinMoneyDisplay,
  FinMoneyInput,
  type MetricStripItem,
} from '@/components/ui';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AppShell from '@/layouts/AppShell.vue';
import DisposeAssetModal from '@/modules/assets/components/DisposeAssetModal.vue';
import FinEntityDocumentsSection from '@/modules/documents/components/FinEntityDocumentsSection.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useAssetsStore } from '@/stores/assets';
import { useToastStore } from '@/stores/toast';

const route = useRoute();
const router = useRouter();
const accountsStore = useAccountsStore();
const assetsStore = useAssetsStore();
const toastStore = useToastStore();

const showValModal = ref(false);
const showDisposeModal = ref(false);
const savingVal = ref(false);

const today = new Date().toISOString().slice(0, 10);
const valForm = reactive({
  valuation_date: today,
  valued_amount: '',
  notes: '',
});

const asset = computed(() => assetsStore.activeAsset);

const kpiItems = computed<MetricStripItem[]>(() => {
  if (!asset.value) return [];
  const cur = asset.value.currency_code;
  return [
    {
      id: 'owned-val',
      label: 'Owned Valuation',
      value: formatDecimalMoney(asset.value.owned_valuation, { currencyCode: cur }),
      caption: `${Number(asset.value.ownership_percentage)}% share`,
      tone: 'income',
    },
    {
      id: 'acq-cost',
      label: 'Acquisition Cost',
      value: formatDecimalMoney(asset.value.acquisition_cost, { currencyCode: cur }),
      caption: `Acquired ${asset.value.acquisition_date}`,
      tone: 'neutral',
    },
    {
      id: 'unrealized',
      label: 'Unrealized Gain / Loss',
      value: formatDecimalMoney(asset.value.unrealized_gain_loss, { currencyCode: cur }),
      caption: `Last valued ${asset.value.last_valued_at}`,
      tone: Number(asset.value.unrealized_gain_loss) < 0 ? 'expense' : 'income',
    },
    {
      id: 'pledge',
      label: 'Pledge Status',
      value: asset.value.pledge_status === 'pledged' ? 'Pledged' : 'Free',
      caption: asset.value.is_liquid ? 'Liquid asset' : 'Illiquid asset',
      tone: asset.value.pledge_status === 'pledged' ? 'gold' : 'transfer',
    },
  ];
});

async function handleRecordValuation(): Promise<void> {
  if (!asset.value || !valForm.valued_amount) return;
  savingVal.value = true;
  try {
    await assetsStore.recordValuation(asset.value.id, {
      valuation_date: valForm.valuation_date,
      valued_amount: valForm.valued_amount,
      notes: valForm.notes.trim() || undefined,
    });
    showValModal.value = false;
    valForm.valued_amount = '';
    valForm.notes = '';
    toastStore.push({ tone: 'success', message: 'Valuation recorded.' });
  } finally {
    savingVal.value = false;
  }
}

onMounted(async () => {
  const id = Number(route.params.id);
  if (Number.isFinite(id) && id > 0) {
    await Promise.all([assetsStore.fetchAssetDetail(id), accountsStore.fetchAccounts()]);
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
            @click="router.push({ name: 'assets.index' })"
          >
            &larr; Back to Assets
          </button>
          <div class="flex items-center gap-2">
            <h1 class="text-2xl font-semibold text-white">{{ asset?.name ?? 'Asset Detail' }}</h1>
            <FinBadge
              v-if="asset"
              :label="asset.status"
              :tone="asset.status === 'active' ? 'income' : 'neutral'"
            />
          </div>
        </div>

        <div
          v-if="asset && asset.status === 'active'"
          class="flex gap-2"
        >
          <FinButton
            variant="secondary"
            size="sm"
            @click="showValModal = true"
          >
            Record Valuation
          </FinButton>
          <FinButton
            variant="primary"
            size="sm"
            :disabled="asset.pledge_status === 'pledged'"
            @click="showDisposeModal = true"
          >
            Dispose / Sell Asset
          </FinButton>
        </div>
      </div>

      <FinErrorBanner
        v-if="assetsStore.error"
        :message="assetsStore.error"
      />

      <template v-if="asset">
        <FinMetricStrip :items="kpiItems" />

        <FinCard title="Valuation History">
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs tabular-nums">
              <thead class="border-b border-white/10 text-white/60">
                <tr>
                  <th class="px-3 py-2">Date</th>
                  <th class="px-3 py-2">Method</th>
                  <th class="px-3 py-2 text-right">Valued Amount</th>
                  <th class="px-3 py-2">Notes</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-white/10 text-white/85">
                <tr
                  v-for="v in asset.valuations ?? []"
                  :key="v.id"
                >
                  <td class="px-3 py-2">{{ v.valuation_date }}</td>
                  <td class="px-3 py-2">
                    <FinBadge
                      :label="v.valuation_method.replace('_', ' ')"
                      tone="neutral"
                    />
                  </td>
                  <td class="px-3 py-2 text-right">
                    <FinMoneyDisplay
                      :amount="v.valued_amount"
                      :currency-code="asset.currency_code"
                      color-mode="neutral"
                    />
                  </td>
                  <td class="px-3 py-2 text-white/65">{{ v.notes || '—' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </FinCard>

        <DisposeAssetModal
          :open="showDisposeModal"
          :asset="asset"
          @close="showDisposeModal = false"
        />

        <FinEntityDocumentsSection
          attachable-type="asset"
          :attachable-id="asset.id"
          default-category="insurance_policy"
          title="Asset Deeds, Warranties & Insurance Documents"
        />

        <FinModal
          :open="showValModal"
          title="Record Market Valuation"
          :subtitle="asset.name"
          size="sm"
          @close="showValModal = false"
        >
          <form
            class="space-y-4"
            @submit.prevent="handleRecordValuation"
          >
            <FinDatePicker
              v-model="valForm.valuation_date"
              label="Valuation Date"
              required
            />
            <FinMoneyInput
              v-model="valForm.valued_amount"
              label="Valued Amount"
              :currency-code="asset.currency_code"
              required
            />
            <FinInput
              v-model="valForm.notes"
              label="Notes"
              placeholder="e.g., Annual appraisal"
            />
            <div class="flex justify-end gap-2 pt-2">
              <FinButton
                variant="ghost"
                type="button"
                @click="showValModal = false"
              >
                Cancel
              </FinButton>
              <FinButton
                variant="primary"
                type="submit"
                :loading="savingVal"
              >
                Save Valuation
              </FinButton>
            </div>
          </form>
        </FinModal>
      </template>
    </div>
  </AppShell>
</template>
