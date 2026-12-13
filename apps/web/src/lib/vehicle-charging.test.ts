import { describe, expect, it } from 'bun:test';
import { formatCurrency } from './number-format';
import { CHARGING_DETAIL_SEPARATOR, calculateChargingTotal, calculateMissingChargingValue, chargingCostDetailParts, type ChargingDetailCost } from './vehicle-charging';

describe('vehicle charging calculations', () => {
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

describe('charging cost detail line', () => {
	const identity = (message: string, values?: Record<string, string | number>) =>
		values ? message.replace(/\{([^}]+)\}/g, (_, key: string) => String(values[key])) : message;
	const cost: ChargingDetailCost = {
		currency: 'EUR', charging_kwh: '28.000', charging_unit_price: '0.4000', charging_charger_type: 'home',
		charging_odometer_value: '10900', charging_start_soc: null, charging_end_soc: null, charging_full_charge: true, charging_location: null
	};

	it('joins segments with spaced separators and labels the unit price', () => {
		const line = chargingCostDetailParts(cost, identity, 'km', 'en-US').join(CHARGING_DETAIL_SEPARATOR);
		expect(line).toBe(`28 kWh · ${formatCurrency('0.4000', 'EUR', 'en-US')} per kWh · Home charger · Odometer 10,900 km · Full charge`);
		expect(line).not.toContain('/Price per kWh');
		expect(line).not.toMatch(/\S·/);
	});

	it('omits missing values without leading or doubled separators', () => {
		const line = chargingCostDetailParts({ ...cost, charging_kwh: null, charging_charger_type: null, charging_odometer_value: null, charging_full_charge: false, charging_start_soc: 20, charging_location: 'Garage' }, identity, 'km', 'en-US')
			.join(CHARGING_DETAIL_SEPARATOR);
		expect(line).toBe(`${formatCurrency('0.4000', 'EUR', 'en-US')} per kWh · 20% → —% · Garage`);
		expect(chargingCostDetailParts({ ...cost, charging_kwh: null, charging_unit_price: null, charging_charger_type: null, charging_odometer_value: null, charging_full_charge: false }, identity, 'km')).toEqual([]);
	});
});
