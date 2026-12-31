export type UtilityMeterType = 'electricity' | 'gas' | 'water';
export type UtilityVisibility = 'private' | 'household';

export type UtilityMeter = {
	id: number;
	name: string;
	meter_type: UtilityMeterType;
	meter_label: string;
	unit: string;
	description: string | null;
	visibility: UtilityVisibility;
	alert_threshold: string | null;
	created_at: string;
	updated_at: string;
};

export type UtilityReading = {
	id: number;
	reading_date: string;
	value: string;
	unit: string;
	note: string | null;
	photo_url: string | null;
	consumption_since_previous: string | null;
	days_since_previous: number | null;
	alert: boolean;
	revision_count: number;
	can_edit: boolean;
	created_at: string;
	updated_at: string;
};

export type UtilityReadingRevision = {
	id: number;
	old_reading_date: string;
	new_reading_date: string;
	old_value: string;
	new_value: string;
	old_note: string | null;
	new_note: string | null;
	reason: string | null;
	changed_at: string;
};

export type UtilityMonthlyConsumption = {
	month: string;
	consumption: string | null;
	projected: string | null;
	measured_days: number;
	days_in_month: number;
};

export type UtilityMonthlySummary = {
	months: UtilityMonthlyConsumption[];
	average_daily: string | null;
	average_monthly: string | null;
};

export type UtilityMonthlyOverview = {
	month: UtilityMonthlyConsumption | null;
	previousMonth: UtilityMonthlyConsumption | null;
	value: string | null;
	projected: boolean;
	nextMonthForecast: UtilityMonthlyConsumption | null;
};

/** Selects the month shown in the meter overview and its adjacent comparisons. */
export function utilityMonthlyOverview(months: readonly UtilityMonthlyConsumption[], currentMonth: string): UtilityMonthlyOverview {
	const current = months.find((month) => month.month === currentMonth);
	const month = current ?? [...months].reverse().find((item) => item.consumption !== null) ?? null;
	const previousKey = month ? previousCalendarMonth(month.month) : null;
	const nextKey = nextCalendarMonth(currentMonth);
	const value = month?.projected ?? month?.consumption ?? null;
	return {
		month,
		// A month that was only partly measured would make the comparison misleading.
		previousMonth: months.find((item) => item.month === previousKey && (item.projected !== null || item.measured_days === item.days_in_month)) ?? null,
		value,
		projected: month?.projected !== null && month?.projected !== undefined,
		nextMonthForecast: months.find((item) => item.month === nextKey && item.projected !== null) ?? null
	};
}

function previousCalendarMonth(month: string): string | null {
	const match = /^(\d{4})-(\d{2})$/.exec(month);
	if (!match) return null;
	const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 2, 1));
	return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
}

function nextCalendarMonth(month: string): string | null {
	const match = /^(\d{4})-(\d{2})$/.exec(month);
	if (!match) return null;
	const date = new Date(Date.UTC(Number(match[1]), Number(match[2]), 1));
	return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
}

export type UtilitiesResponse = {
	message?: string;
	meter?: UtilityMeter;
	meters?: UtilityMeter[];
	readings?: UtilityReading[];
	revisions?: UtilityReadingRevision[];
	monthly?: UtilityMonthlySummary;
	errors?: Record<string, string[]>;
};

export const utilityMeterTypes: Array<{ value: UtilityMeterType; label: string; unit: string }> = [
	{ value: 'electricity', label: 'Electricity', unit: 'kWh' },
	{ value: 'gas', label: 'Gas', unit: 'm³' },
	{ value: 'water', label: 'Water', unit: 'm³' }
];
