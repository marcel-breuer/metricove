import { describe, expect, it } from 'bun:test';
import { canonicalMeasurementUnit, groupedMeasurementUnitOptions, isStandardMeasurementUnit, measurementPairError, measurementUnitOptions, MEASUREMENT_UNITS, unitLabel } from './measurement-units';

describe('measurement units', () => {
	it('provides one shared unit list and keeps stored free-text values selectable', () => {
		expect(MEASUREMENT_UNITS).toEqual(['g', 'kg', 'pf', 'dag', 'ml', 'cl', 'dl', 'l', 'tsp', 'tbsp', 'cup', 'oz', 'fl_oz', 'lb']);
		expect(measurementUnitOptions('piece')).toEqual([...MEASUREMENT_UNITS, 'piece']);
		expect(measurementUnitOptions(' g ', ['g', 'kg'])).toEqual(['g', 'kg']);
		expect(isStandardMeasurementUnit('tbsp')).toBe(true);
		expect(isStandardMeasurementUnit('pcs')).toBe(false);
	});

	it('validates quantity and unit together while allowing both to be empty', () => {
		expect(measurementPairError('', '')).toBeNull();
		expect(measurementPairError('2,5', 'kg')).toBeNull();
		expect(measurementPairError('2', '')).toBe('unit');
		expect(measurementPairError('', 'g')).toBe('quantity');
	});

	it('localizes abbreviations and preserves unknown units', () => {
		expect(unitLabel('tsp', 'en')).toBe('tsp');
		expect(unitLabel('tsp', 'de')).toBe('TL');
		expect(unitLabel('tbsp', 'en')).toBe('tbsp');
		expect(unitLabel('tbsp', 'de')).toBe('EL');
		expect(unitLabel('cup', 'en')).toBe('cup');
		expect(unitLabel('cup', 'de')).toBe('Tasse');
		expect(unitLabel('pf', 'en')).toBe('Pf.');
		expect(unitLabel('pf', 'de')).toBe('Pf.');
		expect(unitLabel('fl_oz', 'en')).toBe('fl oz');
		expect(unitLabel('fl_oz', 'de')).toBe('fl. oz.');
		expect(unitLabel('Prise', 'de')).toBe('Prise');
		expect(unitLabel('piece', 'en')).toBe('pc');
		expect(unitLabel('bunch', 'de')).toBe('Bund');
	});

	it('maps known labels in either language to their stored key', () => {
		expect(canonicalMeasurementUnit('TL')).toBe('tsp');
		expect(canonicalMeasurementUnit('Tasse')).toBe('cup');
		expect(canonicalMeasurementUnit('Pf.')).toBe('pf');
		expect(canonicalMeasurementUnit('FL. OZ.')).toBe('fl_oz');
		expect(canonicalMeasurementUnit('Stk.')).toBeNull();
		expect(canonicalMeasurementUnit('Prise')).toBeNull();
	});

	it('groups configured units by the selected language without hiding any option', () => {
		const units = ['cup', 'g', 'lb', 'cl', 'kg', 'pf', 'oz', 'ml', 'dag', 'fl_oz', 'tsp', 'tbsp', 'l', 'dl', 'Prise'];
		const german = groupedMeasurementUnitOptions(' Bund ', units, 'de');
		const english = groupedMeasurementUnitOptions('piece', units, 'en');

		expect(german).toEqual({
			common: ['g', 'cl', 'kg', 'pf', 'ml', 'dag', 'tsp', 'tbsp', 'l', 'dl'],
			other: ['cup', 'lb', 'oz', 'fl_oz', 'Prise', 'Bund']
		});
		expect(english).toEqual({
			common: ['cup', 'g', 'lb', 'kg', 'oz', 'ml', 'fl_oz', 'tsp', 'tbsp', 'l'],
			other: ['cl', 'pf', 'dag', 'dl', 'Prise', 'piece']
		});
	});

	it('trims and deduplicates current legacy values and keeps empty Other groups empty', () => {
		expect(groupedMeasurementUnitOptions(' Bund ', ['g', 'g', 'kg', 'Bund'], 'de')).toEqual({
			common: ['g', 'kg'],
			other: ['Bund']
		});
		expect(groupedMeasurementUnitOptions('cup', ['g', 'kg'], 'en')).toEqual({ common: ['g', 'kg', 'cup'], other: [] });
		expect(groupedMeasurementUnitOptions(null, ['g', 'kg'], 'en')).toEqual({ common: ['g', 'kg'], other: [] });
	});

	it('partitions every option exactly once', () => {
		for (const language of ['de', 'en'] as const) {
			const options = measurementUnitOptions(' Prise ', ['lb', 'g', 'lb', 'pf', 'kg']);
			const groups = groupedMeasurementUnitOptions(' Prise ', ['lb', 'g', 'lb', 'pf', 'kg'], language);
			expect([...groups.common, ...groups.other].sort()).toEqual([...options].sort());
			expect(new Set([...groups.common, ...groups.other]).size).toBe(options.length);
		}
	});
});
