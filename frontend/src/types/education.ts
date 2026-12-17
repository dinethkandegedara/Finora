export type OnboardingChecklistStepKey =
  | 'first_account'
  | 'income_source'
  | 'first_transaction'
  | 'monthly_budget'
  | 'debt_or_goal'
  | 'dashboard_tour';

export type WalkthroughTourId =
  | 'dashboard'
  | 'transactions'
  | 'budgets'
  | 'liabilities'
  | 'calendar'
  | 'reports';

export interface OnboardingChecklistState {
  dismissed: boolean;
  steps: Record<OnboardingChecklistStepKey, boolean>;
}

export interface CompletedToursState {
  completed: WalkthroughTourId[];
  skipped: WalkthroughTourId[];
}

export interface HelpPreferencesState {
  show_info_tips: boolean;
  auto_suggest_tours: boolean;
}

export interface UserEducationStateData {
  onboarding_checklist: OnboardingChecklistState;
  completed_tours: CompletedToursState;
  dismissed_tips: string[];
  help_preferences: HelpPreferencesState;
  updated_at: string | null;
}

export interface UpdateEducationStatePayload {
  onboarding_checklist?: {
    dismissed?: boolean;
    steps?: Partial<Record<OnboardingChecklistStepKey, boolean>>;
  };
  complete_tour?: WalkthroughTourId;
  skip_tour?: WalkthroughTourId;
  dismiss_tip?: string;
  dismissed_tips?: string[];
  help_preferences?: Partial<HelpPreferencesState>;
}

export const DEFAULT_EDUCATION_STATE: UserEducationStateData = {
  onboarding_checklist: {
    dismissed: false,
    steps: {
      first_account: false,
      income_source: false,
      first_transaction: false,
      monthly_budget: false,
      debt_or_goal: false,
      dashboard_tour: false,
    },
  },
  completed_tours: {
    completed: [],
    skipped: [],
  },
  dismissed_tips: [],
  help_preferences: {
    show_info_tips: true,
    auto_suggest_tours: false,
  },
  updated_at: null,
};
