import { beforeEach, describe, expect, it, mock } from 'bun:test';

const calls: { path: string; method?: string; body?: object }[] = [];
let results: { type: string; title: string; url: string }[] = [];
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string, method?: string, body?: object) => {
		calls.push({ path, method, body });
		return { results };
	}
}));

const { recentSearchRecords, rememberSearchRecord } = await import('./search');

beforeEach(() => {
	calls.length = 0;
	results = [{ type: 'notes', title: 'Weekend plan', url: '/modules/notes/4' }];
});

describe('global search helpers', () => {
	it('loads recent visible records from the server', async () => {
		expect(await recentSearchRecords()).toEqual(results);
		expect(calls).toEqual([{ path: '/api/search/recent', method: undefined, body: undefined }]);
	});

	it('records an opened result with its module and route', async () => {
		await rememberSearchRecord(results[0]!);
		expect(calls[0]).toEqual({ path: '/api/search/recent', method: 'POST', body: { module: 'notes', title: 'Weekend plan', url: '/modules/notes/4' } });
	});
});
