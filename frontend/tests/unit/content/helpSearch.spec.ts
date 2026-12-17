import { describe, expect, it } from 'vitest';
import { HELP_ARTICLES, getHelpArticle } from '@/content/help/articles';
import { HELP_FAQS } from '@/content/help/faq';
import { FINANCIAL_GLOSSARY, GLOSSARY_LIST, getGlossaryEntry } from '@/content/help/glossary';
import { resolveHelpSlugForRoute, searchHelpContent } from '@/content/help/search';

describe('Finora Help & Financial Glossary Catalog', () => {
  it('contains all 15 module guides with unique slugs and valid cross-links', () => {
    expect(HELP_ARTICLES.length).toBe(15);
    const slugs = HELP_ARTICLES.map((a) => a.slug);
    expect(new Set(slugs).size).toBe(HELP_ARTICLES.length);

    for (const article of HELP_ARTICLES) {
      for (const related of article.relatedSlugs) {
        expect(getHelpArticle(related)).toBeDefined();
      }
      for (const glossaryKey of article.glossaryKeys) {
        expect(FINANCIAL_GLOSSARY[glossaryKey]).toBeDefined();
      }
    }
  });

  it('provides all required authoritative financial glossary terms', () => {
    expect(GLOSSARY_LIST.length).toBeGreaterThanOrEqual(18);
    expect(getGlossaryEntry('reducing_balance').term).toContain('Reducing Balance');
    expect(getGlossaryEntry('daily_accrual_gold_pawn').finoraFormulaNote).toContain('BigDecimal');
    expect(getGlossaryEntry('net_worth').helpSlug).toBe('assets-net-worth');
    expect(HELP_FAQS.length).toBeGreaterThanOrEqual(6);
  });

  it('scores full-text searches accurately across articles, glossary, and FAQs', () => {
    const pawnResults = searchHelpContent('gold pawn');
    expect(pawnResults.totalCount).toBeGreaterThan(0);
    expect(pawnResults.glossary[0]?.key).toBe('daily_accrual_gold_pawn');
    expect(pawnResults.articles.some((a) => a.slug === 'loans-liabilities')).toBe(true);

    const zbbResults = searchHelpContent('zero-based');
    expect(zbbResults.glossary[0]?.key).toBe('zero_based_budgeting');
  });

  it('maps application routes to matching Help Center article slugs', () => {
    expect(resolveHelpSlugForRoute('/accounts/42')).toBe('accounts');
    expect(resolveHelpSlugForRoute('/liabilities')).toBe('loans-liabilities');
    expect(resolveHelpSlugForRoute('/calendar')).toBe('financial-calendar');
    expect(resolveHelpSlugForRoute('/settings/profile')).toBe('settings-portability');
    expect(resolveHelpSlugForRoute('/')).toBe('getting-started');
  });
});
