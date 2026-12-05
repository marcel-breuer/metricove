import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';

test('profile page keeps mutable state reactive in runes mode', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(source, {
		filename: 'profile/+page.svelte',
		generate: 'client'
	});

	const nonReactiveUpdates = warnings
		.filter((warning) => warning.code === 'non_reactive_update')
		.map((warning) => warning.message);

	expect(nonReactiveUpdates).toEqual([]);
});

test('profile tabs are URL synced and the profile no longer edits household units', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	expect(source).toContain("?tab=${value}");
	expect(source).toContain('replace: true, reset: false');
	expect(source).toContain("'account', 'region', 'security', 'integrations'");
	expect(source).not.toContain('recipe_units');
	expect(source).not.toContain('Recipe units');
});
