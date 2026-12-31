import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

test('a meter reading is submitted and server errors stay visible in the dialog', async ({ page }) => {
	await mockApi(page);
	await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'test-csrf-token', url: 'http://127.0.0.1:4173' }]);
	const bodies: string[] = [];
	await page.route('**/api/utilities/meters/1/readings', async (route) => {
		bodies.push(route.request().postData() ?? '');
		await (bodies.length === 1
			? route.fulfill({ status: 422, json: { message: 'Rejected by the server.' } })
			: route.fulfill({ status: 201, json: {} }));
	});
	await page.goto('/modules/utilities/1?tab=readings');
	await page.getByRole('button', { name: 'Record', exact: true }).click();
	const dialog = page.getByRole('dialog', { name: 'Add reading' });
	await dialog.getByLabel('Cumulative value').fill('15972');
	await dialog.getByRole('button', { name: 'Add', exact: true }).click();
	await expect(dialog.getByRole('alert')).toHaveText('Rejected by the server.');
	expect(bodies[0]).toMatch(/name="value"\r\n\r\n15972\r\n/);
	await dialog.getByRole('button', { name: 'Add', exact: true }).click();
	await expect(dialog).toBeHidden();
	expect(bodies).toHaveLength(2);
});
