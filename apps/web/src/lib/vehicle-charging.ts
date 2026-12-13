import { parseLocalizedDecimal } from './number-format';

export type ChargingCalculationField = 'amount' | 'charging_kwh' | 'charging_unit_price';
export type ChargingCalculationInput = {
	amount: string;
	charging_kwh: string;
	charging_unit_price: string;
	locale: string;
};
export type ChargingCalculation = { field: ChargingCalculationField; value: string };

export function joinDetailParts(parts: (string | false | null | undefined)[]): string {
	return parts.filter((part): part is string => Boolean(part)).join(' · ');
}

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
