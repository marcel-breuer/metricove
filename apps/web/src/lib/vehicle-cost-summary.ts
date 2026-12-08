export type VehicleCostCategory = 'fuel' | 'charging' | 'insurance' | 'maintenance' | 'other';

export type VehicleCostCurrencySummary = {
	currency: string;
	categories: Record<VehicleCostCategory, string>;
	total: string;
	monthly_average: string;
	cost_per_km: string | null;
};

export type VehicleCostSummary = {
	vehicle: { id: number; name: string };
	year: number;
	distance: string | null;
	distance_unit: 'km' | 'mi';
	unavailable_reason: 'distance_unknown' | 'zero_distance' | null;
	currencies: VehicleCostCurrencySummary[];
};

export type VehicleCostComparison = { year: number; vehicles: VehicleCostSummary[] };

export const vehicleCostSummaryCategories: VehicleCostCategory[] = ['fuel', 'charging', 'insurance', 'maintenance', 'other'];

export function vehicleCostCategoryEntries(summary: VehicleCostCurrencySummary): Array<{ category: VehicleCostCategory; amount: string }> {
	return vehicleCostSummaryCategories
		.filter((category) => !/^0+(?:\.0+)?$/.test(summary.categories[category]))
		.map((category) => ({ category, amount: summary.categories[category] }));
}
