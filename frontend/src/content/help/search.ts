import { HELP_ARTICLES, type HelpArticle } from './articles';
import { HELP_FAQS, type HelpFaqItem } from './faq';
import { GLOSSARY_LIST, type GlossaryEntry } from './glossary';

export interface HelpSearchResults {
  articles: HelpArticle[];
  glossary: GlossaryEntry[];
  faqs: HelpFaqItem[];
  totalCount: number;
}

function scoreMatch(query: string, fields: { text: string; weight: number }[]): number {
  const q = query.trim().toLowerCase();
  if (!q) {
    return 1;
  }
  const tokens = q.split(/\s+/).filter(Boolean);
  let score = 0;

  for (const field of fields) {
    const lower = field.text.toLowerCase();
    if (lower.includes(q)) {
      score += field.weight * 3;
    }
    for (const token of tokens) {
      if (lower.includes(token)) {
        score += field.weight;
      }
    }
  }

  return score;
}

export function searchHelpContent(query: string, category?: string): HelpSearchResults {
  const normalizedCategory = category && category !== 'All' ? category : null;

  const articles = HELP_ARTICLES.filter((a) => !normalizedCategory || a.category === normalizedCategory)
    .map((article) => ({
      article,
      score: scoreMatch(query, [
        { text: article.title, weight: 5 },
        { text: article.category, weight: 3 },
        { text: article.summary, weight: 3 },
        { text: article.finoraCalculationNote, weight: 2 },
        {
          text: article.sections.map((s) => `${s.heading} ${s.body} ${(s.steps ?? []).join(' ')}`).join(' '),
          weight: 1,
        },
      ]),
    }))
    .filter((entry) => entry.score > 0)
    .sort((a, b) => b.score - a.score)
    .map((entry) => entry.article);

  const glossary = GLOSSARY_LIST.filter((g) => !normalizedCategory || g.category === normalizedCategory)
    .map((entry) => ({
      entry,
      score: scoreMatch(query, [
        { text: entry.term, weight: 6 },
        { text: entry.category, weight: 2 },
        { text: entry.shortTooltip, weight: 3 },
        { text: entry.fullExplanation, weight: 2 },
        { text: entry.finoraFormulaNote, weight: 1 },
      ]),
    }))
    .filter((item) => item.score > 0)
    .sort((a, b) => b.score - a.score)
    .map((item) => item.entry);

  const faqs = HELP_FAQS.filter((f) => !normalizedCategory || f.category === normalizedCategory)
    .map((faq) => ({
      faq,
      score: scoreMatch(query, [
        { text: faq.question, weight: 5 },
        { text: faq.category, weight: 2 },
        { text: faq.answer, weight: 2 },
      ]),
    }))
    .filter((item) => item.score > 0)
    .sort((a, b) => b.score - a.score)
    .map((item) => item.faq);

  return {
    articles,
    glossary,
    faqs,
    totalCount: articles.length + glossary.length + faqs.length,
  };
}

/**
 * Maps any Finora application route path to its matching Help Center article slug.
 */
export function resolveHelpSlugForRoute(path: string): string {
  const clean = path.toLowerCase();

  if (clean.startsWith('/accounts')) return 'accounts';
  if (clean.startsWith('/transactions')) return 'transactions';
  if (clean.startsWith('/income')) return 'income';
  if (clean.startsWith('/expenses')) return 'expenses';
  if (clean.startsWith('/budgets')) return 'budgeting';
  if (clean.startsWith('/liabilities')) return 'loans-liabilities';
  if (clean.startsWith('/assets')) return 'assets-net-worth';
  if (clean.startsWith('/goals')) return 'savings-goals';
  if (clean.startsWith('/planning')) return 'cash-flow-what-if';
  if (clean.startsWith('/calendar')) return 'financial-calendar';
  if (clean.startsWith('/reports')) return 'reports-analytics';
  if (clean.startsWith('/activities')) return 'activities-vehicles';
  if (clean.startsWith('/documents')) return 'documents-privacy';
  if (
    clean.startsWith('/settings') ||
    clean.startsWith('/portability') ||
    clean.startsWith('/automation') ||
    clean.startsWith('/notifications') ||
    clean.startsWith('/assistant')
  ) {
    return 'settings-portability';
  }

  return 'getting-started';
}
