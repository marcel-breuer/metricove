import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

test('The bell shows the unread count before it is opened', async ({ page }) => {
	await mockApi(page);
	await page.route('**/api/notifications/unread-count', (route) => route.fulfill({ json: { unread_count: 4 } }));

	await page.goto('/');
	await expect(page.getByRole('button', { name: 'Notifications, 4 unread' })).toBeVisible();
});
