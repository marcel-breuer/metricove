import { beforeEach, describe, expect, it, mock } from 'bun:test';

const requests: { path: string; method?: string; body?: unknown }[] = [];

// api-client imports SvelteKit's $app/navigation, which bun cannot resolve, so the HTTP layer is replaced.
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string, method?: string, body?: unknown) => {
		requests.push({ path, method, body });
		return {};
	}
}));

const { getMcpActivity, saveMcpActivityRetention } = await import('./mcp-activity');

beforeEach(() => {
	requests.length = 0;
});

describe('MCP activity client', () => {
	it('sends only the filters that are set', async () => {
		await getMcpActivity({ token: 4, module: '', type: 'write', page: 2 });
		expect(requests[0].path).toBe('/api/profile/mcp/activity?token=4&type=write&page=2');
	});

	it('requests the first page without filters', async () => {
		await getMcpActivity({});
		expect(requests[0].path).toBe('/api/profile/mcp/activity?');
	});

	it('patches the retention period', async () => {
		await saveMcpActivityRetention(30);
		expect(requests[0]).toEqual({ path: '/api/admin/settings/mcp-activity-retention', method: 'PATCH', body: { retention_days: 30 } });
	});
});
