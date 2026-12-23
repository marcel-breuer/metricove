import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

const user = {
	id: 1, name: 'Test User', email: 'test@example.com', is_admin: true,
	default_currency: 'EUR', currency_display: 'symbol', monthly_digest_enabled: false
};
const list = { id: 1, name: 'Groceries' };
const item = { is_checked: false, can_edit: true, version: 1 };

for (const { preferences, expected } of [
	{ preferences: { language: 'de', number_locale: 'de-DE' }, expected: ['1 Zehe', '0,25 Bund', '1.234,5 g'] },
	{ preferences: { language: 'en', number_locale: 'en-US' }, expected: ['1 Zehe', '0.25 bunch', '1,234.5 g'] }
]) {
	test(`Today shopping quantities follow ${preferences.number_locale}`, async ({ page }) => {
		await mockApi(page);
		await page.route('**/api/auth/session', (route) => route.fulfill({ json: { user: { ...user, ...preferences }, household: {} } }));
		await page.route('**/api/dashboard/today*', (route) => route.fulfill({ json: {
			date: '2026-12-21', first_run: false, onboarding_modules: [],
			cards: { shopping: { lists: [list], active_list: list, items: [
				{ ...item, id: 1, name: 'Garlic', quantity: '1.000', unit: 'Zehe' },
				{ ...item, id: 2, name: 'Parsley', quantity: '0.250', unit: 'bunch' },
				{ ...item, id: 3, name: 'Flour', quantity: '1234.500', unit: 'g' }
			] } }
		} }));
		await page.goto('/');
		const rows = page.locator('section[aria-labelledby="today-shopping-heading"] li');
		await expect(rows).toHaveCount(expected.length);
		for (const [index, text] of expected.entries()) await expect(rows.nth(index)).toContainText(text);
	});
}
