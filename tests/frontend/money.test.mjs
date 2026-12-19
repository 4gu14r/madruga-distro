import test from 'node:test';
import assert from 'node:assert/strict';

import {
    centsToMoneyDecimal,
    formatMoneyInput,
    moneyInputToDecimal,
    parseMoneyInputToCents,
    shouldSelectAllOnKeyboardFocus,
} from '../../resources/js/utils/money.ts';

test('parses Brazilian and common decimal currency inputs into integer cents', () => {
    assert.equal(parseMoneyInputToCents('12'), 1200);
    assert.equal(parseMoneyInputToCents('12,5'), 1250);
    assert.equal(parseMoneyInputToCents('12,50'), 1250);
    assert.equal(parseMoneyInputToCents('0,10'), 10);
    assert.equal(parseMoneyInputToCents('0.20'), 20);
    assert.equal(parseMoneyInputToCents('1.234,56'), 123456);
    assert.equal(parseMoneyInputToCents('1234.56'), 123456);
    assert.equal(parseMoneyInputToCents('1,234.56'), 123456);
    assert.equal(parseMoneyInputToCents('R$ 1.234,56'), 123456);
    assert.equal(parseMoneyInputToCents('1 234,56'), 123456);
});

test('interprets Brazilian thousands separators without changing the amount', () => {
    assert.equal(parseMoneyInputToCents('1.234'), 123400);
    assert.equal(parseMoneyInputToCents('1.234.567'), 123456700);
    assert.equal(parseMoneyInputToCents('1.234.567,89'), 123456789);
});

test('rejects malformed values and precision beyond two decimal places', () => {
    for (const value of [
        '12,345',
        '1.234,567',
        '12.3456',
        '12abc,34',
        '1,23,45',
        '1.23.45',
        'R$',
    ]) {
        assert.equal(parseMoneyInputToCents(value), null, 'Expected invalid value to be rejected: ' + String(value));
    }

    assert.equal(moneyInputToDecimal('12,345'), null);
    assert.equal(formatMoneyInput('12,345'), '');
});

test('converts exact cents back to canonical decimal strings', () => {
    assert.equal(centsToMoneyDecimal(10 + 20), '0.30');
    assert.equal(moneyInputToDecimal('1.234,56'), '1234.56');
    assert.equal(moneyInputToDecimal('0,10'), '0.10');
    assert.equal(moneyInputToDecimal('12,5'), '12.50');
});

test('formats decimal inputs using Brazilian separators without losing cent precision', () => {
    assert.equal(formatMoneyInput('1.234,56'), '1.234,56');
    assert.equal(formatMoneyInput('1234.56'), '1.234,56');
    assert.equal(formatMoneyInput('0.10'), '0,10');
});

test('selects all text when focus comes from the keyboard', () => {
    assert.equal(shouldSelectAllOnKeyboardFocus(false, false, false), true);
});

test('does not force select-all after pointer focus or for readonly/disabled fields', () => {
    assert.equal(shouldSelectAllOnKeyboardFocus(true, false, false), false);
    assert.equal(shouldSelectAllOnKeyboardFocus(false, true, false), false);
    assert.equal(shouldSelectAllOnKeyboardFocus(false, false, true), false);
});

test('formats integer cents through canonical decimal values without shifting the amount', () => {
    assert.equal(formatMoneyInput(centsToMoneyDecimal(1250)), '12,50');
    assert.equal(formatMoneyInput(centsToMoneyDecimal(123456)), '1.234,56');
});
