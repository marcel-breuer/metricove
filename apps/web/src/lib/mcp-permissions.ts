export type McpModuleLevel = 'no_access' | 'read_only' | 'write_with_approval' | 'write_without_approval';
export type McpModulePermission = { level: McpModuleLevel; approvals: { create?: boolean; update?: boolean; delete?: boolean } };
export type McpPermissionColumn = 'read' | 'write' | 'approveChanges' | 'approveDeletes';
export type McpScopeCapability = 'view' | 'create' | 'edit' | 'manage';

export const MCP_MODULES = ['recipes', 'meal_planning', 'pantry', 'shopping', 'vehicles', 'notes', 'tasks', 'tracking', 'utilities', 'receipts', 'reminders', 'analytics'] as const;
export const MCP_MODULE_LABELS: Record<string, string> = { profile: 'Profile', reminders: 'Reminders', recipes: 'Recipes', meal_planning: 'Meal Planning', pantry: 'Pantry', shopping: 'Shopping', vehicles: 'Vehicles', notes: 'Notes', tasks: 'Tasks', tracking: 'Tracking', utilities: 'Utilities', receipts: 'Receipts', analytics: 'Analytics' };

export function readEnabled(permission: McpModulePermission): boolean { return permission.level !== 'no_access'; }
export function writeEnabled(permission: McpModulePermission): boolean { return permission.level.startsWith('write_'); }
export function approveChangesState(permission: McpModulePermission): boolean | 'indeterminate' {
	if (permission.level === 'write_with_approval') return true;
	if (permission.level !== 'write_without_approval') return false;
	const create = permission.approvals.create === true;
	const update = permission.approvals.update === true;
	return create !== update ? 'indeterminate' : create;
}
export function approveDeletesEnabled(permission: McpModulePermission): boolean {
	return permission.level === 'write_with_approval' || permission.level === 'write_without_approval' && permission.approvals.delete !== false;
}

export function togglePermission(permission: McpModulePermission, column: McpPermissionColumn, enabled: boolean): McpModulePermission {
	if (column === 'read') {
		if (enabled === readEnabled(permission)) return permission;
		return { ...permission, level: enabled ? 'read_only' : 'no_access' };
	}
	if (column === 'write') {
		if (enabled === writeEnabled(permission)) return permission;
		return { ...permission, level: enabled ? 'write_with_approval' : 'read_only' };
	}
	if (!writeEnabled(permission)) return permission;
	if (column === 'approveChanges') {
		if (enabled && permission.level === 'write_with_approval') return permission;
		if (!enabled && permission.level === 'write_without_approval' && permission.approvals.create === false && permission.approvals.update === false) return permission;
		return enabled
			? { ...permission, level: 'write_with_approval' }
			: { ...permission, level: 'write_without_approval', approvals: { ...permission.approvals, create: false, update: false, delete: permission.approvals.delete ?? true } };
	}
	if (permission.level !== 'write_without_approval' || permission.approvals.delete === enabled) return permission;
	return { ...permission, approvals: { ...permission.approvals, delete: enabled } };
}

export function columnApplies(permission: McpModulePermission, column: McpPermissionColumn): boolean {
	return column === 'read' || column === 'write' || writeEnabled(permission) && (column !== 'approveDeletes' || permission.level === 'write_without_approval');
}
export function bulkTogglePermissions(permissions: Record<string, McpModulePermission>, column: McpPermissionColumn, enabled: boolean): Record<string, McpModulePermission> {
	const next = { ...permissions };
	for (const [module, permission] of Object.entries(permissions)) {
		if (!columnApplies(permission, column)) continue;
		const changed = togglePermission(permission, column, enabled);
		if (changed !== permission) next[module] = changed;
	}
	return next;
}
export function cellState(permission: McpModulePermission, column: McpPermissionColumn): boolean | 'indeterminate' {
	if (column === 'read') return readEnabled(permission);
	if (column === 'write') return writeEnabled(permission);
	return column === 'approveChanges' ? approveChangesState(permission) : approveDeletesEnabled(permission);
}
export function permissionColumnState(permissions: Record<string, McpModulePermission>, column: McpPermissionColumn): { checked: boolean; indeterminate: boolean; applicable: number } {
	const entries = Object.values(permissions).filter((permission) => columnApplies(permission, column));
	const values = entries.map((permission) => cellState(permission, column));
	const all = values.length > 0 && values.every((value) => value === true);
	const some = values.some((value) => value === true || value === 'indeterminate');
	return { checked: all, indeterminate: !all && some, applicable: entries.length };
}

export function scopeModuleCapability(scope: string): { module: string; capability: McpScopeCapability } | undefined {
	if (scope === 'core:profile:view') return { module: 'profile', capability: 'view' };
	if (scope === 'core:reminders:view' || scope === 'core:reminders:edit') return { module: 'reminders', capability: scope.endsWith(':view') ? 'view' : 'edit' };
	const parts = scope.split(':');
	if (parts.length !== 2) return undefined;
	const [module, capability] = parts;
	if (!module || !['view', 'create', 'edit', 'manage'].includes(capability)) return undefined;
	return { module, capability: capability as McpScopeCapability };
}
export function grantableScopes(allowed: string[], savedPermissions: Record<string, McpModulePermission>): string[] {
	return allowed.filter((scope) => {
		const mapped = scopeModuleCapability(scope);
		if (!mapped || mapped.module === 'profile') return Boolean(mapped);
		const permission = savedPermissions[mapped.module];
		if (!permission) return true;
		return permission.level !== 'no_access' && (mapped.capability === 'view' || permission.level !== 'read_only');
	});
}
/** Overrides omit the level on purpose: a token level would outrank a later, stricter module setting. */
export function approvalOverrides(scopes: string[]): Record<string, { approvals: { create: true; update: true; delete: true } }> {
	const modules = [...new Set(scopes.map(scopeModuleCapability).filter((scope): scope is NonNullable<typeof scope> => scope !== undefined && scope.capability !== 'view').map(({ module }) => module))];
	return Object.fromEntries(modules.map((module) => [module, { approvals: { create: true, update: true, delete: true } }]));
}
