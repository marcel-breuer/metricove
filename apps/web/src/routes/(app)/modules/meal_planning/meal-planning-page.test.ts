import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';

test('meal slots keep actions reachable and confirm removal without affecting recipes', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(source, {
		filename: 'modules/meal_planning/+page.svelte',
		generate: 'client'
	});

	expect(warnings.filter((warning) => warning.code === 'non_reactive_update')).toEqual([]);
	expect(source).toContain("await api(`/api/meal-planning/slots/${slot.id}`, 'DELETE')");
});

test('shopping stays optional and ingredient import remains in its authorized review flow', async () => {
	const mealPlanning = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const shopping = await readFile(new URL('../shopping/+page.svelte', import.meta.url), 'utf8');

	expect(mealPlanning).toContain("shell.modules.find((module) => module.key === 'meal_planning')");
	expect(mealPlanning).toContain("shell.modules.find((module) => module.key === 'shopping')");
	expect(mealPlanning).toContain("shoppingAccess?.capabilities.create ?? false");
	expect(mealPlanning).toContain("goto(`/modules/shopping?week_start=${weekStart}#meal-suggestions-title`)");
	expect(mealPlanning).toContain('<div class="space-y-3 md:hidden">');
	expect(mealPlanning).not.toContain("'/api/shopping/");
	expect(shopping).toContain("if (!activeListId || !suggestionPreview || selectedSuggestionIds.length === 0) return;");
	expect(shopping).toContain("'/api/shopping/lists/' + activeListId + '/meal-suggestions/import'");
	expect(shopping).toContain('confirmed: true');
	expect(shopping).toContain('{#if activeList.can_add_items}');
});
