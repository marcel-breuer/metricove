import { describe, expect, it } from 'bun:test';
import { vehicleCostCategoryEntries, type VehicleCostCurrencySummary } from './vehicle-cost-summary';

describe('vehicle cost summary helpers', () => {
	it('returns non-zero categories in the stable display order', () => {
		const currency: VehicleCostCurrencySummary = {
			currency: 'EUR',
			categories: { fuel: '10.00', charging: '0.00', insurance: '12.50', maintenance: '0.00', other: '2.00' },
			total: '24.50',
			monthly_average: '2.04',
			cost_per_km: '0.245000'
		};

		expect(vehicleCostCategoryEntries(currency)).toEqual([
			{ category: 'fuel', amount: '10.00' },
			{ category: 'insurance', amount: '12.50' },
			{ category: 'other', amount: '2.00' }
		]);
	});

	it('keeps exact decimal strings when deciding whether zero categories are omitted', () => {
		const currency: VehicleCostCurrencySummary = {
			currency: 'EUR',
			categories: { fuel: '0.000', charging: '0.01', insurance: '0.00', maintenance: '0', other: '0.00' },
			total: '0.01',
			monthly_average: '0.00',
			cost_per_km: null
		};

		expect(vehicleCostCategoryEntries(currency)).toEqual([{ category: 'charging', amount: '0.01' }]);
	});
});
