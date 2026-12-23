import { describe, expect, it } from 'bun:test';
import { approvalOverrides, approveChangesState, approveDeletesEnabled, bulkTogglePermissions, grantableScopes, permissionColumnState, readEnabled, scopeModuleCapability, togglePermission, writeEnabled, type McpModulePermission } from './mcp-permissions';

const no: McpModulePermission = { level: 'no_access', approvals: {} };
const read: McpModulePermission = { level: 'read_only', approvals: {} };
const write: McpModulePermission = { level: 'write_without_approval', approvals: { delete: false } };
const approved: McpModulePermission = { level: 'write_with_approval', approvals: { delete: true } };

describe('MCP module permissions', () => {
	it('derives read, write and approval states including mixed change approvals', () => {
		expect([readEnabled(no), readEnabled(read), readEnabled(write)]).toEqual([false, true, true]);
		expect([writeEnabled(read), writeEnabled(write), writeEnabled(approved)]).toEqual([false, true, true]);
		expect(approveChangesState(approved)).toBe(true);
		expect(approveChangesState({ ...write, approvals: { create: true, update: true } })).toBe(true);
		expect(approveChangesState({ ...write, approvals: { create: true, update: false } })).toBe('indeterminate');
		expect(approveChangesState(write)).toBe(false);
		expect(approveDeletesEnabled(approved)).toBe(true);
		expect(approveDeletesEnabled(read)).toBe(false);
		expect(approveDeletesEnabled({ ...write, approvals: { delete: false } })).toBe(false);
	});
	it('toggles read and write with safe defaults and preserves already enabled state', () => {
		expect(togglePermission(no, 'read', true).level).toBe('read_only');
		expect(togglePermission(read, 'read', false).level).toBe('no_access');
		expect(togglePermission(write, 'read', true)).toBe(write);
		expect(togglePermission(read, 'write', true).level).toBe('write_with_approval');
		expect(togglePermission(write, 'write', true)).toBe(write);
		expect(togglePermission(write, 'write', false).level).toBe('read_only');
	});
	it('toggles change and delete approvals only for writable modules', () => {
		expect(togglePermission(read, 'approveChanges', true)).toBe(read);
		expect(togglePermission(approved, 'approveChanges', false)).toEqual({ level: 'write_without_approval', approvals: { create: false, update: false, delete: true } });
		expect(togglePermission(write, 'approveChanges', true).level).toBe('write_with_approval');
		expect(togglePermission(write, 'approveDeletes', true).approvals.delete).toBe(true);
		expect(togglePermission(approved, 'approveDeletes', false)).toBe(approved);
	});
	it('bulk toggles only applicable modules and header counts only those modules', () => {
		const permissions = { recipes: read, notes: write, vehicles: { ...write, approvals: { delete: true } }, tasks: approved };
		expect(permissionColumnState(permissions, 'approveDeletes')).toEqual({ checked: false, indeterminate: true, applicable: 2 });
		const next = bulkTogglePermissions(permissions, 'approveDeletes', true);
		expect(next.notes.approvals.delete).toBe(true);
		expect(next.recipes).toBe(read);
		expect(next.tasks).toBe(approved);
		const allWrites = bulkTogglePermissions(permissions, 'write', true);
		expect(allWrites.recipes.level).toBe('write_with_approval');
		expect(allWrites.tasks).toBe(approved);
		const approvals = bulkTogglePermissions({ recipes: read, notes: write }, 'approveChanges', true);
		expect(approvals.recipes).toBe(read);
		expect(approvals.notes.level).toBe('write_with_approval');
	});
	it('maps core scopes to module rows and filters scopes using SAVED permissions', () => {
		expect(scopeModuleCapability('core:reminders:edit')).toEqual({ module: 'reminders', capability: 'edit' });
		expect(scopeModuleCapability('core:reminders:view')).toEqual({ module: 'reminders', capability: 'view' });
		expect(scopeModuleCapability('core:profile:view')).toEqual({ module: 'profile', capability: 'view' });
		expect(scopeModuleCapability('wat:explode')).toBeUndefined();
		expect(scopeModuleCapability('recipes:view:extra')).toBeUndefined();
		const allowed = ['core:profile:view', 'core:reminders:view', 'core:reminders:edit', 'recipes:view', 'recipes:create', 'notes:view', 'notes:edit'];
		expect(grantableScopes(allowed, { reminders: read, recipes: no, notes: write })).toEqual(['core:profile:view', 'core:reminders:view', 'notes:view', 'notes:edit']);
		expect(grantableScopes(['recipes:manage'], { recipes: no })).toEqual([]);
	});
	it('creates approval overrides only for modules with selected non-view scopes', () => {
		expect(approvalOverrides(['core:profile:view', 'recipes:view', 'core:reminders:edit', 'recipes:create'])).toEqual({ reminders: { approvals: { create: true, update: true, delete: true } }, recipes: { approvals: { create: true, update: true, delete: true } } });
		expect(approvalOverrides(['recipes:view'])).toEqual({});
		const granted = ['recipes:view'];
		expect(grantableScopes(granted, { recipes: read })).toEqual(granted);
	});
});
