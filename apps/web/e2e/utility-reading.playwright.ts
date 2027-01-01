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
	const value = dialog.getByLabel('Cumulative value');
	await expect(dialog.getByLabel('Reading date')).toBeFocused();
	await value.fill('15972');
	await value.press('Enter');
	await expect(dialog.getByRole('alert')).toHaveText('Rejected by the server.');
	expect(bodies[0]).toMatch(/name="value"\r\n\r\n15972\r\n/);
	await value.press('Enter');
	await expect(dialog).toBeHidden();
	expect(bodies).toHaveLength(2);
});

test('a meter reading is deleted only after confirmation, and failures are shown', async ({ page }) => {
	await mockApi(page);
	await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'test-csrf-token', url: 'http://127.0.0.1:4173' }]);
	let requests = 0;
	await page.route('**/api/utilities/readings/2', async (route) => {
		expect(route.request().method()).toBe('DELETE');
		requests += 1;
		await (requests === 1
			? route.fulfill({ status: 403, json: { message: 'Rejected by the server.' } })
			: route.fulfill({ json: { message: 'Reading deleted.' } }));
	});
	await page.goto('/modules/utilities/1?tab=readings');
	const remove = page.getByRole('listitem').filter({ hasText: 'Monthly reading.' }).getByRole('button', { name: 'Delete', exact: true });
	const dialog = page.getByRole('alertdialog', { name: 'Delete reading?' });

	await remove.click();
	await expect(dialog.getByRole('button', { name: 'Delete', exact: true })).toBeFocused();
	await dialog.getByRole('button', { name: 'Cancel', exact: true }).click();
	await expect(dialog).toBeHidden();
	expect(requests).toBe(0);

	await remove.click();
	await expect(dialog.getByRole('button', { name: 'Delete', exact: true })).toBeFocused();
	await page.keyboard.press('Enter');
	await expect(dialog).toBeHidden();
	await expect(page.getByRole('alert')).toHaveText('Rejected by the server.');

	await remove.click();
	await expect(dialog.getByRole('button', { name: 'Delete', exact: true })).toBeFocused();
	await page.keyboard.press('Enter');
	await expect(page.getByText('Reading deleted. Adjacent consumption has been recalculated.')).toBeVisible();
	expect(requests).toBe(2);
});
