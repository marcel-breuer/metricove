import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

test('utility overview shows calendar-month consumption and forecast', async ({ page }) => {
	await page.clock.install({ time: new Date('2026-12-15T12:00:00Z') });
	await mockApi(page);
	let language: 'de' | 'en' = 'de';
	await page.route('**/api/auth/session', (route) => route.fulfill({ json: {
		user: { id: 1, name: 'Test User', email: 'test@example.com', is_admin: true, language,
			number_locale: language === 'de' ? 'de-DE' : 'en-US', default_currency: 'EUR', currency_display: 'code', monthly_digest_enabled: false },
		household: { measurement_units: ['g', 'ml'] }
	} }));
	await page.addInitScript(() => { document.cookie = 'XSRF-TOKEN=test-token; path=/'; });
	await page.setViewportSize({ width: 1280, height: 900 });
	await page.goto('/modules/utilities/1');

	await expect(page.getByRole('heading', { name: /24,8 kWh/i })).toBeVisible();
	await expect(page.locator('section[aria-labelledby="monthly-consumption-heading"]').getByText('Dezember 2026').first()).toBeVisible();
	await expect(page.getByText('Enthält eine Prognose für diesen Monat.')).toBeVisible();
	await expect(page.getByText('Prognose für nächsten Monat')).toBeVisible();
	await page.getByRole('button', { name: 'Datentabelle anzeigen' }).click();
	const chartData = page.getByRole('table').filter({ has: page.getByText('Diagrammdaten') });
	await expect(chartData).toContainText('Dezember 2026');
	await expect(chartData).toContainText('24 kWh');
	await expect(chartData).toContainText('24,8 kWh');
	await page.getByRole('button', { name: 'Datentabelle anzeigen' }).click();

	const screenshotDirectory = process.env.UTILITY_MONTHLY_SCREENSHOT_DIR;
	if (!screenshotDirectory) return;
	mkdirSync(screenshotDirectory, { recursive: true });
	for (const locale of ['de', 'en'] as const) {
		language = locale;
		for (const theme of ['light', 'dark'] as const) {
			await page.evaluate(([key, value]) => localStorage.setItem(key, value), ['metricove-theme', theme]);
			await page.reload();
			await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
			for (const width of [1280, 320]) {
				await page.setViewportSize({ width, height: 900 });
				await expect(page.getByRole('heading', { name: locale === 'de' ? /24,8 kWh/i : /24\.8 kWh/i })).toBeVisible();
				const file = `${locale}-${theme}-${width}.png`;
				await page.screenshot({ path: join(screenshotDirectory, file), fullPage: true });
			}
		}
	}
});
