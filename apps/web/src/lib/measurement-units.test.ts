import { describe, expect, it } from 'bun:test';
import { isStandardMeasurementUnit, measurementPairError, measurementUnitOptions, MEASUREMENT_UNITS } from './measurement-units';

describe('measurement units', () => {
	it('provides one shared unit list and keeps stored free-text values selectable', () => {
		expect(MEASUREMENT_UNITS).toEqual(['piece', 'g', 'kg', 'ml', 'l', 'bunch', 'tsp', 'tbsp']);
		expect(measurementUnitOptions('pcs')).toEqual([...MEASUREMENT_UNITS, 'pcs']);
		expect(measurementUnitOptions(' g ', ['g', 'kg'])).toEqual(['g', 'kg']);
		expect(isStandardMeasurementUnit('tbsp')).toBe(true);
		expect(isStandardMeasurementUnit('pcs')).toBe(false);
	});

	it('validates quantity and unit together while allowing both to be empty', () => {
		expect(measurementPairError('', '')).toBeNull();
		expect(measurementPairError('2,5', 'kg')).toBeNull();
		expect(measurementPairError('2', '')).toBe('unit');
		expect(measurementPairError('', 'piece')).toBe('quantity');
	});
});
