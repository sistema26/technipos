/**
 * Exact BigInt-scaled decimal arithmetic for TechNiPos POS & Sales frontend.
 * Prevents IEEE-754 floating-point drift on Córdobas (C$) and 4-decimal stock quantities.
 */

const SCALE_4 = 10_000n;
const SCALE_2 = 100n;

function parseToScaled(value: string | number | null | undefined, scaleDigits: number): bigint {
    if (value === null || value === undefined) {
        return 0n;
    }

    const raw = (typeof value === 'number' ? value.toString() : value).trim().replace(/,/g, '');
    if (raw === '' || !/^[+-]?\d*(?:\.\d+)?$/.test(raw)) {
        return 0n;
    }

    const negative = raw.startsWith('-');
    const unsigned = raw.replace(/^[+-]/, '');
    const [intRaw = '0', fracRaw = ''] = unsigned.split('.');

    const paddedFrac = fracRaw.padEnd(scaleDigits + 1, '0');
    const keptFrac = paddedFrac.slice(0, scaleDigits);
    const roundDigit = Number(paddedFrac[scaleDigits] ?? '0');

    let scaled = BigInt(`${intRaw || '0'}${keptFrac}`);
    if (roundDigit >= 5) {
        scaled += 1n;
    }

    return negative ? -scaled : scaled;
}

function formatFromScaled(value: bigint, scaleDigits: number): string {
    const negative = value < 0n;
    const abs = negative ? -value : value;
    const digits = abs.toString().padStart(scaleDigits + 1, '0');
    const intPart = digits.slice(0, -scaleDigits) || '0';
    const fracPart = digits.slice(-scaleDigits);
    const isZero = abs === 0n;

    return `${negative && !isZero ? '-' : ''}${intPart}.${fracPart}`;
}

function divHalfUp(numerator: bigint, denominator: bigint): bigint {
    if (denominator === 0n) {
        return 0n;
    }
    const negative = (numerator < 0n) !== (denominator < 0n);
    const num = numerator < 0n ? -numerator : numerator;
    const den = denominator < 0n ? -denominator : denominator;

    const quotient = num / den;
    const remainder = num % den;
    const rounded = remainder * 2n >= den ? quotient + 1n : quotient;

    return negative && rounded !== 0n ? -rounded : rounded;
}

export function decNormalize(value: string | number | null | undefined, decimals: 2 | 4 = 2): string {
    return formatFromScaled(parseToScaled(value, decimals), decimals);
}

export function decAdd(a: string | number, b: string | number, decimals: 2 | 4 = 2): string {
    return formatFromScaled(parseToScaled(a, decimals) + parseToScaled(b, decimals), decimals);
}

export function decSub(a: string | number, b: string | number, decimals: 2 | 4 = 2): string {
    return formatFromScaled(parseToScaled(a, decimals) - parseToScaled(b, decimals), decimals);
}

export function decMul(a: string | number, b: string | number, decimals: 2 | 4 = 2): string {
    const left = parseToScaled(a, 4);
    const right = parseToScaled(b, 4);
    const product = left * right; // scaled by 10^8

    if (decimals === 4) {
        return formatFromScaled(divHalfUp(product, SCALE_4), 4);
    }

    // 10^8 -> 10^2 requires dividing by 10^6
    return formatFromScaled(divHalfUp(product, SCALE_4 * SCALE_2), 2);
}

export function decDiv(a: string | number, b: string | number, decimals: 2 | 4 = 2): string {
    const left = parseToScaled(a, 4);
    const right = parseToScaled(b, 4);
    if (right === 0n) {
        return decimals === 4 ? '0.0000' : '0.00';
    }
    const factor = decimals === 4 ? SCALE_4 : SCALE_2;
    return formatFromScaled(divHalfUp(left * factor, right), decimals);
}

export function decPercent(amount: string | number, ratePercent: string | number): string {
    const amt = parseToScaled(amount, 4);
    const rate = parseToScaled(ratePercent, 4);
    // (amt * rate) / 100, scaled from 10^8 to 10^2 -> divide by 10^8
    const scaled = divHalfUp(amt * rate, SCALE_4 * SCALE_4);
    return formatFromScaled(scaled, 2);
}

export function decCompare(a: string | number, b: string | number, decimals: 2 | 4 = 4): -1 | 0 | 1 {
    const left = parseToScaled(a, decimals);
    const right = parseToScaled(b, decimals);
    if (left < right) return -1;
    if (left > right) return 1;
    return 0;
}

export function decMax(a: string | number, b: string | number, decimals: 2 | 4 = 2): string {
    return decCompare(a, b, decimals) >= 0 ? decNormalize(a, decimals) : decNormalize(b, decimals);
}

export function decConvertToUsd(
    amountNio: string | number,
    exchangeRate: string | number | null | undefined,
): string | null {
    const rate = parseToScaled(exchangeRate, 4);
    if (rate <= 0n) {
        return null;
    }
    return decDiv(amountNio, exchangeRate ?? '1', 2);
}
