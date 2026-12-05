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

export type AdminModuleGroup<T> = {
	id: string;
	label: string;
	modules: T[];
};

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
