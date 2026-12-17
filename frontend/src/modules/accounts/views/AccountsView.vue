<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { getGlossaryEntry } from '@/content/help/glossary';
import AppShell from '@/layouts/AppShell.vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinConfirmDialog from '@/components/ui/FinConfirmDialog.vue';
import FinEmptyState from '@/components/ui/FinEmptyState.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinMetricStrip, { type MetricStripItem } from '@/components/ui/FinMetricStrip.vue';
import FinMoneyDisplay from '@/components/ui/FinMoneyDisplay.vue';
import FinProgressBar from '@/components/ui/FinProgressBar.vue';
import FinSkeleton from '@/components/ui/FinSkeleton.vue';
import { formatDecimalMoney } from '@/composables/useMoneyFormatter';
import AccountFormModal from '@/modules/accounts/components/AccountFormModal.vue';
import AccountTransferModal from '@/modules/accounts/components/AccountTransferModal.vue';
import { useAccountsStore } from '@/stores/accounts';
import { useReferenceStore } from '@/stores/reference';
import { useToastStore } from '@/stores/toast';
import {
  ACCOUNT_GROUP_LABELS,
  ACCOUNT_TYPE_OPTIONS,
  type AccountType,
  type AccountTypeOption,
  type FinancialAccount,
} from '@/types/accounts';

const router = useRouter();
const accountsStore = useAccountsStore();
const referenceStore = useReferenceStore();
const toastStore = useToastStore();

const formModalOpen = ref<boolean>(false);
const editingAccount = ref<FinancialAccount | null>(null);
const transferModalOpen = ref<boolean>(false);

const archiveDialogOpen = ref<boolean>(false);
const archivingAccount = ref<FinancialAccount | null>(null);
const archiveLoading = ref<boolean>(false);

const typeLookup = new Map<AccountType, AccountTypeOption>(
  ACCOUNT_TYPE_OPTIONS.map((o) => [o.value, o]),
);

const metricItems = computed<MetricStripItem[]>(() => {
  const s = accountsStore.summary;
  const currency = s?.base_currency_code ?? 'USD';
  const availHelp = getGlossaryEntry('available_balance');
  const liabHelp = getGlossaryEntry('liabilities');
  const netHelp = getGlossaryEntry('net_worth');
  return [
    {
      id: 'liquid-cash',
      label: 'Liquid Cash',
      value: formatDecimalMoney(s?.total_liquid_cash_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-money',
      deltaTone: 'income',
      helpTitle: availHelp.term,
      helpText: availHelp.shortTooltip,
      helpSlug: availHelp.helpSlug,
    },
    {
      id: 'fixed-deposits',
      label: 'Fixed Deposits',
      value: formatDecimalMoney(s?.total_fixed_deposits_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-lock-outline',
      deltaTone: 'neutral',
    },
    {
      id: 'credit-card-debt',
      label: 'Credit Card Debt',
      value: formatDecimalMoney(s?.total_credit_card_debt_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-card',
      deltaTone: 'expense',
      helpTitle: liabHelp.term,
      helpText: liabHelp.shortTooltip,
      helpSlug: liabHelp.helpSlug,
    },
    {
      id: 'net-position',
      label: 'Net Account Position',
      value: formatDecimalMoney(s?.net_account_position_base ?? '0.0000', { currencyCode: currency }),
      iconClass: 'zmdi zmdi-balance-wallet',
      deltaTone: 'income',
      helpTitle: netHelp.term,
      helpText: netHelp.shortTooltip,
      helpSlug: netHelp.helpSlug,
    },
  ];
});

interface AccountGroup {
  key: AccountTypeOption['group'];
  label: string;
  items: FinancialAccount[];
}

const groupedAccounts = computed<AccountGroup[]>(() => {
  const buckets = new Map<AccountTypeOption['group'], FinancialAccount[]>();
  const order: AccountTypeOption['group'][] = [
    'cash_wallets',
    'bank_savings',
    'fixed_deposits',
    'credit_cards',
    'investments_fx',
  ];

  for (const key of order) {
    buckets.set(key, []);
  }

  for (const account of accountsStore.accounts) {
    const group = typeLookup.get(account.account_type)?.group ?? 'bank_savings';
    buckets.get(group)?.push(account);
  }

  return order
    .map((key) => ({
      key,
      label: ACCOUNT_GROUP_LABELS[key],
      items: buckets.get(key) ?? [],
    }))
    .filter((g) => g.items.length > 0);
});

const showArchivedToggle = computed<boolean>({
  get: () => accountsStore.includeArchived,
  set: (val: boolean) => {
    void accountsStore.fetchAccounts(val);
  },
});

function openCreateModal(): void {
  editingAccount.value = null;
  formModalOpen.value = true;
}

function openEditModal(account: FinancialAccount): void {
  editingAccount.value = account;
  formModalOpen.value = true;
}

function requestArchive(account: FinancialAccount): void {
  archivingAccount.value = account;
  archiveDialogOpen.value = true;
}

async function confirmArchive(): Promise<void> {
  if (!archivingAccount.value) return;
  archiveLoading.value = true;
  try {
    const nonZero = !/^0+(\.0+)?$/.test(archivingAccount.value.current_balance.replace('-', ''));
    await accountsStore.archiveAccount(archivingAccount.value.id, nonZero);
    toastStore.success('Account archived', `${archivingAccount.value.name} has been archived.`);
    archiveDialogOpen.value = false;
    archivingAccount.value = null;
  } catch (err: unknown) {
    toastStore.error('Archive failed', err instanceof Error ? err.message : 'Unable to archive account.');
  } finally {
    archiveLoading.value = false;
  }
}

async function handleUnarchive(account: FinancialAccount): Promise<void> {
  try {
    await accountsStore.unarchiveAccount(account.id);
    toastStore.success('Account restored', `${account.name} is active again.`);
  } catch (err: unknown) {
    toastStore.error('Restore failed', err instanceof Error ? err.message : 'Unable to restore account.');
  }
}

function utilizationNumber(account: FinancialAccount): number {
  const raw = account.metrics?.utilization_percent;
  if (!raw) return 0;
  const parsed = Number.parseFloat(raw);
  return Number.isFinite(parsed) ? Math.min(100, Math.max(0, parsed)) : 0;
}

function openAccountDetail(account: FinancialAccount): void {
  void router.push({ name: 'accounts.detail', params: { id: String(account.id) } });
}

onMounted(async () => {
  await Promise.all([
    referenceStore.ensureCurrencies(),
    accountsStore.fetchAccounts(),
    accountsStore.fetchSummary(),
  ]);
});
</script>

<template>
  <AppShell>
    <div class="space-y-6">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 class="text-2xl font-semibold tracking-tight text-[var(--fin-text-primary)]">
            Financial Accounts
          </h1>
          <p class="text-sm text-[var(--fin-text-muted)]">
            Manage cash, bank accounts, fixed deposits, credit cards, investments, and foreign currency accounts.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <FinCheckbox
            v-model="showArchivedToggle"
            label="Show Archived"
          />
          <FinButton
            v-if="accountsStore.activeAccounts.length >= 2"
            variant="secondary"
            @click="transferModalOpen = true"
          >
            <i
              class="zmdi zmdi-swap mr-1.5"
              aria-hidden="true"
            />
            Transfer
          </FinButton>
          <FinButton
            variant="primary"
            @click="openCreateModal"
          >
            <i
              class="zmdi zmdi-plus mr-1.5"
              aria-hidden="true"
            />
            Add Account
          </FinButton>
        </div>
      </div>

      <FinMetricStrip :items="metricItems" />

      <div
        v-if="accountsStore.summary && accountsStore.summary.fx_warnings.length > 0"
        class="rounded-xl border border-amber-400/40 bg-amber-500/10 p-4 text-sm text-amber-200"
        role="status"
      >
        <p class="font-medium">
          Missing Exchange Rates
        </p>
        <ul class="mt-1 list-disc space-y-0.5 pl-5 text-xs">
          <li
            v-for="warn in accountsStore.summary.fx_warnings"
            :key="warn.account_id"
          >
            {{ warn.account_name }} ({{ warn.currency_code }}): {{ warn.message }}
          </li>
        </ul>
      </div>

      <FinErrorBanner
        v-if="accountsStore.error"
        :message="accountsStore.error"
      />

      <div
        v-if="accountsStore.loading && accountsStore.accounts.length === 0"
        class="grid gap-4 md:grid-cols-2 lg:grid-cols-3"
      >
        <FinSkeleton
          v-for="n in 3"
          :key="n"
          height="140px"
        />
      </div>

      <FinEmptyState
        v-else-if="accountsStore.accounts.length === 0"
        icon="zmdi zmdi-balance-wallet"
        title="No financial accounts yet"
        description="Add your first cash wallet, bank account, or credit card to start tracking balances in your ledger."
      >
        <template #action>
          <FinButton
            variant="primary"
            @click="openCreateModal"
          >
            Add First Account
          </FinButton>
        </template>
      </FinEmptyState>

      <div
        v-else
        class="space-y-6"
      >
        <section
          v-for="group in groupedAccounts"
          :key="group.key"
          class="space-y-3"
        >
          <h2 class="text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]">
            {{ group.label }}
          </h2>

          <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <FinCard
              v-for="account in group.items"
              :key="account.id"
              class="flex flex-col justify-between transition hover:border-[var(--fin-accent)]"
            >
              <div class="space-y-3">
                <div class="flex items-start justify-between gap-2">
                  <button
                    type="button"
                    class="text-left focus:outline-none"
                    @click="openAccountDetail(account)"
                  >
                    <p class="font-semibold text-[var(--fin-text-primary)] hover:underline">
                      {{ account.name }}
                    </p>
                    <p class="text-xs text-[var(--fin-text-muted)]">
                      {{ typeLookup.get(account.account_type)?.label ?? account.account_type }}
                      <span v-if="account.institution_name"> · {{ account.institution_name }}</span>
                      <span v-if="account.account_number_masked"> · {{ account.account_number_masked }}</span>
                    </p>
                  </button>

                  <div class="flex items-center gap-1.5">
                    <FinBadge
                      v-if="account.is_archived"
                      label="Archived"
                      tone="neutral"
                    />
                    <FinBadge
                      :label="account.currency_code"
                      tone="transfer"
                    />
                  </div>
                </div>

                <div>
                  <p class="text-xs text-[var(--fin-text-muted)]">
                    {{ account.account_type === 'credit_card' ? 'Current Debt' : 'Current Balance' }}
                  </p>
                  <FinMoneyDisplay
                    :amount="account.current_balance"
                    :currency-code="account.currency_code"
                    class="text-2xl font-semibold text-[var(--fin-text-primary)]"
                  />
                  <p
                    v-if="account.metrics?.current_base_equivalent && account.metrics?.base_currency_code && account.currency_code !== account.metrics.base_currency_code"
                    class="mt-0.5 text-xs text-[var(--fin-text-muted)]"
                  >
                    ≈
                    <FinMoneyDisplay
                      :amount="account.metrics.current_base_equivalent"
                      :currency-code="account.metrics.base_currency_code"
                    />
                  </p>
                </div>

                <!-- Credit Card Utilization -->
                <div
                  v-if="account.account_type === 'credit_card' && account.metrics?.utilization_percent"
                  class="space-y-1"
                >
                  <div class="flex justify-between text-xs text-[var(--fin-text-muted)]">
                    <span>Utilization {{ account.metrics.utilization_percent }}%</span>
                    <span v-if="account.metrics.available_credit">
                      Available:
                      <FinMoneyDisplay
                        :amount="account.metrics.available_credit"
                        :currency-code="account.currency_code"
                      />
                    </span>
                  </div>
                  <FinProgressBar
                    :value-pct="utilizationNumber(account)"
                    label="Credit utilization"
                  />
                </div>

                <!-- Fixed Deposit Maturity -->
                <div
                  v-if="account.account_type === 'fixed_deposit' && account.metrics?.estimated_maturity_value"
                  class="flex items-center justify-between text-xs text-[var(--fin-text-muted)]"
                >
                  <span>Est. Maturity:</span>
                  <span class="font-medium text-[var(--fin-text-primary)]">
                    <FinMoneyDisplay
                      :amount="account.metrics.estimated_maturity_value"
                      :currency-code="account.currency_code"
                    />
                    <span v-if="account.metrics.days_to_maturity !== undefined">
                      ({{ account.metrics.days_to_maturity }}d)
                    </span>
                  </span>
                </div>
              </div>

              <div class="mt-4 flex items-center justify-between border-t border-[var(--fin-border-subtle)] pt-3">
                <FinButton
                  variant="ghost"
                  size="sm"
                  @click="openAccountDetail(account)"
                >
                  View Register
                </FinButton>
                <div class="flex items-center gap-1">
                  <FinButton
                    variant="ghost"
                    size="sm"
                    @click="openEditModal(account)"
                  >
                    Edit
                  </FinButton>
                  <FinButton
                    v-if="!account.is_archived"
                    variant="ghost"
                    size="sm"
                    @click="requestArchive(account)"
                  >
                    Archive
                  </FinButton>
                  <FinButton
                    v-else
                    variant="ghost"
                    size="sm"
                    @click="handleUnarchive(account)"
                  >
                    Restore
                  </FinButton>
                </div>
              </div>
            </FinCard>
          </div>
        </section>
      </div>
    </div>

    <AccountFormModal
      v-model:open="formModalOpen"
      :account="editingAccount"
    />

    <AccountTransferModal
      v-model:open="transferModalOpen"
    />

    <FinConfirmDialog
      v-model:open="archiveDialogOpen"
      title="Archive Financial Account"
      :impact-summary="archivingAccount ? `Archiving ${archivingAccount.name} (${archivingAccount.current_balance} ${archivingAccount.currency_code}) hides it from active transfers while preserving all historical ledger records.` : ''"
      confirm-label="Archive Account"
      :loading="archiveLoading"
      @confirm="confirmArchive"
    />
  </AppShell>
</template>
