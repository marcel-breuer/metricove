type UnitFamily = 'mass' | 'volume';

const UNIT_FACTORS: Record<string, { family: UnitFamily; factor: string }> = {
	g: { family: 'mass', factor: '1' },
	kg: { family: 'mass', factor: '1000' },
	pf: { family: 'mass', factor: '500' },
	dag: { family: 'mass', factor: '10' },
	oz: { family: 'mass', factor: '28.349523125' },
	lb: { family: 'mass', factor: '453.59237' },
	ml: { family: 'volume', factor: '1' },
	cl: { family: 'volume', factor: '10' },
	dl: { family: 'volume', factor: '100' },
	l: { family: 'volume', factor: '1000' },
	tsp: { family: 'volume', factor: '5' },
	tbsp: { family: 'volume', factor: '15' }
};

// Cup and fluid-ounce definitions vary by convention, so they remain in their saved units.

function decimalRatio(value: string): [bigint, bigint] | null {
	if (!/^\d+(?:\.\d+)?$/.test(value)) return null;
	const [whole, fraction = ''] = value.split('.');
	return [BigInt(`${whole}${fraction}`), 10n ** BigInt(fraction.length)];
}

function outputQuantity(numerator: bigint, denominator: bigint, allowRounding: boolean): { quantity: string; rounded: boolean } | null {
	const scaled = numerator * 1000n;
	let thousandths = scaled / denominator;
	const remainder = scaled % denominator;
	if (remainder !== 0n && !allowRounding) return null;
	if (remainder * 2n >= denominator) thousandths++;
	if (thousandths === 0n || thousandths > 99_999_999_999_999n) return null;

	const whole = thousandths / 1000n;
	const fraction = (thousandths % 1000n).toString().padStart(3, '0').replace(/0+$/, '');
	return { quantity: fraction ? `${whole}.${fraction}` : whole.toString(), rounded: remainder !== 0n };
}

export function recipeShoppingUnitOptions(current: string, units: readonly string[]): string[] {
	const currentUnit = current.trim();
	const unit = UNIT_FACTORS[currentUnit];
	if (!unit) return currentUnit ? [currentUnit] : [];
	return [...new Set([currentUnit, ...units.filter((candidate) => UNIT_FACTORS[candidate]?.family === unit.family)])];
}

export function scaleRecipeShoppingQuantity(
	quantity: string,
	fromUnit: string,
	toUnit: string,
	fromServings: number | null,
	toServings: number
): { quantity: string; unit: string; rounded: boolean; supported: boolean } {
	const unchanged = { quantity, unit: fromUnit, rounded: false, supported: false };
	if (fromServings === null || !Number.isInteger(fromServings) || !Number.isInteger(toServings) || fromServings < 1 || toServings < 1 || fromServings > 1000 || toServings > 1000) return unchanged;
	if (quantity === '') return { quantity: '', unit: fromUnit, rounded: false, supported: fromUnit === toUnit };
	if (!fromUnit.trim()) return unchanged;
	if (fromUnit !== toUnit && (!UNIT_FACTORS[fromUnit] || UNIT_FACTORS[fromUnit].family !== UNIT_FACTORS[toUnit]?.family)) return unchanged;
	const amount = decimalRatio(quantity);
	const fromFactor = decimalRatio(UNIT_FACTORS[fromUnit]?.factor ?? '1');
	const toFactor = decimalRatio(UNIT_FACTORS[toUnit]?.factor ?? '1');
	if (!amount || !fromFactor || !toFactor || (!UNIT_FACTORS[fromUnit] && fromUnit !== toUnit)) return unchanged;

	const numerator = amount[0] * fromFactor[0] * BigInt(toServings) * toFactor[1];
	const denominator = amount[1] * fromFactor[1] * BigInt(fromServings) * toFactor[0];
	const result = outputQuantity(numerator, denominator, fromUnit !== toUnit);
	return result
		? { ...result, unit: toUnit, supported: true }
		: unchanged;
}

/** Rounds for reading while cooking. Saved amounts and shopping lists use scaleRecipeShoppingQuantity. */
export function scaleDisplayQuantity(quantity: string, fromServings: number | null, toServings: number): string {
	const amount = Number(quantity);
	if (!fromServings || !Number.isInteger(toServings) || toServings < 1 || toServings > 1000 || !Number.isFinite(amount) || toServings === fromServings) return quantity;
	const scaled = (amount * toServings) / fromServings;
	return String(Number(scaled.toFixed(scaled < 10 ? 2 : 0)) || scaled);
}
