import type { AvailableModule } from './app-shell';

export type NavigationLink = {
	href: string;
	label: string;
	icon: string;
	moduleKey?: string;
	anyModuleKeys?: string[];
	requiresAssistant?: boolean;
	requiresAdmin?: boolean;
};

export type NavigationGroup = {
	id: string;
	label: string;
	region: 'main' | 'footer';
	links: NavigationLink[];
};

export type AreaKey = 'today' | 'household' | 'kitchen' | 'home-mobility' | 'data';

export type AdminModuleGroup<T> = {
	id: string;
	label: string;
	modules: T[];
};

export type QuickCreateAction = {
	id: string;
	label: string;
	icon: string;
	groupId: string;
	moduleKey: string;
	href: string;
	adminManage?: boolean;
	requiresView?: boolean;
	detailPrefix?: string;
	detailQuery?: string;
};

export type QuickCreateGroup = Pick<NavigationGroup, 'id' | 'label'> & { actions: QuickCreateAction[] };

export function isCommandShortcut(event: Pick<KeyboardEvent, 'key' | 'metaKey' | 'ctrlKey'>): boolean {
	return (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k';
}

export const quickCreateRegistry: QuickCreateAction[] = [
	{ id: 'task', label: 'Task', icon: 'tasks', groupId: 'household', moduleKey: 'tasks', href: '/modules/tasks?new=task', adminManage: true },
	{ id: 'note', label: 'Note', icon: 'notes', groupId: 'household', moduleKey: 'notes', href: '/modules/notes?new=note' },
	{ id: 'shopping-item', label: 'Shopping item', icon: 'shopping', groupId: 'kitchen', moduleKey: 'shopping', href: '/modules/shopping?new=item', adminManage: true, requiresView: true },
	{ id: 'pantry-item', label: 'Pantry item', icon: 'pantry', groupId: 'kitchen', moduleKey: 'pantry', href: '/modules/pantry?new=item', adminManage: true },
	{ id: 'recipe', label: 'Recipe', icon: 'recipes', groupId: 'kitchen', moduleKey: 'recipes', href: '/modules/recipes?new=recipe', adminManage: true },
	{ id: 'meter-reading', label: 'Meter reading', icon: 'utilities', groupId: 'home-mobility', moduleKey: 'utilities', href: '/modules/utilities?new=reading', requiresView: true, detailPrefix: '/modules/utilities/', detailQuery: 'new=reading' },
	{ id: 'odometer-reading', label: 'Odometer reading', icon: 'vehicles', groupId: 'home-mobility', moduleKey: 'vehicles', href: '/modules/vehicles?new=odometer', requiresView: true, detailPrefix: '/modules/vehicles/', detailQuery: 'new=odometer' },
	{ id: 'receipt-scan', label: 'Scan receipt', icon: 'receipts', groupId: 'home-mobility', moduleKey: 'receipts', href: '/modules/receipts#receipt-upload' },
	{ id: 'tracker-entry', label: 'Tracker entry', icon: 'tracking', groupId: 'data', moduleKey: 'tracking', href: '/modules/tracking?new=entry', requiresView: true, detailPrefix: '/modules/tracking/', detailQuery: 'new=entry' },
	{ id: 'new-tracker', label: 'New tracker', icon: 'tracking', groupId: 'data', moduleKey: 'tracking', href: '/modules/tracking?create=1', adminManage: true }
];

export const navigationRegistry: NavigationGroup[] = [
	{
		id: 'today', label: 'Today', region: 'main', links: [
			{ href: '/', label: 'Overview', icon: 'overview' },
			{ href: '/reminders', label: 'Reminders', icon: 'reminders' },
			{ href: '/assistant', label: 'Assistant', icon: 'assistant', requiresAssistant: true }
		]
	},
	{
		id: 'household', label: 'Household', region: 'main', links: [
			{ href: '/modules/tasks', label: 'Tasks', icon: 'tasks', moduleKey: 'tasks' },
			{ href: '/modules/notes', label: 'Notes', icon: 'notes', moduleKey: 'notes' }
		]
	},
	{
		id: 'kitchen', label: 'Kitchen', region: 'main', links: [
			{ href: '/modules/shopping', label: 'Shopping', icon: 'shopping', moduleKey: 'shopping' },
			{ href: '/modules/meal_planning', label: 'Meal planning', icon: 'meal_planning', moduleKey: 'meal_planning' },
			{ href: '/modules/pantry', label: 'Pantry', icon: 'pantry', moduleKey: 'pantry' },
			{ href: '/modules/recipes', label: 'Recipes', icon: 'recipes', moduleKey: 'recipes' },
			{ href: '/modules/ingredients', label: 'Ingredient catalog', icon: 'ingredients', anyModuleKeys: ['recipes', 'shopping', 'pantry'] }
		]
	},
	{
		id: 'home-mobility', label: 'Home & mobility', region: 'main', links: [
			{ href: '/modules/utilities', label: 'Utilities', icon: 'utilities', moduleKey: 'utilities' },
			{ href: '/modules/vehicles', label: 'Vehicles', icon: 'vehicles', moduleKey: 'vehicles' },
			{ href: '/modules/receipts', label: 'Receipts', icon: 'receipts', moduleKey: 'receipts' }
		]
	},
	{
		id: 'data', label: 'Data', region: 'main', links: [
			{ href: '/modules/tracking', label: 'Tracking', icon: 'tracking', moduleKey: 'tracking' },
			{ href: '/modules/analytics', label: 'Analytics', icon: 'analytics', moduleKey: 'analytics' }
		]
	},
	{
		id: 'footer', label: 'Account', region: 'footer', links: [
			{ href: '/admin/settings', label: 'Settings', icon: 'settings', requiresAdmin: true },
			{ href: '/profile', label: 'Profile', icon: 'profile' }
		]
	}
];

export function navigationAreaForModule(moduleKey: string): string {
	const areaKey = areaKeyForModule(moduleKey);
	return areaKey ? navigationRegistry.find((group) => group.id === areaKey)?.label ?? 'Other modules' : 'Other modules';
}

/** Module-to-area ownership comes from the same registry used to build navigation. */
export function areaKeyForModule(moduleKey: string): AreaKey | undefined {
	if (moduleKey === 'ingredients') return 'kitchen';
	for (const group of navigationRegistry) {
		if (group.region !== 'main') continue;
		if (group.links.some((link) => link.moduleKey === moduleKey)) return group.id as AreaKey;
	}
	return undefined;
}

export function areaKeyForLabel(label: string): AreaKey | undefined {
	const group = navigationRegistry.find((candidate) => candidate.label === label);
	return group?.region === 'main' ? group.id as AreaKey : undefined;
}

/** Detail pages such as /modules/vehicles/1 keep the icon of their list. */
export function navigationIconForPath(pathname: string): string | undefined {
	return navigationRegistry
		.flatMap((group) => group.links)
		.find((link) => pathname === link.href || pathname.startsWith(`${link.href}/`))?.icon;
}

export function groupModulesByNavigationArea<T extends { key: string }>(modules: T[]): AdminModuleGroup<T>[] {
	const groups = navigationRegistry
		.filter((group) => group.region === 'main')
		.map((group) => ({
			id: group.id,
			label: group.label,
			modules: modules.filter((module) => group.links.some((link) => link.moduleKey === module.key))
		}))
		.filter((group) => group.modules.length > 0);
	const groupedKeys = new Set(groups.flatMap((group) => group.modules.map((module) => module.key)));
	const otherModules = modules.filter((module) => !groupedKeys.has(module.key));

	if (otherModules.length > 0) groups.push({ id: 'other', label: 'Other modules', modules: otherModules });
	return groups;
}

export function buildNavigationGroups(
	modules: AvailableModule[],
	isAdmin: boolean,
	assistantAvailable: boolean
): NavigationGroup[] {
	const visibleModules = new Map(modules.filter((module) => module.capabilities.view).map((module) => [module.key, module]));

	return navigationRegistry
		.map((group) => ({
			...group,
			links: group.links
				.filter((link) => !link.requiresAdmin || isAdmin)
				.filter((link) => !link.requiresAssistant || assistantAvailable)
				.filter((link) => !link.moduleKey || visibleModules.has(link.moduleKey))
				.filter((link) => !link.anyModuleKeys || link.anyModuleKeys.some((key) => visibleModules.has(key)))
				.map((link) => ({
					...link,
					...(link.moduleKey ? { label: visibleModules.get(link.moduleKey)?.label ?? link.label } : {})
				}))
		}))
		.filter((group) => group.links.length > 0);
}

export function buildMobileTabLinks(modules: AvailableModule[]): NavigationLink[] {
	const visibleModules = buildNavigationGroups(modules, false, false)
		.flatMap((group) => group.links)
		.filter((link) => link.moduleKey || link.anyModuleKeys?.length);
	const selected = ['/modules/shopping', '/modules/tasks']
		.map((href) => visibleModules.find((link) => link.href === href))
		.filter((link): link is NavigationLink => link !== undefined);

	for (const link of visibleModules) {
		if (selected.length === 2) break;
		if (!selected.some((current) => current.href === link.href)) selected.push(link);
	}

	return [{ href: '/', label: 'Today', icon: 'overview' }, ...selected];
}

export function buildQuickCreateGroups(modules: AvailableModule[], isAdmin: boolean, pathname: string): QuickCreateGroup[] {
	return navigationRegistry
		.filter((group) => group.region === 'main')
		.map((group) => ({
			id: group.id,
			label: group.label,
			actions: quickCreateRegistry.filter((action) => {
				if (action.groupId !== group.id) return false;
				const module = modules.find((candidate) => candidate.key === action.moduleKey);
				if (!module || (!module.capabilities.create && !(action.adminManage && isAdmin && module.capabilities.manage))) return false;
				return !action.requiresView || module.capabilities.view;
			}).sort((left, right) => Number(pathname === `/modules/${right.moduleKey}` || pathname.startsWith(`/modules/${right.moduleKey}/`)) - Number(pathname === `/modules/${left.moduleKey}` || pathname.startsWith(`/modules/${left.moduleKey}/`)))
		}))
		.filter((group) => group.actions.length > 0)
		.sort((left, right) => Number(right.actions.some((action) => pathname === `/modules/${action.moduleKey}` || pathname.startsWith(`/modules/${action.moduleKey}/`))) - Number(left.actions.some((action) => pathname === `/modules/${action.moduleKey}` || pathname.startsWith(`/modules/${action.moduleKey}/`))));
}

export function quickCreateHref(action: QuickCreateAction, pathname: string): string {
	if (action.detailPrefix && action.detailQuery && pathname.startsWith(action.detailPrefix)) return `${pathname}?${action.detailQuery}`;
	return action.href;
}

export function clearQuickCreateFromUrl(url: Pick<URL, 'href'>): string {
	const clean = new URL(url.href);
	clean.searchParams.delete('new');
	return `${clean.pathname}${clean.search}${clean.hash}`;
}

export function shouldOpenQuickCreate(
	event: Pick<KeyboardEvent, 'key' | 'metaKey' | 'ctrlKey' | 'altKey' | 'shiftKey' | 'repeat'>,
	isEditing: boolean,
	isOpen: boolean,
	hasActions: boolean
): boolean {
	return event.key.toLowerCase() === 'n' && !event.metaKey && !event.ctrlKey && !event.altKey && !event.shiftKey && !event.repeat && !isEditing && !isOpen && hasActions;
}

export function navigationOpenState(serialized: string | null, groupIds: string[]): Record<string, boolean> {
	const defaults = Object.fromEntries(groupIds.map((id) => [id, false]));
	if (!serialized) return defaults;

	try {
		const stored: unknown = JSON.parse(serialized);
		if (!stored || typeof stored !== 'object' || Array.isArray(stored)) return defaults;
		return Object.fromEntries(groupIds.map((id) => [id, typeof (stored as Record<string, unknown>)[id] === 'boolean' ? (stored as Record<string, boolean>)[id] : false]));
	} catch {
		return defaults;
	}
}
