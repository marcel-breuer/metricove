import type { Page } from '@playwright/test';

export async function mockApi(page: Page): Promise<void> {
	await page.route('**/api/**', async (route) => {
		const url = new URL(route.request().url());
		if (url.pathname.endsWith('/setup/status')) {
			await route.fulfill({ json: { setup_required: false } });
			return;
		}
		if (url.pathname.endsWith('/auth/me')) {
			await route.fulfill({ json: { id: 1, name: 'Test User', email: 'test@example.com', is_admin: true, modules: [] } });
			return;
		}
		await route.fulfill({ json: { data: [], items: [], results: [], pagination: { current_page: 1, last_page: 1, total: 0 } } });
	});
}
