export type AnalyticsReport = {
	period: { from: string; to: string };
	comparison: { from: string; to: string };
	sections: Record<string, ReportComparison | { readings: ReportComparison; breakdown: ReportBreakdown[] } | { distance_breakdown: ReportBreakdown[]; cost_breakdown: ReportBreakdown[] }>;
};

export type ReportComparison = { current: number | string; previous: number | string; delta: number | string; percent_delta: number | null };
export type ReportBreakdown = ReportComparison & { label: string };

export async function fetchAnalyticsReport(year: number, month: number | null): Promise<AnalyticsReport> {
	const params = new URLSearchParams({ year: String(year) });
	if (month !== null) params.set('month', String(month));
	const { apiRequest } = await import('#lib/api-client');
	return apiRequest<AnalyticsReport>(`/api/analytics/reports?${params}`, 'GET', undefined, 'Analytics could not be loaded.');
}
