import { describe, expect, it } from 'bun:test';
import { presetScopes } from './mcp-presets';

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
	it('full selects all allowed scopes at call time', () => {
		expect(presetScopes('full', [])).toEqual([]);
		expect(presetScopes('full', allowed)).toEqual(allowed);
	});
});
