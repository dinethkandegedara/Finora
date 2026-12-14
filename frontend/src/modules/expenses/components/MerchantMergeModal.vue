<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
  FinButton,
  FinErrorBanner,
  FinModal,
  FinSelect,
} from '@/components/ui';
import { useExpensesStore } from '@/stores/expenses';
import { useToastStore } from '@/stores/toast';
import type { MerchantItem } from '@/types/expenses';

interface Props {
  open: boolean;
  sourceMerchant: MerchantItem | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const expensesStore = useExpensesStore();
const toastStore = useToastStore();

const busy = ref(false);
const errorMessage = ref<string | null>(null);
const targetMerchantId = ref('');

const targetOptions = computed(() =>
  expensesStore.merchants
    .filter((m) => !props.sourceMerchant || m.id !== props.sourceMerchant.id)
    .map((m) => ({ value: String(m.id), label: m.name })),
);

watch(
  () => [props.open, props.sourceMerchant] as const,
  ([isOpen]) => {
    if (!isOpen) {
      return;
    }
    errorMessage.value = null;
    targetMerchantId.value = targetOptions.value[0]?.value ?? '';
  },
  { immediate: true },
);

async function handleMerge(): Promise<void> {
  if (!props.sourceMerchant || !targetMerchantId.value) {
    errorMessage.value = 'Select a target merchant to merge into.';
    return;
  }

  busy.value = true;
  errorMessage.value = null;
  try {
    await expensesStore.mergeMerchants(props.sourceMerchant.id, Number(targetMerchantId.value));
    toastStore.push({ tone: 'success', message: 'Merchants merged cleanly.' });
    emit('close');
  } catch (err: unknown) {
    const maybe = err as { response?: { data?: { message?: string } }; message?: string };
    errorMessage.value = maybe.response?.data?.message ?? maybe.message ?? 'Unable to merge merchants.';
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="props.open"
    :title="props.sourceMerchant ? `Merge Merchant — ${props.sourceMerchant.name}` : 'Merge Merchant'"
    @close="emit('close')"
  >
    <form
      v-if="props.sourceMerchant"
      class="space-y-4"
      @submit.prevent="handleMerge"
    >
      <p class="rounded-lg border border-sky-400/30 bg-sky-500/10 px-3 py-2 text-xs text-sky-200">
        All linked expense details, subscriptions, and spending limits will be reassigned to the target merchant. Posted ledger journal entries are never modified.
      </p>

      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
        :dismissible="true"
        @dismiss="errorMessage = null"
      />

      <FinSelect
        v-model="targetMerchantId"
        label="Merge Into Target Merchant"
        :options="targetOptions"
        required
      />

      <div class="flex justify-end gap-2 pt-2">
        <FinButton
          variant="ghost"
          type="button"
          @click="emit('close')"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="busy"
          :disabled="!targetMerchantId"
          data-testid="confirm-merchant-merge-btn"
        >
          Merge Merchants
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
