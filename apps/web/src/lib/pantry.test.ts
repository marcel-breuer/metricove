import { describe, expect, it } from 'bun:test';
import { isPantryLowStock, pantryMissingQuantity, pantryStatTone } from './pantry';

describe('pantry summary stats', () => {
	it('uses neutral styling at zero and severity styling only for positive counts', () => {
		expect(pantryStatTone(0, 'warning')).toBe('neutral');
		expect(pantryStatTone(1, 'warning')).toBe('warning');
		expect(pantryStatTone(0, 'danger')).toBe('neutral');
		expect(pantryStatTone(2, 'danger')).toBe('danger');
	});
});

describe('isPantryLowStock', () => {
	it('compares decimal quantities without floating point rounding', () => {
		expect(isPantryLowStock('1.001', '1.002')).toBe(true);
		expect(isPantryLowStock('1.002', '1.002')).toBe(false);
		expect(isPantryLowStock('1.003', '1.002')).toBe(false);
		expect(isPantryLowStock('0.000', null)).toBe(false);
		expect(pantryMissingQuantity('0.750', '1.000')).toBe('0.250');
		expect(pantryMissingQuantity('1.000', '1.000')).toBe(null);
	});
});
