import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { mockApi } from './fixtures/api';

const routes = ['/setup', '/login', '/', '/modules/shopping', '/modules/tasks', '/modules/notes', '/reminders', '/settings/automations', '/profile', '/approvals'];

test.beforeEach(async ({ page }) => mockApi(page));

for (const theme of ['light', 'dark']) {
	test.describe(`${theme} theme`, () => {
		test.beforeEach(async ({ page }) => {
			await page.addInitScript((value) => localStorage.setItem('metricove-theme', value), theme);
		});

		for (const path of routes) {
			test(`axe ${path}`, async ({ page }) => {
				await page.goto(path);
				await page.waitForLoadState('networkidle');
				await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
				await expect(page.getByText('Your session is unavailable')).toHaveCount(0);
				await expect(page.getByRole('heading', { level: 1, name: /^(500|404)$/ })).toHaveCount(0);
				const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
				expect(results.violations.filter((violation) => ['serious', 'critical'].includes(violation.impact ?? ''))).toEqual([]);
			});
		}

		test('reflows at 320px without horizontal overflow', async ({ page }) => {
			await page.setViewportSize({ width: 320, height: 800 });
			for (const path of routes) {
				await page.goto(path);
				await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
				await expect(page.getByText('Your session is unavailable')).toHaveCount(0);
				await expect(page.getByRole('heading', { level: 1, name: /^(500|404)$/ })).toHaveCount(0);
				await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
			}
		});

		for (const [label, query] of [['results', 'groceries'], ['empty results', 'zzzz']] as const) {
			test(`axe command palette with ${label}`, async ({ page }) => {
				await page.goto('/');
				await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
				await page.waitForLoadState('networkidle');
				await page.keyboard.press('Control+K');
				const dialog = page.getByRole('dialog');
				await expect(dialog).toBeVisible();
				await dialog.getByRole('combobox').fill(query);
				await expect(dialog.getByRole('combobox')).toBeFocused();
				await expect(dialog.getByText(query === 'zzzz' ? 'No results found' : 'Weekly groceries').first()).toBeVisible();
				const results = await new AxeBuilder({ page }).include('[role="dialog"]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
				expect(results.violations.filter((violation) => ['serious', 'critical'].includes(violation.impact ?? ''))).toEqual([]);
			});
		}

		test('axe open automation dialog', async ({ page }) => {
			await page.goto('/settings/automations');
			await page.getByRole('button', { name: 'New rule' }).click();
			await expect(page.getByRole('dialog')).toBeVisible();
			const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
			expect(results.violations.filter((violation) => ['serious', 'critical'].includes(violation.impact ?? ''))).toEqual([]);
		});
	});
}
