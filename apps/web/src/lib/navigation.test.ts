import { describe, expect, it } from 'bun:test';
import type { AvailableModule } from './app-shell';
import { hasGermanTranslation } from './i18n';
import { areaKeyForModule, buildMobileTabLinks, buildNavigationGroups, buildQuickCreateGroups, clearQuickCreateFromUrl, groupModulesByNavigationArea, isCommandShortcut, navigationAreaForModule, navigationIconForPath, navigationRegistry, quickCreateHref, quickCreateRegistry, shouldOpenQuickCreate } from './navigation';

const available = (key: string, view = true): AvailableModule => ({
	key,
	label: key,
	description: '',
	capabilities: { view, create: false, edit: false, manage: false }
});

describe('navigation registry', () => {
	it('builds mobile tabs from visible modules, preferring Shopping and Tasks then registry order', () => {
		expect(buildMobileTabLinks([available('recipes'), available('shopping'), available('tasks')]).map((link) => link.href))
			.toEqual(['/', '/modules/shopping', '/modules/tasks']);
		expect(buildMobileTabLinks([available('meal_planning'), available('recipes')]).map((link) => link.href))
			.toEqual(['/', '/modules/meal_planning', '/modules/recipes']);
		expect(buildMobileTabLinks([available('shopping', false), available('vehicles')]).map((link) => link.href))
			.toEqual(['/', '/modules/vehicles']);
	});

	it('keeps Today plus at most two viewable modules for every enabled-module combination', () => {
		const allModules = ['analytics', 'vehicles', 'recipes', 'tasks', 'shopping', 'meal_planning', 'pantry', 'utilities', 'receipts', 'tracking', 'notes'];
		const links = buildMobileTabLinks(allModules.map((key) => available(key))).map((link) => link.href);

		expect(links).toEqual(['/', '/modules/shopping', '/modules/tasks']);
		expect(buildMobileTabLinks([available('shopping', false), available('tasks', true), available('recipes', true)]).map((link) => link.href))
			.toEqual(['/', '/modules/tasks', '/modules/recipes']);
		expect(buildMobileTabLinks([available('shopping', false), available('tasks', false), available('vehicles', true)]).map((link) => link.href))
			.toEqual(['/', '/modules/vehicles']);
	});

	it('recognizes the command palette shortcut on macOS and other keyboards', () => {
		expect(isCommandShortcut({ key: 'k', metaKey: true, ctrlKey: false })).toBe(true);
		expect(isCommandShortcut({ key: 'K', metaKey: false, ctrlKey: true })).toBe(true);
		expect(isCommandShortcut({ key: 'k', metaKey: false, ctrlKey: false })).toBe(false);
	});

	it('uses the navigation registry as the source for module heading areas', () => {
		expect(navigationAreaForModule('tasks')).toBe('Household');
		expect(navigationAreaForModule('recipes')).toBe('Kitchen');
		expect(navigationAreaForModule('ingredients')).toBe('Kitchen');
		expect(navigationAreaForModule('vehicles')).toBe('Home & mobility');
		expect(navigationAreaForModule('tracking')).toBe('Data');
		expect(areaKeyForModule('ingredients')).toBe('kitchen');
		expect(areaKeyForModule('utilities')).toBe('home-mobility');
		expect(areaKeyForModule('core')).toBeUndefined();
		expect(navigationAreaForModule('core')).toBe('Other modules');
		expect(hasGermanTranslation(navigationAreaForModule('tracking'))).toBe(true);
	});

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

	it('keeps account routes available to members and admin settings available only to admins', () => {
		const memberLinks = buildNavigationGroups([], false, false).flatMap((group) => group.links);
		const adminLinks = buildNavigationGroups([], true, false).flatMap((group) => group.links);

		expect(memberLinks.map((link) => link.href)).toContain('/profile');
		expect(memberLinks.map((link) => link.href)).not.toContain('/admin/settings');
		expect(adminLinks.map((link) => link.href)).toContain('/profile');
		expect(adminLinks.map((link) => link.href)).toContain('/admin/settings');
	});
});

describe('page heading icons', () => {
	it('uses the module icon on lists and detail pages', () => {
		expect(navigationIconForPath('/')).toBe('overview');
		expect(navigationIconForPath('/modules/recipes')).toBe('recipes');
		expect(navigationIconForPath('/modules/vehicles/1')).toBe('vehicles');
		expect(navigationIconForPath('/unknown')).toBeUndefined();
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

describe('quick create registry', () => {
	const creator = (key: string, view = true, create = true, manage = false): AvailableModule => ({
		...available(key, view),
		capabilities: { view, create, edit: false, manage }
	});

	it('localizes every action and groups only enabled modules with create rights', () => {
		const groups = buildQuickCreateGroups([creator('tasks'), creator('recipes'), creator('utilities', false), creator('vehicles')], false, '/');
		const actions = groups.flatMap((group) => group.actions);

		expect(actions.map((action) => action.id)).toEqual(['task', 'recipe', 'odometer-reading']);
		expect(quickCreateRegistry.every((action) => hasGermanTranslation(action.label))).toBe(true);
	});

	it('requires record visibility for reading and entry actions, and only grants manage-only creation to admins where the page supports it', () => {
		const modules = [creator('tasks', true, false, true), creator('tracking', false, false, true), creator('utilities', false, false, true)];
		const memberActions = buildQuickCreateGroups(modules, false, '/').flatMap((group) => group.actions);
		const adminActions = buildQuickCreateGroups(modules, true, '/').flatMap((group) => group.actions);

		expect(memberActions.map((action) => action.id)).toEqual([]);
		expect(adminActions.map((action) => action.id)).toEqual(['task', 'new-tracker']);
	});

	it('allows admin manage-only shared creation where forms support it and still requires view for shopping items', () => {
		const modules = [creator('recipes', false, false, true), creator('pantry', false, false, true), creator('shopping', false, false, true)];
		const actions = buildQuickCreateGroups(modules, true, '/').flatMap((group) => group.actions);

		expect(actions.map((action) => action.id)).toEqual(['pantry-item', 'recipe']);
		expect(buildQuickCreateGroups([creator('shopping', true, false, true)], true, '/').flatMap((group) => group.actions).map((action) => action.id)).toEqual(['shopping-item']);
	});

	it('puts the current module action first and opens the selected record from its detail route', () => {
		const groups = buildQuickCreateGroups([creator('recipes'), creator('pantry'), creator('utilities')], false, '/modules/utilities/42');
		const firstGroup = groups[0];

		expect(firstGroup?.id).toBe('home-mobility');
		expect(firstGroup?.actions[0]?.id).toBe('meter-reading');
		expect(quickCreateHref(firstGroup!.actions[0]!, '/modules/utilities/42')).toBe('/modules/utilities/42?new=reading');
		expect(quickCreateHref(firstGroup!.actions[0]!, '/modules/utilities')).toBe('/modules/utilities?new=reading');
	});

	it('removes only the action query while preserving unrelated URL state', () => {
		expect(clearQuickCreateFromUrl(new URL('https://example.test/modules/tasks?new=task&status=open#list')))
			.toBe('/modules/tasks?status=open#list');
	});

	it('opens the menu with bare N only when focus, modifiers, and menu state allow it', () => {
		const key = (overrides: Partial<KeyboardEvent> = {}) => ({
			key: 'n', metaKey: false, ctrlKey: false, altKey: false, shiftKey: false, repeat: false, ...overrides
		});

		expect(shouldOpenQuickCreate(key(), false, false, true)).toBe(true);
		expect(shouldOpenQuickCreate(key(), true, false, true)).toBe(false);
		expect(shouldOpenQuickCreate(key({ ctrlKey: true }), false, false, true)).toBe(false);
		expect(shouldOpenQuickCreate(key({ repeat: true }), false, false, true)).toBe(false);
		expect(shouldOpenQuickCreate(key(), false, true, true)).toBe(false);
		expect(shouldOpenQuickCreate(key(), false, false, false)).toBe(false);
	});
});
