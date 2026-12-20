import { describe, expect, it } from 'bun:test';
import { presetPermissionOverrides, presetScopes } from './mcp-presets';

const allowed = ['core:profile:view', 'core:reminders:view', 'recipes:view', 'recipes:edit', 'pantry:view', 'tasks:view', 'tasks:create', 'notes:view'];

describe('MCP scope presets', () => {
	it('read only keeps only view scopes the owner holds', () => {
		expect(presetScopes('read_only', allowed)).toEqual(['core:profile:view', 'core:reminders:view', 'recipes:view', 'pantry:view', 'tasks:view', 'notes:view']);
	});

	it('never grants a scope the owner lacks', () => {
		const kitchen = presetScopes('kitchen', allowed);
		expect(kitchen).toEqual(['recipes:view', 'recipes:edit', 'pantry:view']);
		expect(kitchen.every((scope) => allowed.includes(scope))).toBe(true);
		expect(presetScopes('household', ['recipes:view'])).toEqual([]);
	});

	it('full selects everything allowed at call time, not at definition time', () => {
		expect(presetScopes('full', [])).toEqual([]);
		expect(presetScopes('full', allowed)).toEqual(allowed);
	});

	it('maps overrides per module and skips core scopes', () => {
		expect(presetPermissionOverrides('read_only', ['core:profile:view', 'recipes:view'])).toEqual({ recipes: { level: 'read_only', approvals: { delete: true } } });
		expect(Object.keys(presetPermissionOverrides('kitchen', ['recipes:view', 'pantry:view']))).toEqual(['recipes', 'pantry']);
	});
});
