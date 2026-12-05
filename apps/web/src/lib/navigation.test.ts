import { describe, expect, it } from 'bun:test';
import type { AvailableModule } from './app-shell';
import { hasGermanTranslation } from './i18n';
import { buildNavigationGroups, groupModulesByNavigationArea, navigationOpenState, navigationRegistry } from './navigation';

const available = (key: string, view = true): AvailableModule => ({
	key,
	label: key,
	description: '',
	capabilities: { view, create: false, edit: false, manage: false }
});

describe('navigation registry', () => {
	it('localizes every visible group name', () => {
		expect(navigationRegistry.filter((group) => group.region === 'main').every((group) => hasGermanTranslation(group.label))).toBe(true);
	});

	it('groups visible modules and places the ingredient catalog inside Kitchen', () => {
		const groups = buildNavigationGroups([available('recipes'), available('analytics')], false, false);
		const visibleLinks = groups.flatMap((group) => group.links.map((link) => link.href));

		expect(groups.map((group) => group.id)).toEqual(['today', 'kitchen', 'data', 'footer']);
		expect(visibleLinks).not.toContain('/admin/settings');
		expect(visibleLinks).toContain('/profile');
		expect(groups.find((group) => group.id === 'kitchen')?.links.map((link) => link.href)).toEqual([
			'/modules/recipes', '/modules/ingredients'
		]);
		expect(groups.find((group) => group.id === 'data')?.links.map((link) => link.href)).toEqual(['/modules/analytics']);
	});

	it('hides disabled or view-denied modules, empty groups and the unavailable assistant', () => {
		const groups = buildNavigationGroups([available('tasks', false), available('vehicles')], false, false);

		expect(groups.map((group) => group.id)).toEqual(['today', 'home-mobility', 'footer']);
		expect(groups.flatMap((group) => group.links).map((link) => link.href)).not.toContain('/assistant');
		expect(groups.flatMap((group) => group.links).map((link) => link.href)).not.toContain('/modules/tasks');
	});

	it('shows the assistant only when the status endpoint reports it available and limits Settings to admins', () => {
		const groups = buildNavigationGroups([], true, true);
		const links = groups.flatMap((group) => group.links);

		expect(links.map((link) => link.href)).toContain('/assistant');
		expect(links.map((link) => link.href)).toContain('/admin/settings');
		expect(links.map((link) => link.href)).toContain('/profile');
	});
});

describe('admin module groups', () => {
	it('uses navigation life areas and retains modules without a navigation entry', () => {
		const groups = groupModulesByNavigationArea([
			available('tasks'), available('shopping'), available('vehicles'), available('analytics'), available('core'), available('finance')
		]);

		expect(groups.map(({ id, modules }) => [id, modules.map((module) => module.key)])).toEqual([
			['household', ['tasks']],
			['kitchen', ['shopping']],
			['home-mobility', ['vehicles']],
			['data', ['analytics']],
			['other', ['core', 'finance']]
		]);
		expect(hasGermanTranslation(groups.at(-1)!.label)).toBe(true);
		expect(groups.flatMap((group) => group.modules).map((module) => module.key).sort())
			.toEqual(['analytics', 'core', 'finance', 'shopping', 'tasks', 'vehicles']);
	});
});

describe('navigationOpenState', () => {
	it('restores known boolean preferences and defaults missing or invalid values to collapsed', () => {
		expect(navigationOpenState('{"today":true,"unknown":true}', ['today', 'kitchen']))
			.toEqual({ today: true, kitchen: false });
		expect(navigationOpenState('not-json', ['today'])).toEqual({ today: false });
	});
});
