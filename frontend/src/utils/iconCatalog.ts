export interface IconCatalogEntry {
  key: string;
  label: string;
  group: string;
}

export const FIN_COLOR_TOKENS: readonly { hex: string; name: string }[] = [
  { hex: '#14b6ff', name: 'Sky Blue' },
  { hex: '#3b82f6', name: 'Royal Blue' },
  { hex: '#6366f1', name: 'Indigo' },
  { hex: '#7934f3', name: 'Violet' },
  { hex: '#a855f7', name: 'Purple' },
  { hex: '#ec4899', name: 'Pink' },
  { hex: '#f43f5e', name: 'Rose' },
  { hex: '#ef4444', name: 'Red' },
  { hex: '#f97316', name: 'Orange' },
  { hex: '#f59e0b', name: 'Amber' },
  { hex: '#eab308', name: 'Gold' },
  { hex: '#84cc16', name: 'Lime' },
  { hex: '#22c55e', name: 'Green' },
  { hex: '#10b981', name: 'Emerald' },
  { hex: '#14b8a6', name: 'Teal' },
  { hex: '#64748b', name: 'Slate' },
] as const;

export const FIN_ICON_CATALOG: readonly IconCatalogEntry[] = [
  // Money & Banking
  { key: 'zmdi-money', label: 'Cash', group: 'Money & Banking' },
  { key: 'zmdi-money-box', label: 'Salary', group: 'Money & Banking' },
  { key: 'zmdi-balance', label: 'Bank', group: 'Money & Banking' },
  { key: 'zmdi-balance-wallet', label: 'Wallet', group: 'Money & Banking' },
  { key: 'zmdi-card', label: 'Credit Card', group: 'Money & Banking' },
  { key: 'zmdi-card-giftcard', label: 'Gift Card', group: 'Money & Banking' },
  { key: 'zmdi-receipt', label: 'Receipt / Tax', group: 'Money & Banking' },
  { key: 'zmdi-swap', label: 'Transfer', group: 'Money & Banking' },
  { key: 'zmdi-chart', label: 'Chart', group: 'Money & Banking' },
  { key: 'zmdi-chart-donut', label: 'Budget', group: 'Money & Banking' },
  { key: 'zmdi-lock-outline', label: 'Fixed Deposit', group: 'Money & Banking' },
  { key: 'zmdi-shield-check', label: 'Savings', group: 'Money & Banking' },

  // Food & Home
  { key: 'zmdi-home', label: 'Home / Rent', group: 'Food & Home' },
  { key: 'zmdi-city', label: 'Property', group: 'Food & Home' },
  { key: 'zmdi-key', label: 'Mortgage / Keys', group: 'Food & Home' },
  { key: 'zmdi-flash', label: 'Electricity', group: 'Food & Home' },
  { key: 'zmdi-invert-colors', label: 'Water Utility', group: 'Food & Home' },
  { key: 'zmdi-wifi-alt', label: 'Internet / WiFi', group: 'Food & Home' },
  { key: 'zmdi-phone', label: 'Phone', group: 'Food & Home' },
  { key: 'zmdi-cutlery', label: 'Dining', group: 'Food & Home' },
  { key: 'zmdi-coffee', label: 'Coffee / Cafe', group: 'Food & Home' },
  { key: 'zmdi-shopping-basket', label: 'Groceries', group: 'Food & Home' },
  { key: 'zmdi-shopping-cart', label: 'Shopping', group: 'Food & Home' },
  { key: 'zmdi-store', label: 'Store / Retail', group: 'Food & Home' },
  { key: 'zmdi-lamp', label: 'Furnishing', group: 'Food & Home' },
  { key: 'zmdi-flower', label: 'Garden / Home', group: 'Food & Home' },

  // Transport & Vehicle
  { key: 'zmdi-car', label: 'Car / Vehicle', group: 'Transport & Vehicle' },
  { key: 'zmdi-bike', label: 'Motorcycle / Bike', group: 'Transport & Vehicle' },
  { key: 'zmdi-bus', label: 'Public Transit', group: 'Transport & Vehicle' },
  { key: 'zmdi-car-taxi', label: 'Ride-Hailing', group: 'Transport & Vehicle' },
  { key: 'zmdi-railway', label: 'Train', group: 'Transport & Vehicle' },
  { key: 'zmdi-airplane', label: 'Flights / Travel', group: 'Transport & Vehicle' },
  { key: 'zmdi-gas-station', label: 'Fuel', group: 'Transport & Vehicle' },
  { key: 'zmdi-wrench', label: 'Maintenance & Parts', group: 'Transport & Vehicle' },
  { key: 'zmdi-parking', label: 'Parking', group: 'Transport & Vehicle' },
  { key: 'zmdi-shield-security', label: 'Insurance & License', group: 'Transport & Vehicle' },
  { key: 'zmdi-compass', label: 'Navigation / Trip', group: 'Transport & Vehicle' },
  { key: 'zmdi-pin', label: 'Location', group: 'Transport & Vehicle' },

  // Health & Education
  { key: 'zmdi-hospital', label: 'Hospital / Medical', group: 'Health & Education' },
  { key: 'zmdi-favorite', label: 'Health / Giving', group: 'Health & Education' },
  { key: 'zmdi-run', label: 'Fitness / Gym', group: 'Health & Education' },
  { key: 'zmdi-graduation-cap', label: 'Education', group: 'Health & Education' },
  { key: 'zmdi-book', label: 'Books / Courses', group: 'Health & Education' },
  { key: 'zmdi-library', label: 'Library / Tuition', group: 'Health & Education' },
  { key: 'zmdi-face', label: 'Personal Care', group: 'Health & Education' },
  { key: 'zmdi-cut', label: 'Salon / Grooming', group: 'Health & Education' },
  { key: 'zmdi-airline-seat-flat', label: 'Wellness', group: 'Health & Education' },
  { key: 'zmdi-eye', label: 'Vision / Optical', group: 'Health & Education' },

  // Assets & Investments
  { key: 'zmdi-toll', label: 'Gold & Jewellery', group: 'Assets & Investments' },
  { key: 'zmdi-trending-up', label: 'Stocks / Growth', group: 'Assets & Investments' },
  { key: 'zmdi-trending-down', label: 'Loss / Depreciation', group: 'Assets & Investments' },
  { key: 'zmdi-globe', label: 'Foreign Currency', group: 'Assets & Investments' },
  { key: 'zmdi-layers', label: 'Portfolio / Assets', group: 'Assets & Investments' },
  { key: 'zmdi-devices', label: 'Equipment / Tech', group: 'Assets & Investments' },
  { key: 'zmdi-smartphone-android', label: 'Mobile / Digital', group: 'Assets & Investments' },
  { key: 'zmdi-archive', label: 'Valuables / Vault', group: 'Assets & Investments' },
  { key: 'zmdi-collection-bookmark', label: 'Bonds / Notes', group: 'Assets & Investments' },
  { key: 'zmdi-flag', label: 'Financial Goal', group: 'Assets & Investments' },

  // Work & Gig
  { key: 'zmdi-case', label: 'Business / Work', group: 'Work & Gig' },
  { key: 'zmdi-laptop', label: 'Freelance / Remote', group: 'Work & Gig' },
  { key: 'zmdi-accounts', label: 'Clients / Team', group: 'Work & Gig' },
  { key: 'zmdi-assignment', label: 'Contracts / Loans', group: 'Work & Gig' },
  { key: 'zmdi-assignment-check', label: 'Invoices', group: 'Work & Gig' },
  { key: 'zmdi-truck', label: 'Delivery / Logistics', group: 'Work & Gig' },
  { key: 'zmdi-star', label: 'Bonus / Commission', group: 'Work & Gig' },
  { key: 'zmdi-time', label: 'Hourly Work', group: 'Work & Gig' },
  { key: 'zmdi-calendar', label: 'Recurring / Schedule', group: 'Work & Gig' },
  { key: 'zmdi-folder-outline', label: 'Documents', group: 'Work & Gig' },

  // Entertainment & System
  { key: 'zmdi-tv-play', label: 'Streaming / Media', group: 'System & Lifestyle' },
  { key: 'zmdi-movie', label: 'Movies / Cinema', group: 'System & Lifestyle' },
  { key: 'zmdi-headset', label: 'Music / Audio', group: 'System & Lifestyle' },
  { key: 'zmdi-gamepad', label: 'Gaming', group: 'System & Lifestyle' },
  { key: 'zmdi-camera', label: 'Photography', group: 'System & Lifestyle' },
  { key: 'zmdi-label', label: 'Tag / General', group: 'System & Lifestyle' },
  { key: 'zmdi-bookmark', label: 'Bookmark / Label', group: 'System & Lifestyle' },
  { key: 'zmdi-notifications', label: 'Alerts', group: 'System & Lifestyle' },
  { key: 'zmdi-settings', label: 'Automation / Rules', group: 'System & Lifestyle' },
  { key: 'zmdi-tune', label: 'Adjustments', group: 'System & Lifestyle' },
  { key: 'zmdi-alert-circle-o', label: 'Fees / Penalties', group: 'System & Lifestyle' },
  { key: 'zmdi-help-outline', label: 'Other / Misc', group: 'System & Lifestyle' },
] as const;

const ALLOWED_ICON_SET = new Set<string>(FIN_ICON_CATALOG.map((i) => i.key));

export function isAllowedIconKey(key: string): boolean {
  return ALLOWED_ICON_SET.has(key);
}

export function safeIconClass(key: string | null | undefined, fallback = 'zmdi-label'): string {
  if (key && ALLOWED_ICON_SET.has(key)) {
    return `zmdi ${key}`;
  }
  return `zmdi ${fallback}`;
}
