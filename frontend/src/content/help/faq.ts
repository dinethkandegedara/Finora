export interface HelpFaqItem {
  id: string;
  category: string;
  question: string;
  answer: string;
  helpSlug: string;
}

export const HELP_FAQS: HelpFaqItem[] = [
  {
    id: 'faq-transfer-expense',
    category: 'Transactions',
    question: 'Why shouldn’t I record a credit card bill payment as an Expense?',
    answer:
      'You already logged each individual purchase on the credit card as an expense. Paying the card from your bank account simply moves money between your own accounts, so recording it as a Transfer avoids double-counting.',
    helpSlug: 'transactions',
  },
  {
    id: 'faq-opening-balance',
    category: 'Accounts',
    question: 'Will my account’s Opening Balance show up as Income in reports?',
    answer:
      'No. Finora posts Opening Balances to Opening Balance Equity so your real-world account balance is accurate from day one without inflating your monthly income.',
    helpSlug: 'accounts',
  },
  {
    id: 'faq-loan-principal',
    category: 'Loans & Liabilities',
    question: 'Does paying loan principal count as a monthly expense?',
    answer:
      'Principal repayments reduce your Liability balance on your Net Worth sheet. Only the Interest and Fee portion of your payment is recorded as an operating Expense, preventing double-counting.',
    helpSlug: 'loans-liabilities',
  },
  {
    id: 'faq-gold-pawn-accrual',
    category: 'Loans & Liabilities',
    question: 'How does Finora calculate Gold Pawn interest?',
    answer:
      'Finora calculates daily accrued interest on the backend using arbitrary-precision BigDecimal arithmetic (Principal × Annual Rate × Elapsed Days ÷ Day-Count Basis), updated automatically when you make partial redemptions or renewals.',
    helpSlug: 'loans-liabilities',
  },
  {
    id: 'faq-ai-readonly',
    category: 'Settings & Privacy',
    question: 'Can the AI Financial Assistant modify my balances or calculate my ledger?',
    answer:
      'No. The AI Assistant is strictly opt-in and read-only. All authoritative balances, interest schedules, and reports are computed deterministically by Finora’s backend ledger engine.',
    helpSlug: 'settings-portability',
  },
  {
    id: 'faq-demo-safety',
    category: 'Getting Started',
    question: 'Does exploring the Interactive Demo Preview affect my real finances?',
    answer:
      'Never. The Interactive Demo Preview (/help/demo-sandbox) runs strictly on static client-side sample data and performs zero writes to your database or real financial accounts.',
    helpSlug: 'getting-started',
  },
  {
    id: 'faq-replay-tours',
    category: 'Settings & Privacy',
    question: 'How do I hide info icons or replay onboarding and product walkthroughs?',
    answer:
      'Open Profile Settings (/settings/profile) and scroll to Learning & Guidance. You can toggle contextual info icons on/off, reset all product tours, or re-open the Onboarding Wizard anytime.',
    helpSlug: 'settings-portability',
  },
];
