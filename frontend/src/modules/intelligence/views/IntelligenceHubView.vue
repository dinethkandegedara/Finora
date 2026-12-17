<script setup lang="ts">
import { onMounted, ref } from 'vue';
import FinBadge from '@/components/ui/FinBadge.vue';
import FinButton from '@/components/ui/FinButton.vue';
import FinCard from '@/components/ui/FinCard.vue';
import FinErrorBanner from '@/components/ui/FinErrorBanner.vue';
import FinInput from '@/components/ui/FinInput.vue';
import AppShell from '@/layouts/AppShell.vue';
import { useIntelligenceStore } from '@/stores/intelligence';

const store = useIntelligenceStore();
const promptText = ref('');

const suggestedPrompts = [
  'Summarize my current savings rate and net worth.',
  'How does my gold pawn exposure affect my debt-to-asset ratio?',
  'Where did most of my spending go this month?',
];

async function submitPrompt(text?: string): Promise<void> {
  const msg = (text ?? promptText.value).trim();
  if (!msg) return;
  promptText.value = '';
  const activeConvId = store.conversations[0]?.id;
  await store.sendMessage(msg, activeConvId);
}

onMounted(() => {
  void store.fetchAll();
});
</script>

<template>
  <AppShell>
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 class="text-xl font-semibold text-[var(--fin-text-primary)]">
            AI Financial Assistant & Insights
          </h1>
          <p class="text-xs text-[var(--fin-text-secondary)]">
            Strictly read-only explanations grounded in Finora's deterministic BigDecimal ledger engine. PII is redacted automatically.
          </p>
        </div>
        <FinButton
          size="sm"
          variant="primary"
          @click="store.generateInsights()"
        >
          Refresh Insights
        </FinButton>
      </div>

      <FinErrorBanner
        v-if="store.error"
        :message="store.error"
        @retry="store.fetchAll()"
      />

      <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <!-- Personalized Insights & Contextual Explainers -->
        <div class="space-y-4">
          <FinCard title="Personalized Financial Insights">
            <ul
              v-if="store.insights.length > 0"
              class="space-y-3 text-xs"
            >
              <li
                v-for="ins in store.insights"
                :key="ins.id"
                class="rounded-lg border border-white/10 bg-white/5 p-3"
              >
                <div class="flex items-center gap-2">
                  <FinBadge
                    :tone="ins.severity === 'warning' ? 'warning' : 'neutral'"
                    :label="ins.insight_type"
                  />
                  <span class="font-medium text-white">{{ ins.title }}</span>
                </div>
                <p class="mt-1.5 text-white/70">
                  {{ ins.summary }}
                </p>
              </li>
            </ul>
            <p
              v-else
              class="text-xs text-white/50"
            >
              Click "Refresh Insights" to generate deterministic insights from your ledger.
            </p>
          </FinCard>

          <FinCard title="Contextual Explain-This">
            <div class="flex flex-wrap gap-2">
              <FinButton
                size="sm"
                variant="ghost"
                @click="store.explainTopic('spending')"
              >
                Explain Spending
              </FinButton>
              <FinButton
                size="sm"
                variant="ghost"
                @click="store.explainTopic('debt')"
              >
                Explain Debt & Pawn
              </FinButton>
              <FinButton
                size="sm"
                variant="ghost"
                @click="store.explainTopic('net_worth')"
              >
                Explain Net Worth
              </FinButton>
            </div>
            <pre
              v-if="store.activeExplanation"
              class="mt-3 whitespace-pre-wrap rounded-lg border border-sky-400/20 bg-sky-500/10 p-3 font-sans text-xs text-sky-100"
            >{{ store.activeExplanation.explanation }}</pre>
          </FinCard>
        </div>

        <!-- Conversational AI Assistant -->
        <FinCard title="Read-Only Financial Assistant">
          <div class="mb-3 flex flex-wrap gap-1.5">
            <button
              v-for="p in suggestedPrompts"
              :key="p"
              type="button"
              class="rounded-full border border-white/15 bg-white/5 px-2.5 py-1 text-[11px] text-white/75 hover:bg-white/10"
              @click="submitPrompt(p)"
            >
              {{ p }}
            </button>
          </div>

          <div class="mb-3 max-h-72 space-y-2 overflow-y-auto rounded-lg bg-black/20 p-3 text-xs">
            <template v-if="store.conversations[0]?.messages?.length">
              <div
                v-for="msg in store.conversations[0].messages"
                :key="msg.id"
                class="rounded-lg p-2.5"
                :class="msg.role === 'user' ? 'ml-6 bg-sky-500/20 text-white' : 'mr-6 bg-white/10 text-white/90'"
              >
                <div class="mb-1 text-[10px] uppercase text-white/50">
                  {{ msg.role }}
                </div>
                <div class="whitespace-pre-wrap">
                  {{ msg.content }}
                </div>
              </div>
            </template>
            <p
              v-else
              class="text-white/50"
            >
              Ask a question about your finances or pick a suggested prompt above.
            </p>
          </div>

          <form
            class="flex items-end gap-2"
            @submit.prevent="submitPrompt()"
          >
            <div class="flex-1">
              <FinInput
                v-model="promptText"
                label="Ask Finora Assistant"
                placeholder="e.g. How can I improve my savings rate?"
              />
            </div>
            <FinButton
              type="submit"
              variant="primary"
              size="sm"
              :disabled="store.sending || !promptText.trim()"
            >
              {{ store.sending ? 'Thinking...' : 'Send' }}
            </FinButton>
          </form>
        </FinCard>
      </div>
    </div>
  </AppShell>
</template>
