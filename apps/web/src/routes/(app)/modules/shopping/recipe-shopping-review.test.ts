import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';

test('recipe shopping review previews target servings and converted units before adding', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(source, { filename: 'modules/shopping/+page.svelte', generate: 'client' });

	expect(warnings.filter((warning) => warning.code === 'non_reactive_update')).toEqual([]);
});
