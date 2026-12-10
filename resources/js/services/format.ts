/**
 * Decimal-safe formatting helpers for TechNiPos.
 * Backend monetary values arrive as decimal strings (DECIMAL(14,2) / DECIMAL(14,4)).
 */

export type NumericInput = string | number | null | undefined;

/**
 * Normalize a string/number decimal input into a clean canonical string or null.
 */
function normalizeDecimalString(value: NumericInput): string | null {
    if (value === null || value === undefined) {
        return null;
    }

    if (typeof value === 'number') {
        if (!Number.isFinite(value)) {
            return null;
        }
        return value.toString();
    }

    const trimmed = value.trim().replace(/,/g, '');
    if (trimmed === '' || !/^[+-]?\d*(\.\d+)?$/.test(trimmed)) {
        return null;
    }

    return trimmed;
}

/**
 * Safely parse a numeric input to a JS number (with fallback 0).
 */
export function toNumber(value: NumericInput, fallback = 0): number {
    const normalized = normalizeDecimalString(value);
    if (normalized === null) {
        return fallback;
    }
    const parsed = Number(normalized);
    return Number.isFinite(parsed) ? parsed : fallback;
}

/**
 * Round a decimal string using half-up arithmetic without floating-point drift
 * where practical, then format with thousands separators (comma) and dot decimal.
 */
export function formatNumber(value: NumericInput, decimals = 2): string {
    const normalized = normalizeDecimalString(value);
    const safeDecimals = Math.max(0, Math.min(8, Math.trunc(decimals)));

    if (normalized === null) {
        return safeDecimals > 0 ? `0.${'0'.repeat(safeDecimals)}` : '0';
    }

    const negative = normalized.startsWith('-');
    const unsigned = normalized.replace(/^[+-]/, '');
    const [rawInt = '0', rawFrac = ''] = unsigned.split('.');

    const digits = `${rawInt.replace(/^0+(?=\d)/, '') || '0'}${rawFrac}`;
    const fracLen = rawFrac.length;

    let intPart: string;
    let fracPart: string;

    if (safeDecimals >= fracLen) {
        intPart = rawInt.replace(/^0+(?=\d)/, '') || '0';
        fracPart = rawFrac.padEnd(safeDecimals, '0');
    } else {
        // Round half-up using BigInt for exact decimal precision
        const cutIndex = digits.length - (fracLen - safeDecimals);
        const kept = digits.slice(0, cutIndex) || '0';
        const nextDigit = Number(digits[cutIndex] ?? '0');

        let rounded = BigInt(kept);
        if (nextDigit >= 5) {
            rounded += 1n;
        }

        const roundedStr = rounded.toString().padStart(safeDecimals + 1, '0');
        if (safeDecimals === 0) {
            intPart = roundedStr;
            fracPart = '';
        } else {
            intPart = roundedStr.slice(0, -safeDecimals) || '0';
            fracPart = roundedStr.slice(-safeDecimals);
        }
    }

    const isZero = /^0+$/.test(intPart) && (fracPart === '' || /^0+$/.test(fracPart));
    const groupedInt = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    const sign = negative && !isZero ? '-' : '';

    return safeDecimals > 0 ? `${sign}${groupedInt}.${fracPart}` : `${sign}${groupedInt}`;
}

/**
 * Format a monetary amount with currency symbol (defaults to Nicaraguan Córdoba "C$").
 * Example: formatCurrency('1450.50') => "C$ 1,450.50"
 *          formatCurrency('-25.00')  => "-C$ 25.00"
 */
export function formatCurrency(
    amount: NumericInput,
    symbol = 'C$',
    decimals = 2,
): string {
    const formatted = formatNumber(amount, decimals);
    if (formatted.startsWith('-')) {
        return `-${symbol} ${formatted.slice(1)}`;
    }
    return `${symbol} ${formatted}`;
}

/**
 * Format stock/line quantities cleanly: strips unnecessary trailing decimal zeros
 * while keeping meaningful fractional precision (up to 4 decimals by default).
 * Example: "24.0000" => "24", "1.5000" => "1.5", "0.2500" => "0.25"
 */
export function formatQuantity(qty: NumericInput, maxDecimals = 4): string {
    const formatted = formatNumber(qty, maxDecimals);
    if (!formatted.includes('.')) {
        return formatted;
    }
    return formatted.replace(/\.?0+$/, '');
}

/**
 * Format a percentage value. Example: formatPercent('18.5') => "18.5%"
 */
export function formatPercent(value: NumericInput, decimals = 1): string {
    return `${formatNumber(value, decimals)}%`;
}

function parseDateInput(iso: string | Date | null | undefined): Date | null {
    if (!iso) {
        return null;
    }
    if (iso instanceof Date) {
        return Number.isNaN(iso.getTime()) ? null : iso;
    }
    // Handle date-only strings (YYYY-MM-DD) as local date to avoid UTC off-by-one shifts
    if (/^\d{4}-\d{2}-\d{2}$/.test(iso.trim())) {
        const [year, month, day] = iso.trim().split('-').map(Number);
        if (year && month && day) {
            return new Date(year, month - 1, day);
        }
    }
    const parsed = new Date(iso);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * Format ISO date string into concise commercial date (e.g. "09 dic 2026").
 */
export function formatDate(
    iso: string | Date | null | undefined,
    locale = 'es-NI',
): string {
    const date = parseDateInput(iso);
    if (!date) {
        return '—';
    }
    return new Intl.DateTimeFormat(locale, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(date);
}

/**
 * Format ISO timestamp into concise commercial date & time (e.g. "09 dic 2026, 14:35").
 */
export function formatDateTime(
    iso: string | Date | null | undefined,
    locale = 'es-NI',
): string {
    const date = parseDateInput(iso);
    if (!date) {
        return '—';
    }
    return new Intl.DateTimeFormat(locale, {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(date);
}
