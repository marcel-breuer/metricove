import { describe, expect, it, mock } from 'bun:test';

const calls: { path: string; body: unknown }[] = [];
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string, _method?: string, body?: unknown) => {
		calls.push({ path, body });
		return path.endsWith('/bulk') ? { results: [{ id: 'a', status: 'approved' }] } : { actions: [] };
	}
}));

const { decidable, decideApprovals, summarizeBulk } = await import('./approvals');

describe('approval inbox helpers', () => {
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
