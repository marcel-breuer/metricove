export type UtilityTariff = {
	id: number;
	valid_from: string;
	unit_price: string;
	base_fee_monthly: string | null;
	advance_payment_monthly: string | null;
	note: string | null;
	version: number;
};

export type UtilityCostSummary = {
	currency: string;
	consumption: string | null;
	cost: string | null;
	base_fees: string | null;
	forecast_yearly: string | null;
	advance_payment: string | null;
	advance_status: 'under' | 'over' | 'ok' | null;
	advance_difference: string | null;
	cost_unavailable_reason: string | null;
	forecast_unavailable_reason: string | null;
	advance_unavailable_reason: string | null;
	unavailable_reason: string | null;
};

function cents(value: string): string {
	const [whole, fraction = ''] = value.split('.');
	return (whole + fraction.padEnd(2, '0')).replace(/^0+(?=\d)/, '');
}

export function utilityAdvanceStatus(cost: string | null, advance: string | null): UtilityCostSummary['advance_status'] {
	if (cost === null || advance === null) return null;
	const left = cents(cost);
	const right = cents(advance);
	const comparison = left.length === right.length ? left.localeCompare(right) : left.length - right.length;
	return comparison > 0 ? 'under' : comparison < 0 ? 'over' : 'ok';
}
