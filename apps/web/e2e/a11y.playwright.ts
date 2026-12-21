import { expect, test, type Page } from '@playwright/test';
import { assertAccessibilityTree, assertAxe, assertPageRendered, assertReflow } from './accessibility';
import { detailCases } from './detail-cases';
import { mockApi } from './fixtures/api';

const routes = ['/', '/modules/tasks', '/modules/notes', '/reminders', '/settings/automations', '/profile', '/approvals'];

test.beforeEach(async ({ page }) => mockApi(page));

async function openPage(page: Page, path: string, title?: string): Promise<void> {
	if (path === '/login' || path === '/setup') {
		await page.route('**/api/auth/session', (route) =>
			route.fulfill({ status: 401, json: { message: 'Unauthenticated.' } })
		);
	}
	if (path === '/setup') {
		await page.route('**/api/setup/status', (route) => route.fulfill({ json: { setup_required: true } }));
	}
	await page.goto(path);
	await assertPageRendered(page, title);
	if (path === '/setup') await expect(page.getByRole('heading', { name: 'Create your administrator account' })).toBeVisible();
	if (path === '/login') await expect(page.getByRole('textbox', { name: 'Email address' })).toBeVisible();
}

for (const theme of ['light', 'dark']) {
	test.describe(`${theme} theme`, () => {
		test.beforeEach(async ({ page }) => {
			await page.addInitScript((value) => localStorage.setItem('metricove-theme', value), theme);
		});

		for (const { path, title, verify } of [
			{ path: '/setup', title: 'Set up your household.', verify: undefined },
			{ path: '/login', title: 'Sign in', verify: undefined },
			...routes.map((path) => ({ path, title: undefined, verify: undefined })),
			...detailCases
		]) {
			test(`axe and page structure ${path}`, async ({ page }) => {
				await openPage(page, path, title);
				if (verify) {
					await verify(page.getByRole('main'));
					await assertAccessibilityTree(page);
				}
				await assertAxe(page);
			});

			test(`zoom, text resize and reflow ${path}`, async ({ page }) => {
				await page.setViewportSize({ width: 1280, height: 720 });
				await openPage(page, path, title);
				await verify?.(page.getByRole('main'));

				await test.step('200% text resize', async () => {
					await page.evaluate(() => document.documentElement.style.setProperty('font-size', '200%'));
					await assertReflow(page);
					await page.evaluate(() => document.documentElement.style.removeProperty('font-size'));
				});

				for (const [zoom, viewport] of [
					['200%', { width: 640, height: 360 }],
					['400%', { width: 320, height: 256 }]
				] as const) {
					await test.step(`${zoom} zoom layout (${viewport.width} × ${viewport.height} CSS px)`, async () => {
						await page.setViewportSize(viewport);
						await assertReflow(page);
					});
				}
			});
		}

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
				await assertAxe(page, '[role="dialog"]');
			});
		}

		test('axe open automation dialog', async ({ page }) => {
			await page.goto('/settings/automations');
			await page.getByRole('button', { name: 'New rule' }).click();
			await expect(page.getByRole('dialog')).toBeVisible();
			await assertAxe(page);
		});
	});
}
