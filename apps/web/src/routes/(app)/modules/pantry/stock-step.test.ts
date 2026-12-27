import { expect, test } from 'bun:test';
import { quickStockDelta } from './stock-step';

test('one tap changes stock by a useful amount for the unit', () => {
	expect(quickStockDelta('750', 'g', 1)).toBe('100');
	expect(quickStockDelta('750', 'g', -1)).toBe('-100');
	expect(quickStockDelta('100', 'ml', -1)).toBe('-10');
	expect(quickStockDelta('40', 'g', 1)).toBe('10');
	expect(quickStockDelta('8', 'pcs', -1)).toBe('-1');
});

test('one tap never takes more than is in stock', () => {
	expect(quickStockDelta('0.500', 'kg', -1)).toBe('-0.500');
	expect(quickStockDelta('4', 'g', -1)).toBe('-4');
});
