import { describe, expect, it } from 'bun:test';
import { calculateChargingTotal, calculateMissingChargingValue, joinDetailParts } from './vehicle-charging';

describe('vehicle charging calculations', () => {
	it('joins present detail parts with spaced separators', () => {
		expect(joinDetailParts(['28 kWh', false, null, 'EUR 0.40 per kWh', undefined, 'Home']))
			.toBe('28 kWh · EUR 0.40 per kWh · Home');
		expect(joinDetailParts([false, null, undefined])).toBe('');
	});

	it('derives total, energy and unit price at persisted precision', () => {
		expect(calculateMissingChargingValue({ amount: '', charging_kwh: '12,5', charging_unit_price: '0,32', locale: 'de-DE' }))
			.toEqual({ field: 'amount', value: '4.00' });
		expect(calculateMissingChargingValue({ amount: '4.00', charging_kwh: '', charging_unit_price: '0.32', locale: 'en-US' }))
			.toEqual({ field: 'charging_kwh', value: '12.500' });
		expect(calculateMissingChargingValue({ amount: '4.00', charging_kwh: '12.5', charging_unit_price: '', locale: 'en-US' }))
			.toEqual({ field: 'charging_unit_price', value: '0.3200' });
	});

	it('rejects incomplete or invalid calculations and rounds totals', () => {
		expect(calculateMissingChargingValue({ amount: '', charging_kwh: '12.5001', charging_unit_price: '0.32', locale: 'en-US' })).toBeNull();
		expect(calculateMissingChargingValue({ amount: '', charging_kwh: '0', charging_unit_price: '0.32', locale: 'en-US' })).toBeNull();
		expect(calculateChargingTotal('1', '0.005', 'en-US')).toBe('0.01');
	});
});
