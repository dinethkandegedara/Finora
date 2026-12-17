export interface InsightCitation {
  label: string;
  route: string;
  value: string;
}

export interface FinancialInsightItem {
  id: number;
  insight_type: string;
  severity: 'info' | 'warning' | 'critical';
  title: string;
  summary: string;
  citations_json: InsightCitation[] | null;
  created_at: string;
}

export interface AiMessageItem {
  id: number;
  role: 'user' | 'assistant';
  content: string;
  citations_json: InsightCitation[] | null;
  provider: string;
  created_at: string;
}

export interface AiConversationItem {
  id: number;
  title: string;
  message_count: number;
  messages: AiMessageItem[];
}
