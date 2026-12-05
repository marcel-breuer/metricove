import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';

test('pantry shopping action is permission gated and keeps item details out of the URL', async () => {
	const pantry = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const shopping = await readFile(new URL('../shopping/+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(pantry, { filename: 'modules/pantry/+page.svelte', generate: 'client' });

	expect(warnings.filter((warning) => warning.code === 'non_reactive_update')).toEqual([]);
	expect(pantry).toContain("shell.modules.find((module) => module.key === 'shopping')?.capabilities.create ?? false");
	expect(pantry).toContain("goto('/modules/shopping?new=item', { state: { pantryShoppingDraft:");
	expect(pantry).toContain("{$t('Add to shopping list')}");
	expect(shopping).toContain('const draft = page.state.pantryShoppingDraft;');
	expect(shopping).toContain('state: {}');
	expect(shopping).toContain('function openAddItem(draft?: App.PageState[\'pantryShoppingDraft\'])');
	expect(shopping).toContain("'/api/shopping/lists/' + activeListId + '/items'");
});
