/**
 * Exact BigInt fixed-point decimal arithmetic helpers for Purchase order builder.
 * Mirrors backend App\Support\Money (HALF_UP rounding, zero IEEE-754 float drift).
 */

const SCALE_POW = (scale: number): bigint => 10n ** BigInt(scale);

/**
 * Parse a decimal string into a scaled BigInt at the requested scale.
 * Returns 0n for empty or invalid inputs.
 */
export function parseScaled(input: string | number | null | undefined, scale: number): bigint {
    if (input === null || input === undefined) {
        return 0n;
    }
    const raw = String(input).trim().replace(/,/g, '');
    if (raw === '' || !/^[+-]?\d*(?:\.\d+)?$/.test(raw)) {
        return 0n;
    }

    const negative = raw.startsWith('-');
    const unsigned = raw.replace(/^[+-]/, '');
    const [rawInt = '0', rawFrac = ''] = unsigned.split('.');
    const intDigits = rawInt === '' ? '0' : rawInt;

    let value: bigint;
    if (rawFrac.length <= scale) {
        const padded = rawFrac.padEnd(scale, '0');
        value = BigInt(`${intDigits}${padded}`);
    } else {
        const kept = rawFrac.slice(0, scale);
        const nextDigit = Number(rawFrac[scale] ?? '0');
        value = BigInt(`${intDigits}${kept}`);
        if (nextDigit >= 5) {
            value += 1n;
        }
    }

    return negative && value !== 0n ? -value : value;
}

/**
 * Format a scaled BigInt back into a canonical decimal string (no thousands separators).
 */
export function formatScaled(value: bigint, scale: number): string {
    const negative = value < 0n;
    const abs = negative ? -value : value;
    const digits = abs.toString().padStart(scale + 1, '0');
    const intPart = scale === 0 ? digits : digits.slice(0, -scale);
    const fracPart = scale === 0 ? '' : digits.slice(-scale);

    const sign = negative && abs !== 0n ? '-' : '';
    return scale > 0 ? `${sign}${intPart}.${fracPart}` : `${sign}${intPart}`;
}

/**
 * Divide numerator / denominator with exact HALF_UP rounding.
 */
function divHalfUp(numerator: bigint, denominator: bigint): bigint {
    if (denominator === 0n) {
        return 0n;
    }
    const negative = (numerator < 0n) !== (denominator < 0n);
    const absNum = numerator < 0n ? -numerator : numerator;
    const absDen = denominator < 0n ? -denominator : denominator;

    const quotient = absNum / absDen;
    const remainder = absNum % absDen;
    const rounded = remainder * 2n >= absDen ? quotient + 1n : quotient;

    return negative && rounded !== 0n ? -rounded : rounded;
}

export function decAdd(a: string, b: string, scale = 2): string {
    return formatScaled(parseScaled(a, scale) + parseScaled(b, scale), scale);
}

export function decSub(a: string, b: string, scale = 2): string {
    return formatScaled(parseScaled(a, scale) - parseScaled(b, scale), scale);
}

export function decMul(a: string, b: string, outScale = 2): string {
    const workScale = 6;
    const left = parseScaled(a, workScale);
    const right = parseScaled(b, workScale);
    const product = left * right; // scaled by 10^(2 * workScale)
    const diff = 2 * workScale - outScale;

    if (diff >= 0) {
        return formatScaled(divHalfUp(product, SCALE_POW(diff)), outScale);
    }
    return formatScaled(product * SCALE_POW(-diff), outScale);
}

export function decDiv(a: string, b: string, outScale = 4): string {
    const workScale = 6;
    const left = parseScaled(a, workScale);
    const right = parseScaled(b, workScale);
    if (right === 0n) {
        return formatScaled(0n, outScale);
    }
    const scaledNumerator = left * SCALE_POW(outScale);
    return formatScaled(divHalfUp(scaledNumerator, right), outScale);
}

export function decCompare(a: string, b: string, scale = 4): number {
    const left = parseScaled(a, scale);
    const right = parseScaled(b, scale);
    if (left < right) return -1;
    if (left > right) return 1;
    return 0;
}
