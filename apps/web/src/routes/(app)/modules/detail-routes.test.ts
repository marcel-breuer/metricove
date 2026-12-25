import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'bun:test';
import { compile } from 'svelte/compiler';

const read = (path: string) => readFileSync(new URL(path, import.meta.url), 'utf8');

const detailRoutes = [
	{ list: './recipes/+page.svelte', detail: './recipes/[recipeId]/+page.svelte', editor: './recipes/RecipeEditor.svelte' },
	{ list: './notes/+page.svelte', detail: './notes/[noteId]/+page.svelte', editor: './notes/NoteEditor.svelte' }
];

describe('entity detail subpages', () => {
	for (const route of detailRoutes) {
		for (const path of [route.list, route.detail, route.editor]) {
			it(`${path} compiles without non-reactive state warnings`, () => {
				const { warnings } = compile(read(path), { filename: path, generate: 'client' });
				expect(warnings.filter((warning) => warning.code === 'non_reactive_update').map((warning) => warning.message)).toEqual([]);
			});
		}
	}
});
