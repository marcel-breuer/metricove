export const MEASUREMENT_UNITS = ['piece', 'g', 'kg', 'ml', 'l', 'bunch', 'tsp', 'tbsp'] as const;

export type MeasurementUnit = (typeof MEASUREMENT_UNITS)[number];

/** Include a stored free-text unit so legacy and custom values remain editable. */
export function measurementUnitOptions(
	current: string | null | undefined,
	units: readonly string[] = MEASUREMENT_UNITS
): string[] {
	return [...new Set([...units, ...(current?.trim() && !units.includes(current.trim()) ? [current.trim()] : [])])];
}

export function isStandardMeasurementUnit(unit: string): unit is MeasurementUnit {
	return (MEASUREMENT_UNITS as readonly string[]).includes(unit);
}

/** Match the shopping API rule: quantity and unit are both set or both blank. */
export function measurementPairError(quantity: string, unit: string): 'quantity' | 'unit' | null {
	const hasQuantity = quantity.trim().length > 0;
	const hasUnit = unit.trim().length > 0;
	if (hasQuantity === hasUnit) return null;
	return hasQuantity ? 'unit' : 'quantity';
}
