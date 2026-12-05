import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';

test('recipe shopping review previews target servings and converted units before adding', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const recipeSource = await readFile(new URL('../recipes/[recipeId]/+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(source, { filename: 'modules/shopping/+page.svelte', generate: 'client' });

	expect(warnings.filter((warning) => warning.code === 'non_reactive_update')).toEqual([]);
	expect(source).toContain('id="recipe-shopping-servings"');
	expect(source).toContain('recipeSourceServingsAvailable = $derived((pendingRecipeDraft?.servings ?? 0) >= 1)');
	expect(source).toContain("$t('Recipe serving count is missing. Set it before adding ingredients.')");
	expect(source).toContain('scaleRecipeShoppingQuantity(');
	expect(source).toContain('recipeShoppingUnitOptions(item.unit, shell.measurementUnits)');
	expect(source).toContain('Recipe quantities for {recipe} start from {count} servings.');
	expect(source).toContain("$t('Recipe serving count is missing. Set it before adding ingredients.')");
	expect(source).toContain('{formatMeasurement(recipeShoppingPreview[index].quantity)}');
	expect(source).toContain('displayUnit(recipeShoppingPreview[index].unit)');
	expect(source).toContain('quantity: converted.quantity || null');
	expect(source).toContain('unit: converted.quantity ? converted.unit : null');
	expect(source).toContain("$t('Rounded to shopping-list precision.')");
	expect(source).toContain('disabled={saving || !recipeSourceServingsAvailable || !validRecipeTargetServings || recipeShoppingPreview.some((item) => item.quantity && !item.supported)}');
	expect(recipeSource).toContain('servings: current.servings,');
});
