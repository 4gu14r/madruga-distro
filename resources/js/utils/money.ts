/**
 * Shared parsing and formatting helpers for editable monetary values.
 *
 * Inputs are accepted in Brazilian format (1.234,56) and common decimal
 * formats (1234.56). The application submits plain numeric values to Laravel.
 */

export const parseMoneyInput = (
    value: string | number | null | undefined,
): number | null => {
    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : null;
    }

    if (value === null || value === undefined) {
        return null;
    }

    const raw = value.trim();

    if (!raw || !/\d/.test(raw)) {
        return null;
    }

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

        // A single dot followed by one or two digits is treated as a decimal
        // separator. Three-digit groups are treated as thousands separators.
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

    const integerDigits = integerPart.replace(/\D/g, '') || '0';
    const fractionDigits = fractionPart.replace(/\D/g, '');
    const normalized = fractionDigits
        ? `${integerDigits}.${fractionDigits}`
        : integerDigits;
    const amount = Number(normalized);

    if (!Number.isFinite(amount)) {
        return null;
    }

    return negative ? -amount : amount;
};

export const formatMoneyInput = (
    value: string | number | null | undefined,
): string => {
    const amount = parseMoneyInput(value);

    if (amount === null) {
        return '';
    }

    return amount.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
};
