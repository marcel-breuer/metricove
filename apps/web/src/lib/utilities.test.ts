import { describe, expect, it } from 'bun:test';
import { utilityMonthlyOverview, type UtilityMonthlyConsumption } from './utilities';

const month = (value: string, consumption: string | null, projected: string | null = null): UtilityMonthlyConsumption => ({
	month: value,
	consumption,
	projected,
	measured_days: 30,
	days_in_month: 30
});

describe('utilityMonthlyOverview', () => {
	it('uses the projected value for the current month', () => {
		const result = utilityMonthlyOverview([
			month('2026-11', '20.000000'),
			month('2026-12', '10.000000', '12.000000'),
			month('2027-01', null, '22.000000')
		], '2026-12');

		expect(result.month?.month).toBe('2026-12');
		expect(result.value).toBe('12.000000');
		expect(result.projected).toBe(true);
		expect(result.previousMonth?.month).toBe('2026-11');
		expect(result.nextMonthForecast?.projected).toBe('22.000000');
	});

	it('falls back to the latest measured month when the current month is missing', () => {
		const result = utilityMonthlyOverview([
			month('2026-10', '18.000000'),
			month('2026-11', null)
		], '2026-12');

		expect(result.month?.month).toBe('2026-10');
		expect(result.value).toBe('18.000000');
		expect(result.projected).toBe(false);
	});

	it('returns an empty selection when there are no months', () => {
		expect(utilityMonthlyOverview([], '2026-12')).toEqual({
			month: null,
			previousMonth: null,
			value: null,
			projected: false,
			nextMonthForecast: null
		});
	});

	it('keeps the previous month empty when it is absent', () => {
		const result = utilityMonthlyOverview([month('2026-12', '18.000000')], '2026-12');
		expect(result.previousMonth).toBeNull();
	});

	it('does not compare with a partly measured month', () => {
		const partial = { ...month('2026-11', '5.000000'), measured_days: 6 };
		expect(utilityMonthlyOverview([partial, month('2026-12', '18.000000')], '2026-12').previousMonth).toBeNull();
	});
});
