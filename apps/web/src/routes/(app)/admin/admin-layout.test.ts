import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';

test('admin navigation has one admin-only Settings entry and tab links follow route state', async () => {
	const layout = await readFile(new URL('../+layout.svelte', import.meta.url), 'utf8');
	const navigation = await readFile(new URL('../../../lib/navigation.ts', import.meta.url), 'utf8');
	const adminLayout = await readFile(new URL('./+layout.svelte', import.meta.url), 'utf8');
	expect(navigation).toContain("{ href: '/admin/settings', label: 'Settings', icon: 'settings', requiresAdmin: true }");
	expect(layout).toContain('buildNavigationGroups(modules, currentUser?.is_admin === true, assistantAvailable)');
	expect(layout).toContain('footerNavigationLinks');
	expect(adminLayout).toContain("{ href: '/admin/settings', label: 'General' }");
	expect(adminLayout).toContain("path.startsWith(href)");
	expect(adminLayout).toContain('aria-current={active(tab.href) ? \'page\' : undefined}');

	const settings = await readFile(new URL('./settings/+page.svelte', import.meta.url), 'utf8');
	expect(settings).toContain("/api/admin/settings/measurement-units");
	expect(settings).toContain("'Measurement units'");
	expect(settings).toContain('await shell.refresh()');
	expect(settings).toContain("Unit {unit} is used by {count} recipe ingredients.");
	expect(settings).toContain('disabled={loading || !measurementUnits || unitsBusy || measurementUnits.is_default}');
	expect(settings).toContain('measurementUnits?.in_use_counts[unit] ?? 0) > 0');
	expect(settings).toContain('aria-label={$t(\'In use by {count} recipe ingredients\'');

	const modules = await readFile(new URL('./modules/+page.svelte', import.meta.url), 'utf8');
	expect(modules).toContain('groupModulesByNavigationArea(modules)');
	expect(modules).toContain("$t('Danger zone')");
	expect(modules).toContain("$t('Enable all modules')");
	expect(modules).toContain("confirmLabel={$t('Disable all')}");
});
