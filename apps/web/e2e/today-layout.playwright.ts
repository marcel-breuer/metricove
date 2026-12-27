import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

test('Today keeps a saved mobile layout and supports keyboard reordering', async ({ page }) => {
	await mockApi(page);
	await page.addInitScript(() => { document.cookie = 'XSRF-TOKEN=test-token; path=/'; });
	await page.setViewportSize({ width: 390, height: 844 });

	await page.route('**/api/dashboard/today*', (route) => route.fulfill({ json: {
		date: '2026-12-21', first_run: false, onboarding_modules: [],
		cards: {
			due: { tasks: [], reminders: [] },
			meals: { slots: [] },
			shopping: { lists: [], active_list: null, items: [] }
		}
	} }));

	let savedLayout = [
		{ key: 'meals', hidden: false, size: 'small' },
		{ key: 'due', hidden: false, size: 'large' },
		{ key: 'shopping', hidden: true, size: 'small' }
	];
	await page.route('**/api/profile/today-layout', async (route) => {
		if (route.request().method() === 'PUT') savedLayout = route.request().postDataJSON().layout;
		await route.fulfill({ json: { layout: savedLayout } });
	});

	await page.goto('/');
	const cardHeadings = page.locator('main section[aria-labelledby^="today-"]:not([aria-labelledby="today-layout-heading"]) h2');
	await expect(cardHeadings).toHaveText(['Meals today', 'Due']);

	await page.getByRole('button', { name: 'Customize Today' }).click();
	await expect(page.getByRole('checkbox', { name: 'Show Shopping' })).not.toBeChecked();
	const moveDueUp = page.getByRole('button', { name: 'Move Due up' });
	await moveDueUp.focus();
	await page.keyboard.press('Enter');
	await expect(page.getByRole('button', { name: 'Move Due down' })).toBeFocused();
	await page.getByRole('button', { name: 'Save changes' }).click();
	await expect(cardHeadings).toHaveText(['Due', 'Meals today']);
	await expect(page.getByRole('heading', { name: 'Shopping', exact: true })).toHaveCount(0);
});

test('Today shows its loading layout and an offline retry state', async ({ page }) => {
	await mockApi(page);
	await page.setViewportSize({ width: 390, height: 844 });

	let releaseDashboard: (() => void) | undefined;
	let firstRequest = true;
	await page.route('**/api/dashboard/today*', async (route) => {
		if (firstRequest) {
			firstRequest = false;
			await new Promise<void>((resolve) => { releaseDashboard = resolve; });
			await route.fulfill({ json: {
				date: '2026-12-21', first_run: false, onboarding_modules: [],
				cards: { due: { tasks: [], reminders: [] } }
			} });
			return;
		}
		await route.abort('internetdisconnected');
	});

	await page.goto('/');
	await expect(page.getByRole('status', { name: 'Gathering your household for today…' })).toBeVisible();
	releaseDashboard?.();
	await expect(page.getByRole('heading', { name: 'Due', exact: true })).toBeVisible();

	await page.reload();
	await expect(page.getByRole('alert')).toContainText('Today could not be loaded. Check your connection and try again.');
	await expect(page.getByRole('button', { name: 'Retry' })).toBeVisible();
});
