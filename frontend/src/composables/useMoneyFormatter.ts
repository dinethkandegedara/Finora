import type { DecimalString } from '@/types/money';

export interface FormatMoneyOptions {
  currencyCode: string;
  symbol?: string;
  decimalDigits?: number;
  symbolPosition?: 'prefix' | 'suffix';
  showPlusSign?: boolean;
}

const KNOWN_ZERO_DECIMAL = new Set(['JPY', 'KRW', 'VND', 'CLP', 'ISK']);
const KNOWN_THREE_DECIMAL = new Set(['KWD', 'BHD', 'OMR', 'JOD', 'TND']);

export function defaultDecimalDigitsFor(currencyCode: string): number {
  const code = currencyCode.trim().toUpperCase();
  if (KNOWN_ZERO_DECIMAL.has(code)) return 0;
  if (KNOWN_THREE_DECIMAL.has(code)) return 3;
  return 2;
}

/**
 * Pure string-based decimal formatter — NEVER coerces DecimalString through JS Number()
 * so 14+ digit balances never suffer IEEE-754 precision loss.
 */
export function formatDecimalMoney(amount: DecimalString, options: FormatMoneyOptions): string {
  const raw = amount.trim();
  const isNegative = raw.startsWith('-');
  const unsigned = raw.replace(/^[+-]/, '');
  const [rawInt = '0', rawFrac = ''] = unsigned.split('.');

  const digits = options.decimalDigits ?? defaultDecimalDigitsFor(options.currencyCode);
  const cleanInt = rawInt.replace(/\D/g, '').replace(/^0+(?=\d)/, '') || '0';
  const groupedInt = cleanInt.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

  let formattedNumber = groupedInt;
  if (digits > 0) {
    const cleanFrac = rawFrac.replace(/\D/g, '').padEnd(digits, '0').slice(0, digits);
    formattedNumber = `${groupedInt}.${cleanFrac}`;
  }

  const isZero = /^0+(?:\.0+)?$/.test(formattedNumber.replace(/,/g, ''));
  const sign = isNegative && !isZero ? '-' : options.showPlusSign && !isZero ? '+' : '';
  const unit = options.symbol ?? options.currencyCode.toUpperCase();

  if (options.symbolPosition === 'suffix') {
    return `${sign}${formattedNumber} ${unit}`;
  }

  return `${sign}${unit} ${formattedNumber}`;
}

/**
 * Sanitizes pasted or typed monetary strings: strips currency symbols, commas & whitespace,
 * rejects scientific notation (e/E), and enforces currency decimalDigits.
 */
export function sanitizeMoneyInput(
  raw: string,
  decimalDigits = 2,
  allowNegative = false,
): DecimalString {
  if (/[eE]/.test(raw)) {
    // Reject scientific notation characters completely
    raw = raw.replace(/[eE][+-]?\d*/g, '');
  }

  const trimmed = raw.trim();
  const hasLeadingMinus = allowNegative && trimmed.startsWith('-');

  // Keep only digits and dots
  const stripped = trimmed.replace(/[^0-9.]/g, '');
  if (stripped === '') {
    return hasLeadingMinus ? '-' : '';
  }

  if (decimalDigits <= 0) {
    const intOnly = stripped.split('.')[0] ?? '';
    return `${hasLeadingMinus ? '-' : ''}${intOnly}`;
  }

  const firstDot = stripped.indexOf('.');
  if (firstDot === -1) {
    return `${hasLeadingMinus ? '-' : ''}${stripped}`;
  }

  const intPart = stripped.slice(0, firstDot) || '0';
  const fracPart = stripped
    .slice(firstDot + 1)
    .replace(/\./g, '')
    .slice(0, decimalDigits);

  return `${hasLeadingMinus ? '-' : ''}${intPart}.${fracPart}`;
}

export function useMoneyFormatter() {
  return {
    formatDecimalMoney,
    sanitizeMoneyInput,
    defaultDecimalDigitsFor,
  };
}
