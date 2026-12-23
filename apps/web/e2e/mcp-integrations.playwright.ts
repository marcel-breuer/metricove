import { expect, test } from '@playwright/test';
import { assertAxe, assertReflow } from './accessibility';
import { mockApi } from './fixtures/api';

test('MCP integrations permissions and token creation work accessibly at mobile width', async ({ page }) => {
	await mockApi(page);
	await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'test-csrf-token', url: 'http://127.0.0.1:4173' }]);
	const requests: { method: string; url: string; body: Record<string, unknown> }[] = [];
	page.on('request', (request) => {
		if (['POST', 'PATCH'].includes(request.method()) && request.url().includes('/api/profile/mcp')) requests.push({ method: request.method(), url: request.url(), body: request.postDataJSON() });
	});
	await page.setViewportSize({ width: 1280, height: 900 });
	const response = await page.goto('/profile?tab=integrations');
	if (response && response.status() >= 500) throw new Error(`Profile returned ${response.status()}: ${(await response.text()).slice(0, 1000)}`);
	await expect(page.getByRole('heading', { name: 'Module access and approvals' })).toBeVisible();
	await assertAxe(page);
	await page.setViewportSize({ width: 320, height: 720 });
	await assertReflow(page);

	await page.getByRole('button', { name: 'Create token', exact: true }).click();
	const dialog = page.getByRole('dialog');
	await expect(dialog).toBeVisible();
	await assertAxe(page, '[role="dialog"]');
	await assertReflow(page);
	await dialog.getByRole('textbox', { name: 'Token name' }).fill('Kitchen phone');
	await dialog.getByRole('checkbox', { name: 'Recipes: Edit' }).check();
	await expect(dialog.getByRole('checkbox', { name: 'Always require my approval for changes' })).toBeChecked();
	await dialog.getByRole('button', { name: 'Create token', exact: true }).click();
	await expect(dialog).toBeHidden();
	const tokenRequest = requests.find((request) => request.method === 'POST');
	expect(tokenRequest?.body).toMatchObject({ name: 'Kitchen phone', scopes: ['recipes:edit'], permission_overrides: { recipes: { approvals: { create: true, update: true, delete: true } } }, expires_in_days: 90, tool_profile: 'full', complete_on_approval: false });

	await page.getByRole('checkbox', { name: 'Notes: Write' }).check();
	await expect(page.getByRole('checkbox', { name: 'Notes: Approval for changes' })).toBeChecked();
	await page.getByRole('button', { name: 'Save permissions' }).click();
	await expect(page.getByText('MCP permissions saved.')).toBeVisible();
	const permissionRequest = requests.find((request) => request.method === 'PATCH');
	expect(permissionRequest?.body).toHaveProperty('module_permissions.notes.level', 'write_with_approval');
	await expect(page.getByText('MCP permissions saved.')).toBeVisible();
});

test('MCP permission edits can be discarded and only send approval keys the API accepts', async ({ page }) => {
	await mockApi(page);
	await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'test-csrf-token', url: 'http://127.0.0.1:4173' }]);
	await page.goto('/profile?tab=integrations');
	const changes = page.getByRole('checkbox', { name: 'Recipes: Approval for changes' });
	await expect(page.getByRole('checkbox', { name: 'Pantry: Approval for changes' })).toHaveAttribute('aria-checked', 'mixed');
	await expect(page.getByRole('checkbox', { name: 'Meal Planning: Approval for deletes' })).not.toBeChecked();
	await changes.click();
	await expect(changes).not.toBeChecked();
	await page.getByRole('button', { name: 'Discard' }).click();
	await expect(changes).toBeChecked();
	await expect(page.getByText('Unsaved changes')).toBeHidden();

	await changes.click();
	const saved = page.waitForRequest((request) => request.method() === 'PATCH' && request.url().endsWith('/api/profile/mcp/permissions'));
	await page.getByRole('button', { name: 'Save permissions' }).click();
	const { module_permissions } = (await saved).postDataJSON() as { module_permissions: Record<string, { level: string; approvals: object }> };
	expect(module_permissions.recipes).toEqual({ level: 'write_without_approval', approvals: { create: false, update: false, delete: true } });
	for (const permission of Object.values(module_permissions)) expect(['create', 'update', 'delete']).toEqual(expect.arrayContaining(Object.keys(permission.approvals)));
});

test('MCP token dialog highlights the matching preset and shows server errors', async ({ page }) => {
	await mockApi(page);
	await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'test-csrf-token', url: 'http://127.0.0.1:4173' }]);
	await page.route('**/api/profile/mcp/tokens', (route) => route.fulfill({ status: 422, json: { message: 'Invalid', errors: { name: ['Name rejected by the server.'] } } }));
	await page.goto('/profile?tab=integrations');
	await page.getByRole('button', { name: 'Create token', exact: true }).click();
	const dialog = page.getByRole('dialog');
	const kitchen = dialog.getByRole('button', { name: 'Kitchen assistant' });
	await expect(kitchen).toHaveAttribute('aria-pressed', 'false');
	await kitchen.click();
	await expect(kitchen).toHaveAttribute('aria-pressed', 'true');
	await expect(dialog.getByRole('checkbox', { name: 'Recipes: Create' })).toBeChecked();
	await expect(dialog.getByRole('checkbox', { name: 'Notes: View' })).not.toBeChecked();
	await dialog.getByRole('checkbox', { name: 'Recipes: Create' }).click();
	await expect(kitchen).toHaveAttribute('aria-pressed', 'false');
	await dialog.getByRole('textbox', { name: 'Token name' }).fill('Phone');
	await dialog.getByRole('button', { name: 'Create token', exact: true }).click();
	await expect(dialog.getByText('Name rejected by the server.')).toBeVisible();
});
