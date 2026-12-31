import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

test('utility overview shows calendar-month consumption and forecast', async ({ page }) => {
	await page.clock.install({ time: new Date('2026-12-15T12:00:00Z') });
	await mockApi(page);
	await page.route('**/api/auth/session', (route) => route.fulfill({ json: {
		user: { id: 1, name: 'Test User', email: 'test@example.com', is_admin: true, language: 'de',
			number_locale: 'de-DE', default_currency: 'EUR', currency_display: 'code', monthly_digest_enabled: false },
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
});
