/**
 * Shared parsing and formatting helpers for editable monetary values.
 *
 * Parsing accepts Brazilian currency input (1.234,56), plain decimal input
 * (1234.56), and pasted values with an R$ prefix. Monetary calculations use
 * integer cents and reject precision that the backend cannot store.
 */

type MoneyParts = {
    negative: boolean;
    integer: string;
    fraction: string;
};

const groupedIntegerDigits = (
    value: string,
    groupingSeparator: string | null,
): string | null => {
    if (!value) return '0';

    if (!groupingSeparator || !value.includes(groupingSeparator)) {
        return /^\d+$/.test(value) ? value : null;
    }

    const groups = value.split(groupingSeparator);

    if (
        groups.length < 2 ||
        groups[0].length < 1 ||
        groups[0].length > 3 ||
        !groups.every((group) => /^\d+$/.test(group)) ||
        groups.slice(1).some((group) => group.length !== 3)
    ) {
        return null;
    }

    return groups.join('');
};

const normalizedDigits = (
    value: string | number | null | undefined,
): MoneyParts | null => {
    if (typeof value === 'number') {
        if (!Number.isFinite(value)) return null;
        value = value.toFixed(2);
    }

    if (value === null || value === undefined) return null;

    const raw = value.trim();

    if (!raw || !/\d/.test(raw)) return null;

    // Allow a Brazilian currency prefix and spaces used as visual group separators.
    const cleaned = raw
        .replace(/^R\$\s*/i, '')
        .replace(/\s+/g, '');

    const negative = cleaned.startsWith('-');
    const unsigned = cleaned.replace(/^[+-]/, '');

    if (!/^[\d.,]+$/.test(unsigned) || !/\d/.test(unsigned)) {
        return null;
    }

    const commaCount = (unsigned.match(/,/g) ?? []).length;
    const dotCount = (unsigned.match(/\./g) ?? []).length;

    let integerRaw = unsigned;
    let fraction = '';
    let groupingSeparator: string | null = null;

    if (commaCount > 0 && dotCount > 0) {
        // The last separator is the decimal separator; the other one groups thousands.
        const decimalSeparator = unsigned.lastIndexOf(',') > unsigned.lastIndexOf('.')
            ? ','
            : '.';

        groupingSeparator = decimalSeparator === ',' ? '.' : ',';
        const parts = unsigned.split(decimalSeparator);

        if (parts.length !== 2 || parts[1].length > 2) {
            return null;
        }

        [integerRaw, fraction] = parts;
    } else if (commaCount > 0) {
        if (commaCount === 1) {
            // In Brazilian input, a single comma always means decimal cents.
            [integerRaw, fraction] = unsigned.split(',');

            if (fraction.length > 2) {
                return null;
            }
        } else {
            // Repeated commas are accepted only as valid three-digit grouping.
            groupingSeparator = ',';
        }
    } else if (dotCount > 0) {
        if (dotCount === 1) {
            const [whole, decimal] = unsigned.split('.');

            if (decimal.length <= 2) {
                integerRaw = whole;
                fraction = decimal;
            } else if (decimal.length === 3 && whole.length >= 1 && whole.length <= 3) {
                // A single three-digit group is the Brazilian thousands form, e.g. 1.234.
                groupingSeparator = '.';
            } else {
                return null;
            }
        } else {
            // Repeated dots are accepted only as valid three-digit grouping.
            groupingSeparator = '.';
        }
    }

    const integer = groupedIntegerDigits(integerRaw, groupingSeparator);

    if (integer === null || !/^\d*$/.test(fraction)) {
        return null;
    }

    return {
        negative,
        integer: integer || '0',
        fraction,
    };
};

export const parseMoneyInputToCents = (
    value: string | number | null | undefined,
): number | null => {
    const parts = normalizedDigits(value);

    if (!parts) return null;

    const whole = Number(parts.integer);
    const fraction = Number(parts.fraction.padEnd(2, '0') || '0');
    const cents = whole * 100 + fraction;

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
