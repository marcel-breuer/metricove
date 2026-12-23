export type McpPresetId = 'read_only' | 'kitchen' | 'household' | 'full';

export const MCP_SCOPE_PRESETS: { id: McpPresetId; label: string }[] = [
	{ id: 'read_only', label: 'Read only' },
	{ id: 'kitchen', label: 'Kitchen assistant' },
	{ id: 'household', label: 'Household assistant' },
	{ id: 'full', label: 'Full access' }
];

const rw = (module: string) => [`${module}:view`, `${module}:create`, `${module}:edit`];

const PRESET_SCOPES: Record<Exclude<McpPresetId, 'read_only' | 'full'>, string[]> = {
	kitchen: ['recipes', 'meal_planning', 'pantry', 'shopping'].flatMap(rw),
	household: [...['tasks', 'shopping', 'notes'].flatMap(rw), 'core:reminders:view']
};

/** A preset can only narrow what the server allows: it never adds a scope the owner lacks. */
export function presetScopes(id: McpPresetId, allowed: string[]): string[] {
	if (id === 'full') return [...allowed];
	if (id === 'read_only') return allowed.filter((scope) => scope.endsWith(':view'));
	return allowed.filter((scope) => PRESET_SCOPES[id].includes(scope));
}
