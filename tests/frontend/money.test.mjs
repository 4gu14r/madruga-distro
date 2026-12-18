import test from 'node:test';
import assert from 'node:assert/strict';

import {
    centsToMoneyDecimal,
    formatMoneyInput,
    moneyInputToDecimal,
    parseMoneyInputToCents,
    shouldSelectAllOnKeyboardFocus,
} from '../../resources/js/utils/money.ts';

test('parses Brazilian currency strings into integer cents', () => {
    assert.equal(parseMoneyInputToCents('0,10'), 10);
    assert.equal(parseMoneyInputToCents('0.20'), 20);
    assert.equal(parseMoneyInputToCents('1.234,56'), 123456);
    assert.equal(parseMoneyInputToCents('R$ 1.234,56'), 123456);
});

test('converts exact cents back to canonical decimal strings', () => {
    assert.equal(centsToMoneyDecimal(10 + 20), '0.30');
    assert.equal(moneyInputToDecimal('1.234,56'), '1234.56');
    assert.equal(moneyInputToDecimal('0,10'), '0.10');
});

test('formats decimal inputs without losing their cent precision', () => {
    assert.equal(formatMoneyInput('1.234,56'), '1.234,56');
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
