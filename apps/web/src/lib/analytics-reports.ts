export type AnalyticsReport = {
	period: { from: string; to: string };
	comparison: { from: string; to: string };
	sections: Record<string, { current: number | string; previous: number | string; delta: number; percent_delta: number | null; current_cost?: number | string; previous_cost?: number | string; current_readings?: number; previous_readings?: number }>;
};

export async function fetchAnalyticsReport(year: number, month: number | null): Promise<AnalyticsReport> {
	const params = new URLSearchParams({ year: String(year) });
	if (month !== null) params.set('month', String(month));
	const { apiRequest } = await import('#lib/api-client');
	return apiRequest<AnalyticsReport>(`/api/analytics/reports?${params}`, 'GET', undefined, 'Analytics could not be loaded.');
}
