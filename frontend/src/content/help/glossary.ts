export type GlossaryTermKey =
  | 'principal'
  | 'interest'
  | 'reducing_balance'
  | 'flat_interest'
  | 'compound_interest'
  | 'daily_accrual_gold_pawn'
  | 'opening_balance'
  | 'closing_balance'
  | 'available_balance'
  | 'net_worth'
  | 'liquid_net_worth'
  | 'liabilities'
  | 'budget_rollover'
  | 'zero_based_budgeting'
  | 'cash_flow'
  | 'reconciliation'
  | 'depreciation'
  | 'investment_returns'
  | 'transfer_vs_expense'
  | 'gross_vs_net_income'
  | 'shared_expense_split'
  | 'savings_rate'
  | 'debt_to_asset_ratio'
  | 'liquid_runway'
  | 'what_if_sandbox';

export interface GlossaryEntry {
  key: GlossaryTermKey;
  term: string;
  category: string;
  shortTooltip: string;
  fullExplanation: string;
  finoraFormulaNote: string;
  helpSlug: string;
  relatedSlugs: string[];
}

export const FINANCIAL_GLOSSARY: Record<GlossaryTermKey, GlossaryEntry> = {
  principal: {
    key: 'principal',
    term: 'Principal',
    category: 'Loans & Liabilities',
    shortTooltip:
      'The original amount borrowed (or still owed) before interest and fees. Principal repayments reduce your debt balance and are never double-counted as an operating expense.',
    fullExplanation:
      'Principal is the core sum of money borrowed on a loan, mortgage, or pawn ticket. Each loan payment is split between reducing this principal balance and paying interest or fees.',
    finoraFormulaNote:
      'Finora posts principal repayment as a balance-sheet liability reduction (DR Liability / CR Cash) and only posts interest & fees to Expense accounts—preventing expense double-counting.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['transactions', 'reports-analytics'],
  },
  interest: {
    key: 'interest',
    term: 'Interest',
    category: 'Loans & Liabilities',
    shortTooltip:
      'The cost of borrowing money (or reward earned on deposits), expressed as an annual or monthly rate.',
    fullExplanation:
      'Interest is charged by lenders on outstanding debt or earned on savings and fixed deposits. How much interest you pay depends on the interest convention: reducing balance, flat rate, compound, or daily accrual.',
    finoraFormulaNote:
      'Finora computes all interest schedules using arbitrary-precision BigDecimal arithmetic with explicit HALF_UP rounding on the backend.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['assets-net-worth'],
  },
  reducing_balance: {
    key: 'reducing_balance',
    term: 'Reducing Balance Interest',
    category: 'Loans & Liabilities',
    shortTooltip:
      'Interest is calculated only on the remaining unpaid principal each period. Paying extra principal early lowers future interest.',
    fullExplanation:
      'Under a reducing-balance (amortized) loan, each installment pays the interest accrued on the current remaining principal, and the remainder reduces principal. Over time, the interest portion shrinks while the principal portion grows.',
    finoraFormulaNote:
      'Finora recalculates period interest strictly against remaining principal using BigDecimal amortization schedules.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['cash-flow-what-if'],
  },
  flat_interest: {
    key: 'flat_interest',
    term: 'Flat Interest',
    category: 'Loans & Liabilities',
    shortTooltip:
      'Interest is calculated on the original principal for the entire loan tenure, even as you pay down the balance.',
    fullExplanation:
      'Flat-rate loans compute total interest upfront as Original Principal × Annual Rate × Term, divided evenly across installments. The effective APR is typically much higher than the stated flat rate.',
    finoraFormulaNote:
      'Finora tracks flat-rate loans with fixed interest per period against original principal while still separating principal vs. interest in the double-entry ledger.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['cash-flow-what-if'],
  },
  compound_interest: {
    key: 'compound_interest',
    term: 'Compound Interest',
    category: 'Loans & Liabilities',
    shortTooltip:
      'Interest is calculated on both the principal and any previously accumulated unpaid interest.',
    fullExplanation:
      'Compounding accelerates growth on investments and fixed deposits, and increases cost on revolving debt such as credit cards when balances are carried across billing cycles.',
    finoraFormulaNote:
      'Finora models compounding frequency per account/instrument using deterministic decimal precision.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['savings-goals', 'assets-net-worth'],
  },
  daily_accrual_gold_pawn: {
    key: 'daily_accrual_gold_pawn',
    term: 'Daily Accrual (Gold Pawn)',
    category: 'Loans & Liabilities',
    shortTooltip:
      'Interest accrues per calendar day on the active pawn principal using Actual/365 or Actual/360 day-count conventions.',
    fullExplanation:
      'Gold pawn tickets accrue interest daily from the pawn date until partial redemption, renewal, or full settlement. Paying interest or reducing principal updates the running balance immediately.',
    finoraFormulaNote:
      'Finora computes daily pawn accrual on the backend using BigDecimal (Principal × Annual Rate × Days / Day-Count Basis) and tracks pledged gold weight & purity separately from liquid cash.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['financial-calendar'],
  },
  opening_balance: {
    key: 'opening_balance',
    term: 'Opening Balance',
    category: 'Accounts',
    shortTooltip:
      'The starting balance of an account when you begin tracking it in Finora—posted to Opening Balance Equity, not Income.',
    fullExplanation:
      'Your opening balance reflects money you already held before starting Finora. Recording it properly ensures your real-world account balance matches your bank without distorting your monthly income.',
    finoraFormulaNote:
      'Finora posts opening balances against the Opening Balance Equity system account so they never inflate your Income reports.',
    helpSlug: 'accounts',
    relatedSlugs: ['getting-started', 'transactions'],
  },
  closing_balance: {
    key: 'closing_balance',
    term: 'Closing Balance',
    category: 'Accounts',
    shortTooltip:
      'The ending balance of an account at the close of a period or bank statement after all posted transactions.',
    fullExplanation:
      'During account reconciliation, you compare your bank statement closing balance against Finora’s cleared ledger balance to ensure no transactions were missed or duplicated.',
    finoraFormulaNote:
      'Finora derives closing balances strictly from balanced double-entry ledger lines—never from mutable frontend totals.',
    helpSlug: 'accounts',
    relatedSlugs: ['reports-analytics'],
  },
  available_balance: {
    key: 'available_balance',
    term: 'Available Balance',
    category: 'Accounts',
    shortTooltip:
      'Spendable funds in an account after accounting for earmarked goal allocations or credit limits.',
    fullExplanation:
      'Available balance shows how much money is immediately usable. For credit cards, it reflects remaining credit limit; for cash/bank accounts, it reflects current ledger balance.',
    finoraFormulaNote:
      'Earmarked savings goals track progress without removing cash from your bank account—preventing double-counting while clarifying spendable cash.',
    helpSlug: 'accounts',
    relatedSlugs: ['savings-goals'],
  },
  net_worth: {
    key: 'net_worth',
    term: 'Net Worth',
    category: 'Assets & Net Worth',
    shortTooltip:
      'Total Assets (cash accounts + investments + physical assets) minus Total Liabilities (loans, credit cards, pawn debt).',
    fullExplanation:
      'Net worth is the single clearest snapshot of overall financial health. Transfers between your own accounts or buying an asset with cash shift composition without artificially inflating or shrinking net worth.',
    finoraFormulaNote:
      'Finora converts multi-currency accounts and assets using stored historical/spot FX rates and enforces strict anti-double-counting between accounts, investments, and physical assets.',
    helpSlug: 'assets-net-worth',
    relatedSlugs: ['reports-analytics', 'accounts'],
  },
  liquid_net_worth: {
    key: 'liquid_net_worth',
    term: 'Liquid Net Worth',
    category: 'Assets & Net Worth',
    shortTooltip:
      'Cash, bank balances, and readily convertible liquid assets minus short-term liabilities—excluding illiquid property or vehicles.',
    fullExplanation:
      'Unlike total net worth, liquid net worth measures how much wealth you can access quickly during an emergency without selling real estate, vehicles, or locked long-term assets.',
    finoraFormulaNote:
      'Finora sums accounts marked liquid plus liquid investment positions minus short-term debt obligations.',
    helpSlug: 'assets-net-worth',
    relatedSlugs: ['savings-goals', 'reports-analytics'],
  },
  liabilities: {
    key: 'liabilities',
    term: 'Liabilities',
    category: 'Loans & Liabilities',
    shortTooltip:
      'All money you owe to banks, lenders, pawn brokers, or individuals—subtracted from assets when calculating Net Worth.',
    fullExplanation:
      'Liabilities include personal loans, mortgages, vehicle leases, credit card balances, gold pawn tickets, and personal IOUs. Tracking them alongside assets gives an honest view of your net position.',
    finoraFormulaNote:
      'Finora tracks each liability’s principal, accrued interest, and schedule independently in the ledger.',
    helpSlug: 'loans-liabilities',
    relatedSlugs: ['assets-net-worth', 'cash-flow-what-if'],
  },
  budget_rollover: {
    key: 'budget_rollover',
    term: 'Budget Rollover',
    category: 'Budgeting',
    shortTooltip:
      'Controls whether unspent (or overspent) category amounts carry forward into the next budget period.',
    fullExplanation:
      'With rollover enabled, unspent money in a category (such as Annual Maintenance or Clothing) adds to next month’s allowance. Without rollover, every period resets cleanly to your planned limit.',
    finoraFormulaNote:
      'Finora supports None, Positive-Only (surplus carries over), and Full Rollover (both surplus and deficit carry over) per budget or category.',
    helpSlug: 'budgeting',
    relatedSlugs: ['expenses'],
  },
  zero_based_budgeting: {
    key: 'zero_based_budgeting',
    term: 'Zero-Based Budgeting (ZBB)',
    category: 'Budgeting',
    shortTooltip:
      'Every unit of expected period income is deliberately assigned to expenses, debt payoff, or savings until Unassigned Income equals zero.',
    fullExplanation:
      'Zero-Based Budgeting does not mean spending everything—it means giving every rupee or dollar a job (including savings and emergency funds) before the month begins.',
    finoraFormulaNote:
      'Finora computes Unassigned Remainder = Expected Period Income − Sum(Category & Goal Allocations) in BigDecimal.',
    helpSlug: 'budgeting',
    relatedSlugs: ['income', 'savings-goals'],
  },
  cash_flow: {
    key: 'cash_flow',
    term: 'Net Cash Flow',
    category: 'Cash Flow & What-If',
    shortTooltip:
      'Real Income minus Real Expenses over a selected period. Internal transfers between your own accounts are excluded.',
    fullExplanation:
      'Positive cash flow means you earned more than you spent, growing your savings or paying down debt. Negative cash flow means spending exceeded income during that period.',
    finoraFormulaNote:
      'Finora strictly excludes account-to-account transfers and opening balances from Cash Flow totals.',
    helpSlug: 'cash-flow-what-if',
    relatedSlugs: ['reports-analytics', 'transactions'],
  },
  reconciliation: {
    key: 'reconciliation',
    term: 'Account Reconciliation',
    category: 'Accounts',
    shortTooltip:
      'Matching Finora’s recorded transactions against your official bank statement to confirm zero missing or duplicate entries.',
    fullExplanation:
      'Reconciliation locks in verified statement checkpoints. If there is a variance between your statement closing balance and cleared transactions, Finora highlights the exact discrepancy before finalizing.',
    finoraFormulaNote:
      'Finalizing a reconciliation marks matched ledger lines as reconciled and creates an explicit adjustment entry only if you authorize one.',
    helpSlug: 'accounts',
    relatedSlugs: ['transactions'],
  },
  depreciation: {
    key: 'depreciation',
    term: 'Depreciation',
    category: 'Assets & Net Worth',
    shortTooltip:
      'Gradual reduction in a physical asset’s book value (such as a vehicle or equipment) over its useful life.',
    fullExplanation:
      'Physical assets lose value over time due to wear and age. Recording straight-line depreciation or periodic market valuations keeps your Net Worth realistic rather than stuck at original purchase price.',
    finoraFormulaNote:
      'Finora calculates straight-line depreciation from Purchase Cost, Salvage Value, and Useful Life while preserving full historical valuation logs.',
    helpSlug: 'assets-net-worth',
    relatedSlugs: ['activities-vehicles'],
  },
  investment_returns: {
    key: 'investment_returns',
    term: 'Investment Returns & Cost Basis',
    category: 'Assets & Net Worth',
    shortTooltip:
      'Tracks unrealized gains (current market value minus cost basis) and realized gains when holdings are sold.',
    fullExplanation:
      'Cost basis is the total amount you paid to acquire an investment (including brokerage fees). Comparing current value against cost basis reveals your true return without mixing in new deposits.',
    finoraFormulaNote:
      'Finora tracks lots and cost basis in decimal precision so deposits are never confused with investment profit.',
    helpSlug: 'assets-net-worth',
    relatedSlugs: ['reports-analytics'],
  },
  transfer_vs_expense: {
    key: 'transfer_vs_expense',
    term: 'Transfers vs. Expenses',
    category: 'Transactions',
    shortTooltip:
      'Moving money between two of your own accounts (e.g., Bank → Wallet or Bank → Credit Card) is a Transfer, never an Expense or Income.',
    fullExplanation:
      'Recording a credit card bill payment or cash withdrawal as an expense would double-count spending you already logged. Using Transfer keeps your cash flow and budgets accurate.',
    finoraFormulaNote:
      'Finora posts transfers as balanced Asset/Liability movements with zero impact on Income or Expense totals.',
    helpSlug: 'transactions',
    relatedSlugs: ['accounts', 'budgeting'],
  },
  gross_vs_net_income: {
    key: 'gross_vs_net_income',
    term: 'Gross vs. Net Income',
    category: 'Income',
    shortTooltip:
      'Gross is total earnings before withholdings (tax, pension, EPF/ETF); Net is the actual take-home amount deposited into your account.',
    fullExplanation:
      'Recording both Gross pay and Payslip Deductions lets you track true earning power and annual tax paid while keeping your deposit account balance exact.',
    finoraFormulaNote:
      'Finora posts Gross Income, itemized Deductions, and Net Account Deposit in one balanced multi-line ledger entry.',
    helpSlug: 'income',
    relatedSlugs: ['reports-analytics'],
  },
  shared_expense_split: {
    key: 'shared_expense_split',
    term: 'Shared Expense & Reimbursements',
    category: 'Expenses',
    shortTooltip:
      'Split a group bill so only your personal share hits your budget, while others’ shares are tracked as receivables until reimbursed.',
    fullExplanation:
      'When you pay a dinner or utility bill for friends or family, marking their portions as reimbursable prevents your personal expense charts from looking artificially high.',
    finoraFormulaNote:
      'Finora tracks each participant’s owed share separately and links incoming reimbursements directly to the receivable.',
    helpSlug: 'expenses',
    relatedSlugs: ['loans-liabilities', 'budgeting'],
  },
  savings_rate: {
    key: 'savings_rate',
    term: 'Savings Rate',
    category: 'Reports & Analytics',
    shortTooltip:
      'Percentage of net income retained after operating expenses: (Income − Expenses) ÷ Income × 100%.',
    fullExplanation:
      'Your savings rate measures how fast you build wealth. A common healthy benchmark is 20% or higher, though any positive trend strengthens financial resilience.',
    finoraFormulaNote:
      'Computed on the backend from posted period Income and Expense ledger entries (excluding transfers).',
    helpSlug: 'reports-analytics',
    relatedSlugs: ['savings-goals', 'cash-flow-what-if'],
  },
  debt_to_asset_ratio: {
    key: 'debt_to_asset_ratio',
    term: 'Debt-to-Asset Ratio',
    category: 'Reports & Analytics',
    shortTooltip:
      'Total Liabilities divided by Total Assets × 100%. Lower percentages indicate stronger solvency and less leverage risk.',
    fullExplanation:
      'A debt-to-asset ratio below 35% is generally considered conservative, while ratios above 60% signal high debt pressure relative to what you own.',
    finoraFormulaNote:
      'Derived from your live Net Worth balance sheet in base currency using BigDecimal precision.',
    helpSlug: 'reports-analytics',
    relatedSlugs: ['loans-liabilities', 'assets-net-worth'],
  },
  liquid_runway: {
    key: 'liquid_runway',
    term: 'Liquid Runway (Emergency Months)',
    category: 'Reports & Analytics',
    shortTooltip:
      'How many months your liquid cash reserves can cover average monthly essential expenses if income stops.',
    fullExplanation:
      'Financial planners typically recommend 3 to 6 months of liquid runway (6 to 12 months for variable or freelance income).',
    finoraFormulaNote:
      'Finora divides total liquid account balances by trailing average monthly expenses.',
    helpSlug: 'savings-goals',
    relatedSlugs: ['reports-analytics', 'accounts'],
  },
  what_if_sandbox: {
    key: 'what_if_sandbox',
    term: 'What-If Scenario Sandbox',
    category: 'Cash Flow & What-If',
    shortTooltip:
      'Simulates income changes, extra debt payments, or big purchases in an isolated forecast without touching your real ledger.',
    fullExplanation:
      'Use Scenario Studio to test major financial decisions—like taking a car loan, accelerating debt payoff, or switching jobs—before committing in real life.',
    finoraFormulaNote:
      'All scenario projections run in isolated simulation tables and never create or modify real financial ledger entries.',
    helpSlug: 'cash-flow-what-if',
    relatedSlugs: ['loans-liabilities', 'savings-goals'],
  },
};

export function getGlossaryEntry(key: GlossaryTermKey): GlossaryEntry {
  return FINANCIAL_GLOSSARY[key];
}

export const GLOSSARY_LIST: GlossaryEntry[] = Object.values(FINANCIAL_GLOSSARY);
