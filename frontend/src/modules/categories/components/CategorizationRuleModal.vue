<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCheckbox from '@/components/ui/FinCheckbox.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import FinModal from '@/components/ui/FinModal.vue';
import FinMoneyInput from '@/components/ui/FinMoneyInput.vue';
import FinSelect, { type SelectOption } from '@/components/ui/FinSelect.vue';
import { apiClient } from '@/services/api/client';
import { useAuthStore } from '@/stores/auth';
import { useCategoriesStore } from '@/stores/categories';
import { useTagsStore } from '@/stores/tags';
import { useToastStore } from '@/stores/toast';
import { FinoraApiError } from '@/types/api';
import type { CategorizationRule, RuleCondition } from '@/types/categories';

interface Props {
  open: boolean;
  rule?: CategorizationRule | null;
}

const props = withDefaults(defineProps<Props>(), {
  rule: null,
});

const emit = defineEmits<{
  (e: 'update:open', value: boolean): void;
  (e: 'saved'): void;
}>();

const authStore = useAuthStore();
const categoriesStore = useCategoriesStore();
const tagsStore = useTagsStore();
const toastStore = useToastStore();

const baseCurrency = computed<string>(
  () => authStore.user?.financial_profile?.base_currency_code ?? 'USD',
);

const fieldOptions: SelectOption[] = [
  { value: 'description', label: 'Description' },
  { value: 'payee', label: 'Payee' },
  { value: 'amount', label: 'Amount' },
  { value: 'transaction_type', label: 'Transaction Type' },
];

const stringOperators: SelectOption[] = [
  { value: 'contains', label: 'Contains' },
  { value: 'not_contains', label: 'Does not contain' },
  { value: 'starts_with', label: 'Starts with' },
  { value: 'ends_with', label: 'Ends with' },
  { value: 'equals', label: 'Equals' },
];

const amountOperators: SelectOption[] = [
  { value: 'equals', label: '=' },
  { value: 'gt', label: '>' },
  { value: 'gte', label: '>=' },
  { value: 'lt', label: '<' },
  { value: 'lte', label: '<=' },
];

const logicOptions: SelectOption[] = [
  { value: 'all', label: 'Match ALL conditions (AND)' },
  { value: 'any', label: 'Match ANY condition (OR)' },
];

const categoryOptions = computed<SelectOption[]>(() => [
  { value: '', label: '— No category change —' },
  ...categoriesStore.flatCategories
    .filter((c) => !c.is_archived)
    .map((c) => ({
      value: String(c.id),
      label: `[${c.domain_type}] ${c.name}`,
    })),
]);

interface EditableCondition {
  field: RuleCondition['field'];
  operator: RuleCondition['operator'];
  value: string;
}

const form = reactive({
  name: '',
  priority: '100',
  match_logic: 'all' as 'all' | 'any',
  conditions: [{ field: 'description', operator: 'contains', value: '' }] as EditableCondition[],
  assign_category_id: '',
  assign_tag_ids: [] as number[],
  stop_on_match: true,
  is_active: true,
});

const submitting = ref<boolean>(false);
const errorMessage = ref<string | null>(null);

function operatorsFor(field: RuleCondition['field']): SelectOption[] {
  if (field === 'amount') return amountOperators;
  if (field === 'transaction_type') return [{ value: 'equals', label: 'Equals' }];
  return stringOperators;
}

function addCondition(): void {
  form.conditions.push({ field: 'description', operator: 'contains', value: '' });
}

function removeCondition(idx: number): void {
  if (form.conditions.length <= 1) return;
  form.conditions.splice(idx, 1);
}

function toggleTag(id: number): void {
  if (form.assign_tag_ids.includes(id)) {
    form.assign_tag_ids = form.assign_tag_ids.filter((t) => t !== id);
  } else {
    form.assign_tag_ids = [...form.assign_tag_ids, id];
  }
}

watch(
  () => [props.open, props.rule] as const,
  ([isOpen]) => {
    if (!isOpen) return;
    errorMessage.value = null;
    if (props.rule) {
      form.name = props.rule.name;
      form.priority = String(props.rule.priority);
      form.match_logic = props.rule.match_logic;
      form.conditions = props.rule.conditions_json.map((c) => ({
        field: c.field,
        operator: c.operator,
        value: String(c.value),
      }));
      form.assign_category_id = props.rule.assign_category_id
        ? String(props.rule.assign_category_id)
        : '';
      form.assign_tag_ids = [...props.rule.assign_tag_ids];
      form.stop_on_match = props.rule.stop_on_match;
      form.is_active = props.rule.is_active;
    } else {
      form.name = '';
      form.priority = '100';
      form.match_logic = 'all';
      form.conditions = [{ field: 'description', operator: 'contains', value: '' }];
      form.assign_category_id = '';
      form.assign_tag_ids = [];
      form.stop_on_match = true;
      form.is_active = true;
    }
  },
  { immediate: true },
);

async function handleSubmit(): Promise<void> {
  errorMessage.value = null;
  if (!form.name.trim()) {
    errorMessage.value = 'Rule name is required.';
    return;
  }

  const validConditions = form.conditions.filter((c) => c.value.trim() !== '');
  if (validConditions.length === 0) {
    errorMessage.value = 'At least one condition with a value is required.';
    return;
  }

  submitting.value = true;
  try {
    const payload = {
      name: form.name.trim(),
      priority: Number(form.priority) || 100,
      match_logic: form.match_logic,
      conditions_json: validConditions.map((c) => ({
        field: c.field,
        operator: c.operator,
        value: c.value.trim(),
      })),
      assign_category_id: form.assign_category_id ? Number(form.assign_category_id) : null,
      assign_tag_ids: form.assign_tag_ids,
      stop_on_match: form.stop_on_match,
      is_active: form.is_active,
    };

    if (props.rule) {
      await apiClient.patch(`/categorization-rules/${props.rule.id}`, payload);
      toastStore.success('Rule updated', `${payload.name} saved.`);
    } else {
      await apiClient.post('/categorization-rules', payload);
      toastStore.success('Rule created', `${payload.name} is now active.`);
    }

    emit('saved');
    emit('update:open', false);
  } catch (err: unknown) {
    errorMessage.value =
      err instanceof FinoraApiError || err instanceof Error ? err.message : 'Unable to save rule.';
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <FinModal
    :open="open"
    :title="rule ? 'Edit Categorization Rule' : 'Create Categorization Rule'"
    size="lg"
    @update:open="emit('update:open', $event)"
  >
    <form
      class="space-y-4"
      @submit.prevent="handleSubmit"
    >
      <FinErrorBanner
        v-if="errorMessage"
        :message="errorMessage"
      />

      <div class="grid gap-4 sm:grid-cols-3">
        <FinInput
          v-model="form.name"
          label="Rule Name"
          placeholder="e.g., PickMe Commute"
          class="sm:col-span-2"
          required
        />
        <FinInput
          v-model="form.priority"
          label="Priority (Lower = First)"
          type="number"
        />
      </div>

      <FinSelect
        v-model="form.match_logic"
        label="Condition Logic"
        :options="logicOptions"
      />

      <div class="space-y-2 rounded-xl border border-[var(--fin-border-subtle)] bg-[var(--fin-bg-elevated)] p-4">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold uppercase tracking-wider text-[var(--fin-text-muted)]">
            Conditions
          </span>
          <FinButton
            variant="ghost"
            size="sm"
            type="button"
            @click="addCondition"
          >
            + Add Condition
          </FinButton>
        </div>

        <div
          v-for="(cond, idx) in form.conditions"
          :key="idx"
          class="grid items-end gap-2 sm:grid-cols-12"
        >
          <FinSelect
            :model-value="cond.field"
            :options="fieldOptions"
            class="sm:col-span-4"
            @update:model-value="
              cond.field = $event as RuleCondition['field'];
              cond.operator = operatorsFor(cond.field)[0]?.value as RuleCondition['operator'];
            "
          />
          <FinSelect
            :model-value="cond.operator"
            :options="operatorsFor(cond.field)"
            class="sm:col-span-3"
            @update:model-value="cond.operator = $event as RuleCondition['operator']"
          />
          <div class="sm:col-span-4">
            <FinMoneyInput
              v-if="cond.field === 'amount'"
              v-model="cond.value"
              :currency-code="baseCurrency"
              placeholder="0.00"
            />
            <FinInput
              v-else
              v-model="cond.value"
              :placeholder="cond.field === 'transaction_type' ? 'expense or income' : 'Match text…'"
            />
          </div>
          <div class="sm:col-span-1">
            <FinButton
              variant="ghost"
              size="sm"
              type="button"
              :disabled="form.conditions.length <= 1"
              aria-label="Remove condition"
              @click="removeCondition(idx)"
            >
              &times;
            </FinButton>
          </div>
        </div>
      </div>

      <FinSelect
        v-model="form.assign_category_id"
        label="Assign Category"
        :options="categoryOptions"
      />

      <div
        v-if="tagsStore.tags.length > 0"
        class="space-y-1.5"
      >
        <span class="block text-xs font-medium text-[var(--fin-text-secondary)]">Assign Tags</span>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="tag in tagsStore.tags"
            :key="tag.id"
            type="button"
            class="rounded-full border px-3 py-1 text-xs transition"
            :class="
              form.assign_tag_ids.includes(tag.id)
                ? 'border-sky-400 bg-sky-500/20 text-white'
                : 'border-[var(--fin-border-subtle)] text-[var(--fin-text-secondary)] hover:bg-[var(--fin-bg-elevated)]'
            "
            @click="toggleTag(tag.id)"
          >
            {{ tag.name }}
          </button>
        </div>
      </div>

      <div class="flex flex-wrap gap-4">
        <FinCheckbox
          v-model="form.stop_on_match"
          label="Stop evaluating lower-priority rules when matched"
        />
        <FinCheckbox
          v-model="form.is_active"
          label="Rule Active"
        />
      </div>

      <div class="flex justify-end gap-2 border-t border-[var(--fin-border-subtle)] pt-4">
        <FinButton
          variant="ghost"
          type="button"
          @click="emit('update:open', false)"
        >
          Cancel
        </FinButton>
        <FinButton
          variant="primary"
          type="submit"
          :loading="submitting"
        >
          {{ rule ? 'Save Rule' : 'Create Rule' }}
        </FinButton>
      </div>
    </form>
  </FinModal>
</template>
