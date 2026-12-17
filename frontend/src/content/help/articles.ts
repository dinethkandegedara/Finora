import type { WalkthroughTourId } from '@/types/education';
import type { GlossaryTermKey } from './glossary';

export interface HelpArticleSection {
  heading: string;
  body: string;
  steps?: string[];
}

export interface HelpArticle {
  slug: string;
  title: string;
  category: string;
  icon: string;
  summary: string;
  moduleRoute: string;
  tourId?: WalkthroughTourId;
  sections: HelpArticleSection[];
  finoraCalculationNote: string;
  relatedSlugs: string[];
  glossaryKeys: GlossaryTermKey[];
}

export const HELP_ARTICLES: HelpArticle[] = [
  {
    slug: 'getting-started',
    title: 'Getting Started with Finora',
    category: 'Getting Started',
    icon: 'zmdi zmdi-compass',
    summary:
      'Set up your base currency, add your first account with an opening balance, and build a calm weekly money habit.',
    moduleRoute: '/',
    tourId: 'dashboard',
    sections: [
      {
        heading: 'Your First 5 Minutes',
        body: 'Finora is built on a true double-entry ledger behind a friendly everyday interface. You never have to enter debits and credits manually—just record accounts, income, expenses, and transfers naturally.',
        steps: [
          'Confirm your Base Currency and Financial Year in Profile Settings.',
          'Add your main bank account or cash wallet with its current Opening Balance.',
          'Add your primary Income Source (salary, business, or freelance).',
          'Record a few everyday expenses or import a CSV statement.',
          'Optionally create a Monthly Budget and explore your Dashboard.',
        ],
      },
      {
        heading: 'Progressive Disclosure Tiers',
        body: 'Switch between Essential (beginner-friendly), Balanced, and Advanced (full analyst) tiers in Profile Settings anytime without losing any data.',
      },
    ],
    finoraCalculationNote:
      'All balances and totals are computed strictly on the Laravel backend using arbitrary-precision BigDecimal arithmetic—never floating-point JavaScript.',
    relatedSlugs: ['accounts', 'transactions', 'budgeting'],
    glossaryKeys: ['opening_balance', 'net_worth', 'cash_flow'],
  },
  {
    slug: 'accounts',
    title: 'Financial Accounts & Reconciliation',
    category: 'Accounts',
    icon: 'zmdi zmdi-balance-wallet',
    summary:
      'Track bank accounts, cash wallets, credit cards, fixed deposits, and multi-currency balances with statement reconciliation.',
    moduleRoute: '/accounts',
    sections: [
      {
        heading: 'Adding Accounts & Opening Balances',
        body: 'Each account carries its own ISO-4217 currency and type (Checking, Savings, Cash, Credit Card, Investment Cash, etc.). Opening balances post to Opening Balance Equity so they never inflate your monthly income.',
      },
      {
        heading: 'Reconciling Against Bank Statements',
        body: 'Open any account detail page and start a Reconciliation session to verify your cleared transactions against your official statement closing balance.',
        steps: [
          'Enter the statement closing date and closing balance.',
          'Check off cleared transactions matching your bank statement.',
          'Finalize once variance reaches zero (or record an explicit adjustment if needed).',
        ],
      },
    ],
    finoraCalculationNote:
      'Account balances are derived from immutable balanced ledger lines. Archiving an account preserves full historical reporting.',
    relatedSlugs: ['transactions', 'getting-started'],
    glossaryKeys: ['opening_balance', 'closing_balance', 'available_balance', 'reconciliation'],
  },
  {
    slug: 'transactions',
    title: 'Transactions, Splits & Transfers',
    category: 'Transactions',
    icon: 'zmdi zmdi-swap-vertical',
    summary:
      'Record expenses, income, internal transfers, multi-category splits, and bulk CSV imports with zero double-counting.',
    moduleRoute: '/transactions',
    tourId: 'transactions',
    sections: [
      {
        heading: 'Using the Right Transaction Type',
        body: 'Choose Expense when money leaves your net worth, Income when new earnings arrive, and Transfer when moving money between two of your own accounts (including credit card repayments).',
      },
      {
        heading: 'Split Transactions & CSV Imports',
        body: 'Use Split rows when one supermarket or utility receipt spans multiple categories. Use the CSV Import Wizard to preview, map, and deduplicate bank statements safely.',
      },
    ],
    finoraCalculationNote:
      'Every transaction writes a balanced journal entry (total debits === total credits). Corrections use auditable reversals rather than silent deletion.',
    relatedSlugs: ['accounts', 'expenses', 'budgeting'],
    glossaryKeys: ['transfer_vs_expense', 'cash_flow', 'reconciliation'],
  },
  {
    slug: 'income',
    title: 'Income Sources, Payslips & Forecasting',
    category: 'Income',
    icon: 'zmdi zmdi-trending-up',
    summary:
      'Manage salaries, freelance streams, payslip deductions (tax/pension), expected income dates, and reliability analytics.',
    moduleRoute: '/income',
    sections: [
      {
        heading: 'Gross Pay, Deductions & Net Deposit',
        body: 'Define recurring Income Sources with optional payslip deduction templates. When recording pay, Finora logs Gross earnings, itemized withholdings, and exact Net deposit in one entry.',
      },
      {
        heading: 'Expected Income & Forecasting',
        body: 'Track upcoming expected payouts on the Expected Income tab and Financial Calendar to anticipate cash inflows before bills fall due.',
      },
    ],
    finoraCalculationNote:
      'Net Deposit = Gross Amount − Sum(Deductions). Foreign-currency income locks in the historical FX rate on the posting date.',
    relatedSlugs: ['transactions', 'budgeting', 'financial-calendar'],
    glossaryKeys: ['gross_vs_net_income', 'cash_flow', 'savings_rate'],
  },
  {
    slug: 'expenses',
    title: 'Expenses, Subscriptions & Shared Splits',
    category: 'Expenses',
    icon: 'zmdi zmdi-shopping-cart',
    summary:
      'Monitor everyday spending, recurring subscriptions, merchant totals, spending limits, and reimbursable shared bills.',
    moduleRoute: '/expenses',
    sections: [
      {
        heading: 'Subscriptions & Spending Limits',
        body: 'Track monthly and annual subscriptions in one place so renewal dates appear on your Financial Calendar. Set soft spending limits on categories or merchants to spot drift early.',
      },
      {
        heading: 'Shared Expenses & Reimbursements',
        body: 'When splitting a bill with friends or colleagues, log their shares as reimbursable so your personal expense analytics stay accurate.',
      },
    ],
    finoraCalculationNote:
      'Only your personal portion of a shared expense counts against your category budgets and cash flow.',
    relatedSlugs: ['budgeting', 'transactions', 'financial-calendar'],
    glossaryKeys: ['shared_expense_split', 'transfer_vs_expense', 'cash_flow'],
  },
  {
    slug: 'budgeting',
    title: 'Budgeting & Virtual Envelopes',
    category: 'Budgeting',
    icon: 'zmdi zmdi-chart-donut',
    summary:
      'Plan spending with Category Limits, Zero-Based Budgeting (ZBB), Virtual Envelopes, Percentage Splits, or Flexible Buckets.',
    moduleRoute: '/budgets',
    tourId: 'budgets',
    sections: [
      {
        heading: 'Choosing a Methodology',
        body: 'Start with Category Budgets for simple monthly limits, or choose Zero-Based Budgeting (ZBB) to assign every rupee/dollar of expected income until Unassigned Remainder equals zero.',
      },
      {
        heading: 'Rollover Rules',
        body: 'Enable Positive Rollover on irregular categories (like car maintenance or gifts) so unused balances carry forward automatically into the next period.',
      },
    ],
    finoraCalculationNote:
      'Budget actuals sum posted expenses for the active period and exclude internal transfers and principal repayments.',
    relatedSlugs: ['expenses', 'income', 'savings-goals'],
    glossaryKeys: ['budget_rollover', 'zero_based_budgeting', 'cash_flow'],
  },
  {
    slug: 'loans-liabilities',
    title: 'Loans, Gold Pawn & Liabilities',
    category: 'Loans & Liabilities',
    icon: 'zmdi zmdi-card',
    summary:
      'Track personal loans, mortgages, credit debt, money lent (receivables), and Gold Pawn tickets with exact interest conventions.',
    moduleRoute: '/liabilities',
    tourId: 'liabilities',
    sections: [
      {
        heading: 'Interest Conventions Explained',
        body: 'Finora supports Reducing Balance, Flat Interest, Compound Interest, and Daily Accrual (Gold Pawn). Each payment splits cleanly into Principal Reduction + Interest Expense.',
      },
      {
        heading: 'Gold Pawn Vault',
        body: 'Track pledged gold weight (grams/sovereigns), karat purity, pawn date, maturity date, daily interest accrual, partial redemptions, and renewals.',
      },
    ],
    finoraCalculationNote:
      'Principal repayments reduce Liability balances on the balance sheet and are never double-counted as operating expenses.',
    relatedSlugs: ['cash-flow-what-if', 'financial-calendar', 'assets-net-worth'],
    glossaryKeys: [
      'principal',
      'interest',
      'reducing_balance',
      'flat_interest',
      'compound_interest',
      'daily_accrual_gold_pawn',
      'liabilities',
    ],
  },
  {
    slug: 'assets-net-worth',
    title: 'Assets, Investments & Net Worth',
    category: 'Assets & Net Worth',
    icon: 'zmdi zmdi-city-alt',
    summary:
      'Track property, vehicles, gold, equities, fixed deposits, depreciation, and your consolidated Net Worth statement.',
    moduleRoute: '/assets',
    sections: [
      {
        heading: 'Preventing Double-Counting',
        body: 'Cash accounts live in Accounts, investment holdings live in Investments, and physical items (real estate, vehicles, jewelry) live in Physical Assets. Finora combines them cleanly without overlap.',
      },
      {
        heading: 'Valuations & Depreciation',
        body: 'Record periodic market valuations or straight-line depreciation so your Net Worth reflects realistic current value over time.',
      },
    ],
    finoraCalculationNote:
      'Net Worth = Sum(Liquid Accounts + Investments + Physical Assets) − Sum(Active Liabilities) converted to base currency.',
    relatedSlugs: ['loans-liabilities', 'reports-analytics', 'activities-vehicles'],
    glossaryKeys: ['net_worth', 'liquid_net_worth', 'depreciation', 'investment_returns'],
  },
  {
    slug: 'savings-goals',
    title: 'Savings Goals & Emergency Fund',
    category: 'Savings Goals',
    icon: 'zmdi zmdi-flag',
    summary:
      'Build emergency funds, travel reserves, and major purchase targets with contribution projections and liquid runway tracking.',
    moduleRoute: '/goals',
    sections: [
      {
        heading: 'Goal Earmarking vs. Separate Accounts',
        body: 'Link a goal to an existing savings account or earmark contributions virtually. Finora tracks your progress percentage and projected target date without duplicating cash in Net Worth.',
      },
      {
        heading: 'Emergency Fund Readiness',
        body: 'Use the Emergency Fund card to compare your liquid reserves against 3, 6, or 12 months of essential spending.',
      },
    ],
    finoraCalculationNote:
      'Projected completion dates use your recurring contribution pace and deterministic decimal division.',
    relatedSlugs: ['accounts', 'budgeting', 'cash-flow-what-if'],
    glossaryKeys: ['liquid_runway', 'available_balance', 'savings_rate'],
  },
  {
    slug: 'cash-flow-what-if',
    title: 'Cash Flow Planning & What-If Scenarios',
    category: 'Cash Flow & What-If',
    icon: 'zmdi zmdi-chart',
    summary:
      'Simulate debt payoff strategies (Avalanche vs. Snowball), affordability checks, and What-If financial scenarios safely.',
    moduleRoute: '/planning',
    sections: [
      {
        heading: 'Debt Payoff Planner',
        body: 'Compare Debt Avalanche (highest interest rate first, lowest total cost) vs. Debt Snowball (smallest balance first, fastest momentum) with optional extra monthly payments.',
      },
      {
        heading: 'Isolated What-If Scenarios',
        body: 'Test big life changes—a new loan, salary change, or major purchase—in Scenario Studio without modifying a single real transaction.',
      },
    ],
    finoraCalculationNote:
      'All simulations run in isolated projection models and never alter your production ledger.',
    relatedSlugs: ['loans-liabilities', 'reports-analytics', 'savings-goals'],
    glossaryKeys: ['what_if_sandbox', 'cash_flow', 'reducing_balance'],
  },
  {
    slug: 'financial-calendar',
    title: 'Financial Calendar & Recurring Schedules',
    category: 'Financial Calendar',
    icon: 'zmdi zmdi-calendar',
    summary:
      'See upcoming bills, subscriptions, expected income, loan installments, and gold pawn maturities in one unified calendar.',
    moduleRoute: '/calendar',
    tourId: 'calendar',
    sections: [
      {
        heading: 'Unified Timeline',
        body: 'Filter events by source (Recurring Bills, Subscriptions, Loan Installments, Gold Pawn Maturities, FD Maturities, Credit Cards, Expected Income) and switch between Month, Week, and List views.',
      },
      {
        heading: 'Marking Occurrences Paid',
        body: 'Click any upcoming obligation to confirm payment and post the corresponding transaction directly to your ledger.',
      },
    ],
    finoraCalculationNote:
      'Calendar events aggregate live due dates across recurring schedules, loans, pawns, and subscriptions without creating duplicate obligations.',
    relatedSlugs: ['expenses', 'loans-liabilities', 'income'],
    glossaryKeys: ['cash_flow', 'daily_accrual_gold_pawn'],
  },
  {
    slug: 'reports-analytics',
    title: 'Reports, Ratios & Exports',
    category: 'Reports & Analytics',
    icon: 'zmdi zmdi-assignment',
    summary:
      'Generate Income Statements, Cash Flow Statements, Net Worth Trends, Financial Health Ratios, and CSV/JSON exports.',
    moduleRoute: '/reports',
    tourId: 'reports',
    sections: [
      {
        heading: 'Financial Health Ratios',
        body: 'Track Savings Rate, Debt-to-Asset Ratio, Expense Coverage, and Liquid Runway over time to spot long-term trends.',
      },
      {
        heading: 'Saved Report Presets & Exports',
        body: 'Save frequently used date ranges and filters as Report Presets, and export clean CSV or JSON snapshots for your accountant or personal archive.',
      },
    ],
    finoraCalculationNote:
      'Every report queries the balanced double-entry ledger directly with explicit base-currency FX conversion.',
    relatedSlugs: ['assets-net-worth', 'accounts', 'settings-portability'],
    glossaryKeys: ['savings_rate', 'debt_to_asset_ratio', 'liquid_runway', 'net_worth'],
  },
  {
    slug: 'activities-vehicles',
    title: 'Income Activities & Vehicle Garage',
    category: 'Income Activities & Vehicles',
    icon: 'zmdi zmdi-car',
    summary:
      'Measure true profitability of side hustles, rentals, or small projects and track vehicle fuel, service, and maintenance costs.',
    moduleRoute: '/activities',
    sections: [
      {
        heading: 'Activity Profitability',
        body: 'Tag revenues and direct expenses to an Activity (e.g., Freelance Design or Rental Unit) to view net profit margin separately from household spending.',
      },
      {
        heading: 'Vehicle Cost & Maintenance Log',
        body: 'Log fuel fills, service intervals, insurance, and repairs per vehicle to calculate true cost per kilometer/mile.',
      },
    ],
    finoraCalculationNote:
      'Activity profit = Attributed Revenue − Attributed Direct Expenses, reconciled against the main ledger.',
    relatedSlugs: ['assets-net-worth', 'expenses', 'income'],
    glossaryKeys: ['depreciation', 'cash_flow'],
  },
  {
    slug: 'documents-privacy',
    title: 'Document Vault & Privacy Controls',
    category: 'Documents & Privacy',
    icon: 'zmdi zmdi-folder',
    summary:
      'Attach receipts, loan agreements, pawn tickets, and warranties securely to private storage with zero public URL exposure.',
    moduleRoute: '/documents',
    sections: [
      {
        heading: 'Private Authenticated Storage',
        body: 'Uploaded PDFs and receipt images are validated by magic bytes and stored on Finora’s private disk. Files are streamed only to the authenticated owner.',
      },
      {
        heading: 'Privacy Blur Mode',
        body: 'Click the eye icon in the top bar anytime to mask all monetary amounts when sharing your screen or working in public.',
      },
    ],
    finoraCalculationNote:
      'Documents never alter ledger balances; they provide audit-grade evidence linked to transactions, loans, pawns, and assets.',
    relatedSlugs: ['transactions', 'loans-liabilities', 'settings-portability'],
    glossaryKeys: ['reconciliation'],
  },
  {
    slug: 'settings-portability',
    title: 'Settings, Theme Studio & Data Portability',
    category: 'Settings & Portability',
    icon: 'zmdi zmdi-settings',
    summary:
      'Customize Gaussian themes and Glass Blur, manage active sessions, replay tutorials, and export full JSON/CSV backups.',
    moduleRoute: '/settings/profile',
    sections: [
      {
        heading: 'Theme Studio & Preferences',
        body: 'Choose from 12 curated dark Gaussian presets, adjust live Glass Blur, upload a custom background image, or design 1–5 color studio artwork inside Settings → Theme & Appearance.',
      },
      {
        heading: 'Learning Controls & Data Portability',
        body: 'Toggle contextual info icons, replay onboarding or product walkthroughs anytime, and export your complete financial archive from Data Portability.',
      },
    ],
    finoraCalculationNote:
      'Changing display themes, experience tiers, or tutorial preferences never modifies any financial ledger record.',
    relatedSlugs: ['getting-started', 'documents-privacy'],
    glossaryKeys: ['opening_balance', 'net_worth'],
  },
];

export const HELP_ARTICLE_BY_SLUG: Record<string, HelpArticle> = Object.fromEntries(
  HELP_ARTICLES.map((article) => [article.slug, article]),
);

export function getHelpArticle(slug: string): HelpArticle | undefined {
  return HELP_ARTICLE_BY_SLUG[slug];
}
