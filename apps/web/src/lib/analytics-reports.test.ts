import { beforeEach, describe, expect, it, mock } from 'bun:test';

const calls: string[] = [];
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string) => {
		calls.push(path);
		return { period: { from: '2026-12-01', to: '2026-12-31' }, comparison: { from: '2026-11-01', to: '2026-11-30' }, sections: {} };
	}
}));

const { fetchAnalyticsReport } = await import('./analytics-reports');

beforeEach(() => calls.splice(0));

describe('analytics report client', () => {
	it('requests a selected month', async () => {
		await fetchAnalyticsReport(2026, 12);
		expect(calls[0]).toBe('/api/analytics/reports?year=2026&month=12');
	});

	it('requests a full year without a month filter', async () => {
		await fetchAnalyticsReport(2026, null);
		expect(calls[0]).toBe('/api/analytics/reports?year=2026');
	});
});
