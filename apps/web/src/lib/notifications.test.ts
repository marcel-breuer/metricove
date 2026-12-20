import { beforeEach, describe, expect, it, mock } from 'bun:test';
import { get } from 'svelte/store';

type Call = { path: string; method: string | undefined };
const calls: Call[] = [];
let unread = 0;

// api-client imports SvelteKit's $app/navigation, which bun cannot resolve, so the HTTP layer is replaced.
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string, method?: string) => {
		calls.push({ path, method });
		return path.endsWith('/unread-count') ? { unread_count: unread } : {};
	}
}));

const { markAllNotificationsRead, markNotificationRead, refreshUnreadCount, unreadCount } = await import('./notifications');

beforeEach(() => {
	calls.length = 0;
	unread = 0;
	unreadCount.set(0);
});

describe('notification helpers', () => {
	it('updates the unread count from the server', async () => {
		unread = 4;
		await refreshUnreadCount();
		expect(get(unreadCount)).toBe(4);
	});

	it('marks one notification read and refreshes the count', async () => {
		unread = 2;
		await markNotificationRead(9);
		expect(calls).toEqual([
			{ path: '/api/notifications/9/read', method: 'POST' },
			{ path: '/api/notifications/unread-count', method: undefined }
		]);
		expect(get(unreadCount)).toBe(2);
	});

	it('marks all notifications read and refreshes the count', async () => {
		unreadCount.set(5);
		await markAllNotificationsRead();
		expect(calls[0]).toEqual({ path: '/api/notifications/read-all', method: 'POST' });
		expect(get(unreadCount)).toBe(0);
	});
});
