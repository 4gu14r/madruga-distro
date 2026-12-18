/**
 * Shared parsing and formatting helpers for editable monetary values.
 *
 * Parsing accepts Brazilian format (1.234,56) and common decimal formats
 * (1234.56). Business calculations use integer cents, never JS floats.
 */

const normalizedDigits = (
    value: string | number | null | undefined,
): { negative: boolean; integer: string; fraction: string } | null => {
    if (typeof value === 'number') {
        if (!Number.isFinite(value)) return null;
        value = value.toFixed(2);
    }

    if (value === null || value === undefined) return null;

    const raw = value.trim();

    if (!raw || !/\d/.test(raw)) return null;

    const cleaned = raw.replace(/[^\d.,+-]/g, '');
    const negative = cleaned.startsWith('-');
    const unsigned = cleaned.replace(/[+-]/g, '');
    const lastComma = unsigned.lastIndexOf(',');
    const lastDot = unsigned.lastIndexOf('.');

    let decimalSeparator: ',' | '.' | null = null;

    if (lastComma >= 0 && lastDot >= 0) {
        decimalSeparator = lastComma > lastDot ? ',' : '.';
    } else if (lastComma >= 0) {
        decimalSeparator = ',';
    } else if (lastDot >= 0) {
        const dotCount = (unsigned.match(/\./g) ?? []).length;
        const decimalDigits = unsigned.length - lastDot - 1;

        if (dotCount === 1 && decimalDigits > 0 && decimalDigits <= 2) {
            decimalSeparator = '.';
        }
    }

    const separatorIndex =
        decimalSeparator === null ? -1 : unsigned.lastIndexOf(decimalSeparator);
    const integerPart =
        separatorIndex >= 0 ? unsigned.slice(0, separatorIndex) : unsigned;
    const fractionPart =
        separatorIndex >= 0 ? unsigned.slice(separatorIndex + 1) : '';

    return {
        negative,
        integer: integerPart.replace(/\D/g, '') || '0',
        fraction: fractionPart.replace(/\D/g, ''),
    };
};

export const parseMoneyInputToCents = (
    value: string | number | null | undefined,
): number | null => {
    const parts = normalizedDigits(value);

    if (!parts) return null;

    const firstTwoDigits = parts.fraction.slice(0, 2).padEnd(2, '0');
    let cents = Number(parts.integer) * 100 + Number(firstTwoDigits);

    if (parts.fraction.length > 2 && Number(parts.fraction[2]) >= 5) {
        cents += 1;
    }

    if (!Number.isSafeInteger(cents)) return null;

    return parts.negative ? -cents : cents;
};

export const moneyInputToDecimal = (
    value: string | number | null | undefined,
): string | null => {
    const cents = parseMoneyInputToCents(value);

    return cents === null ? null : centsToMoneyDecimal(cents);
};

export const shouldSelectAllOnKeyboardFocus = (
    pointerInitiatedFocus: boolean,
    readonly: boolean,
    disabled: boolean,
): boolean => !pointerInitiatedFocus && !readonly && !disabled;

export const centsToMoneyDecimal = (cents: number): string => {
    if (!Number.isSafeInteger(cents)) {
        throw new RangeError('Money cents must be a safe integer.');
    }

    const negative = cents < 0;
    const absolute = Math.abs(cents);
    const whole = Math.floor(absolute / 100);
    const fraction = String(absolute % 100).padStart(2, '0');

    return (negative ? '-' : '') + whole + '.' + fraction;
};

export const parseMoneyInput = (
    value: string | number | null | undefined,
): number | null => {
    const cents = parseMoneyInputToCents(value);

    return cents === null ? null : cents / 100;
};

export const formatMoneyInput = (
    value: string | number | null | undefined,
): string => {
    const cents = parseMoneyInputToCents(value);

    if (cents === null) return '';

    return (cents / 100).toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};
