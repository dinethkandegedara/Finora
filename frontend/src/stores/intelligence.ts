import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiClient } from '@/services/api/client';
import type { AiConversationItem, FinancialInsightItem } from '@/types/intelligence';

export const useIntelligenceStore = defineStore('intelligence', () => {
  const insights = ref<FinancialInsightItem[]>([]);
  const conversations = ref<AiConversationItem[]>([]);
  const activeExplanation = ref<{ topic: string; explanation: string; provider: string } | null>(null);
  const loading = ref(false);
  const sending = ref(false);
  const error = ref<string | null>(null);

  async function fetchAll(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
      const [iRes, cRes] = await Promise.all([
        apiClient.get<{ data: FinancialInsightItem[] }>('/intelligence/insights'),
        apiClient.get<{ data: AiConversationItem[] }>('/intelligence/conversations'),
      ]);
      insights.value = iRes.data.data ?? [];
      conversations.value = cRes.data.data ?? [];
    } catch {
      error.value = 'Unable to load AI financial intelligence.';
    } finally {
      loading.value = false;
    }
  }

  async function generateInsights(): Promise<void> {
    await apiClient.post('/intelligence/insights/generate');
    await fetchAll();
  }

  async function explainTopic(topic: 'spending' | 'debt' | 'scenario' | 'net_worth'): Promise<void> {
    const res = await apiClient.post<{ data: { topic: string; explanation: string; provider: string } }>(
      '/intelligence/explain',
      { topic },
    );
    activeExplanation.value = res.data.data;
  }

  async function sendMessage(message: string, conversationId?: number): Promise<void> {
    sending.value = true;
    try {
      await apiClient.post('/intelligence/conversations/messages', {
        conversation_id: conversationId ?? null,
        message,
      });
      await fetchAll();
    } finally {
      sending.value = false;
    }
  }

  return {
    insights,
    conversations,
    activeExplanation,
    loading,
    sending,
    error,
    fetchAll,
    generateInsights,
    explainTopic,
    sendMessage,
  };
});
