export const MEASUREMENT_UNITS = ['g', 'kg', 'pf', 'dag', 'ml', 'cl', 'dl', 'l', 'tsp', 'tbsp', 'cup', 'oz', 'fl_oz', 'lb'] as const;

export type MeasurementUnit = (typeof MEASUREMENT_UNITS)[number];
export type UnitLanguage = 'en' | 'de';

const labels: Record<UnitLanguage, Record<string, string>> = {
	en: { pf: 'Pf.', tsp: 'tsp', tbsp: 'tbsp', cup: 'cup', fl_oz: 'fl oz', piece: 'pc', bunch: 'bunch' },
	de: { pf: 'Pf.', tsp: 'TL', tbsp: 'EL', cup: 'Tasse', fl_oz: 'fl. oz.', piece: 'Stk.', bunch: 'Bund' }
};

export function unitLabel(unit: string, language: UnitLanguage): string {
	return labels[language][unit] ?? unit;
}

export function canonicalMeasurementUnit(value: string): string | null {
	const normalized = value.trim().toLocaleLowerCase();
	for (const key of MEASUREMENT_UNITS) {
		if (normalized === key.toLocaleLowerCase() || Object.values(labels).some((languageLabels) => languageLabels[key]?.toLocaleLowerCase() === normalized)) return key;
	}
	return null;
}

/** Include a stored free-text unit so legacy and custom values remain editable. */
export function measurementUnitOptions(
	current: string | null | undefined,
	units: readonly string[] = MEASUREMENT_UNITS
): string[] {
	return [...new Set([...units, ...(current?.trim() && !units.includes(current.trim()) ? [current.trim()] : [])])];
}

export function groupedMeasurementUnitOptions(
	current: string | null | undefined,
	units: readonly string[],
	language: UnitLanguage
): { common: string[]; other: string[] } {
	const preferred = new Set([
		'g', 'kg', 'ml', 'l', 'tsp', 'tbsp',
		...(language === 'de' ? ['pf', 'dag', 'cl', 'dl'] : ['cup', 'oz', 'fl_oz', 'lb'])
	]);
	const options = measurementUnitOptions(current, units);
	return {
		common: options.filter((unit) => preferred.has(unit)),
		other: options.filter((unit) => !preferred.has(unit))
	};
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
