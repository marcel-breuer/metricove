import { formatMeasurement, formatUnitPrice, parseLocalizedDecimal } from './number-format';
import type { VehicleCost } from './vehicles';

export type ChargingCalculationField = 'amount' | 'charging_kwh' | 'charging_unit_price';
export type ChargingCalculationInput = {
	amount: string;
	charging_kwh: string;
	charging_unit_price: string;
	locale: string;
};
export type ChargingCalculation = { field: ChargingCalculationField; value: string };

const TEN = 10n;

function parseScaled(value: string, locale: string, scale: number): bigint | null {
	const canonical = parseLocalizedDecimal(value, locale);
	if (!canonical || !/^\d+(?:\.\d+)?$/.test(canonical)) return null;
	const [whole, fraction = ''] = canonical.split('.');
	if (fraction.length > scale) return null;
	return BigInt(whole) * TEN ** BigInt(scale) + BigInt(fraction.padEnd(scale, '0') || '0');
}

function roundedDivide(numerator: bigint, denominator: bigint): bigint {
	if (denominator <= 0n) throw new RangeError('A positive denominator is required.');
	return (numerator + denominator / 2n) / denominator;
}

function formatScaled(value: bigint, scale: number): string {
	const digits = value.toString().padStart(scale + 1, '0');
	return `${digits.slice(0, -scale)}.${digits.slice(-scale)}`;
}

export function calculateMissingChargingValue(input: ChargingCalculationInput): ChargingCalculation | null {
	const fields: ChargingCalculationField[] = ['amount', 'charging_kwh', 'charging_unit_price'];
	const present = fields.filter((field) => input[field].trim() !== '');
	if (present.length !== 2) return null;
	const missing = fields.find((field) => !present.includes(field));
	if (!missing) return null;
	const amount = parseScaled(input.amount, input.locale, 2);
	const kwh = parseScaled(input.charging_kwh, input.locale, 3);
	const unitPrice = parseScaled(input.charging_unit_price, input.locale, 4);
	if (missing === 'amount' && kwh !== null && kwh > 0n && unitPrice !== null && unitPrice > 0n) {
		return { field: missing, value: formatScaled(roundedDivide(kwh * unitPrice, 100_000n), 2) };
	}
	if (missing === 'charging_kwh' && amount !== null && unitPrice !== null && unitPrice > 0n) {
		return { field: missing, value: formatScaled(roundedDivide(amount * 100_000n, unitPrice), 3) };
	}
	if (missing === 'charging_unit_price' && amount !== null && kwh !== null && kwh > 0n) {
		return { field: missing, value: formatScaled(roundedDivide(amount * 100_000n, kwh), 4) };
	}
	return null;
}

export function calculateChargingTotal(kwh: string, unitPrice: string, locale: string): string | null {
	const energy = parseScaled(kwh, locale, 3);
	const price = parseScaled(unitPrice, locale, 4);
	if (energy === null || energy <= 0n || price === null || price <= 0n) return null;
	return formatScaled(roundedDivide(energy * price, 100_000n), 2);
}

export type ChargingDetailCost = Pick<VehicleCost,
	'currency' | 'charging_kwh' | 'charging_unit_price' | 'charging_charger_type' | 'charging_odometer_value'
	| 'charging_start_soc' | 'charging_end_soc' | 'charging_full_charge' | 'charging_location'>;
export type Translate = (message: string, values?: Record<string, string | number>) => string;

export const CHARGING_DETAIL_SEPARATOR = ' · ';

/** Build the localized detail segments shown for a charging cost, e.g. `28 kWh · EUR 0.40 per kWh · Home`. */
export function chargingCostDetailParts(
	cost: ChargingDetailCost,
	translate: Translate,
	odometerUnit: string,
	locale?: string
): string[] {
	const parts: string[] = [];
	if (cost.charging_kwh) parts.push(`${formatMeasurement(cost.charging_kwh, 'kWh', locale)} ${translate('kWh')}`);
	if (cost.charging_unit_price) parts.push(translate('{price} per kWh', { price: formatUnitPrice(cost.charging_unit_price, cost.currency, locale) }));
	if (cost.charging_charger_type) parts.push(translate(cost.charging_charger_type === 'home' ? 'Home charger' : cost.charging_charger_type.toUpperCase()));
	if (cost.charging_odometer_value) parts.push(`${translate('Odometer')} ${formatMeasurement(cost.charging_odometer_value, odometerUnit, locale)} ${odometerUnit}`);
	if (cost.charging_start_soc !== null || cost.charging_end_soc !== null) parts.push(`${cost.charging_start_soc ?? '—'}% → ${cost.charging_end_soc ?? '—'}%`);
	if (cost.charging_full_charge) parts.push(translate('Full charge'));
	if (cost.charging_location) parts.push(cost.charging_location);
	return parts;
}
