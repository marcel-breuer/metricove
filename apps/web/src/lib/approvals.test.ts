import { describe, expect, it, mock } from 'bun:test';
import { setNumberFormatPreferences } from './number-format';

const calls: { path: string; body: unknown }[] = [];
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string, _method?: string, body?: unknown) => {
		calls.push({ path, body });
		return path.endsWith('/bulk') ? { results: [{ id: 'a', status: 'approved' }] } : { actions: [] };
	}
}));

const { approvalDetailText, decidable, decideApprovals, summarizeBulk } = await import('./approvals');

describe('approval inbox helpers', () => {
	it('localizes numeric fields but leaves ids, model years and text unchanged', () => {
		setNumberFormatPreferences('de-DE', 'code');
		try {
			expect(approvalDetailText('quantity', '1.000')).toBe('1');
			expect(approvalDetailText('odometer_value', 12000.5)).toBe('12.000,5');
			expect(approvalDetailText('model_year', 2020)).toBe('2020');
			expect(approvalDetailText('vehicle_id', 1234)).toBe('1234');
			expect(approvalDetailText('title', '1.000')).toBe('1.000');
		} finally {
			setNumberFormatPreferences('en-US', 'code');
		}
	});

	it('only offers pending previews for a decision', () => {
		const actions = [
			{ id: '1', state: 'pending' },
			{ id: '2', state: 'approved' }
		] as never;
		expect(decidable(actions).map((action) => action.id)).toEqual(['1']);
	});

	it('counts successes and keeps failures for display', () => {
		const summary = summarizeBulk([
			{ id: 'a', status: 'approved' },
			{ id: 'b', status: 'rejected' },
			{ id: 'c', status: 'unavailable' },
			{ id: 'd', status: 'not_found' }
		]);
		expect(summary.done).toBe(2);
		expect(summary.failed.map((result) => result.id)).toEqual(['c', 'd']);
	});

	it('sends one bulk request with the chosen decision', async () => {
		const results = await decideApprovals(['a'], 'approve');
		expect(results).toEqual([{ id: 'a', status: 'approved' }]);
		expect(calls[0]).toEqual({ path: '/api/profile/mcp/actions/bulk', body: { decision: 'approve', preview_ids: ['a'] } });
	});
});
