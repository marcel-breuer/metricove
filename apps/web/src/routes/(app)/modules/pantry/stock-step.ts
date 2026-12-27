const FINE_UNITS = new Set(['g', 'ml']);

/** Signed, dot-decimal amount for one tap on plus or minus. Never takes more than is in stock. */
export function quickStockDelta(quantity: string, unit: string, direction: 1 | -1): string {
	const stock = Number(quantity);
	const small = direction > 0 ? stock < 100 : stock <= 100;
	const step = FINE_UNITS.has(unit) ? (small ? 10 : 100) : 1;
	if (direction > 0) return String(step);
	return `-${stock < step ? quantity : step}`;
}
