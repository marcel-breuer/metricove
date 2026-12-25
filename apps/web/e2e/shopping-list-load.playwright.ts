import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

const list = (id: number, name: string) => ({ id, name, visibility: 'private', categories: [], item_count: 3, open_item_count: 3, can_edit: true, can_add_items: true });
const item = (id: number, name: string, sort_order: number) => ({ id, name, sort_order, category: null, is_checked: false, can_edit: true, version: 1 });

test('Shopping loads each list once and disables moves at category edges', async ({ page }) => {
	await mockApi(page);
	const requests: string[] = [];
	await page.route('**/api/shopping/**', (route) => {
		const path = new URL(route.request().url()).pathname;
		requests.push(path);
		if (path === '/api/shopping/lists') return route.fulfill({ json: { lists: [list(1, 'Weekly'), list(2, 'Party')] } });
		if (path === '/api/shopping/lists/2') return route.fulfill({ json: { list: list(2, 'Party'), items: [item(4, 'Ice', 0)] } });
		return route.fulfill({ json: { list: list(1, 'Weekly'), items: [item(1, 'Milk', 1), item(2, 'Bread', 0), item(3, 'Eggs', 2)] } });
	});

	await page.goto('/modules/shopping');
	await expect(page.getByRole('button', { name: 'Move Bread up' })).toBeDisabled();
	await expect(page.getByRole('button', { name: 'Move Bread down' })).toBeEnabled();
	await expect(page.getByRole('button', { name: 'Move Milk up' })).toBeEnabled();
	await expect(page.getByRole('button', { name: 'Move Milk down' })).toBeEnabled();
	await expect(page.getByRole('button', { name: 'Move Eggs down' })).toBeDisabled();
	await page.waitForLoadState('networkidle');
	expect(requests).toEqual(['/api/shopping/lists', '/api/shopping/lists/1']);

	requests.length = 0;
	await page.getByRole('button', { name: /^Party/ }).click();
	await expect(page.getByText('Ice', { exact: true })).toBeVisible();
	await page.waitForLoadState('networkidle');
	expect(requests).toEqual(['/api/shopping/lists/2']);
});
