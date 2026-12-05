import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'bun:test';
import { compile } from 'svelte/compiler';

const source = readFileSync(new URL('./+page.svelte', import.meta.url), 'utf8');
const recipeSource = readFileSync(new URL('../recipes/[recipeId]/+page.svelte', import.meta.url), 'utf8');

describe('ingredient catalog page', () => {
	it('uses food module visibility and capability-aware catalog actions', () => {
		expect(source).toContain("['recipes', 'shopping', 'pantry']");
		expect(source).toContain('module.capabilities.view');
		expect(source).toContain('module.capabilities.edit || module.capabilities.manage');
		expect(source).toContain('module.capabilities.manage');
	});

	it('covers rename, merge confirmation and reference-safe deletion endpoints', () => {
		expect(source).toContain("'PATCH', {");
		expect(source).toContain('/merge');
		expect(source).toContain('target_id: mergeTargetId');
		expect(source).toContain("'DELETE'");
		expect(source).toContain('disabled={total !== 0}');
		expect(source).toContain('confirmMergeOpen');
		expect(source).toContain('recipeImpact(editing)');
		expect(source).toContain('recipeImpact(mergeSource)');
		expect(source).toContain('recipeImpact(deleting)');
	});

	it('selects a central catalog entry from its query parameter', () => {
		expect(source).toContain("page.url.searchParams.get('ingredient')");
	});

	it('combines name search and usage filtering, and offers both name sort orders', () => {
		expect(source).toContain("params.set('usage', usage)");
		expect(source).toContain("params.set('sort', sort)");
		expect(source).toContain("$t('With visible references')");
		expect(source).toContain("$t('Without visible references')");
		expect(source).toContain("$t('Name A–Z')");
		expect(source).toContain("$t('Name Z–A')");
	});

	it('compiles without Svelte diagnostics', () => {
		const result = compile(source, { filename: 'modules/ingredients/+page.svelte', generate: 'client' });
		expect(result.warnings.map((warning) => warning.code)).toEqual([]);
		const recipeResult = compile(recipeSource, { filename: 'modules/recipes/[recipeId]/+page.svelte', generate: 'client' });
		expect(recipeResult.warnings.map((warning) => warning.code)).toEqual([]);
	});
});
