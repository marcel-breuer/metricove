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
	expect(source).toContain('<table class="w-full table-fixed');
	expect(source).toContain('<details open={day === localDateKey(new Date())}');
	expect(source).toContain("const canAddShoppingItems = $derived(shoppingAccess?.capabilities.create ?? false)");
	expect(source).toContain("{#if canAddShoppingItems}<Button variant=\"primary\" onclick={() => void goto(`/modules/shopping?week_start=${weekStart}#meal-suggestions-title`)}>");
	expect(source).toContain('if (!shell.loading && canView) void loadWeek();');
	expect(source).toContain("{$t('Review and select ingredients in Shopping before adding them.')}");
	expect(source).toContain("aria-label={$t('Actions for {meal}', { meal: slot.dish_label })}");
	expect(source).toContain('{$t(ACTION_LABELS.remove)}');
	expect(source).toContain('This removes the meal from your plan. The linked recipe stays unchanged.');
	expect(source).toContain("title={$t('Remove meal from the plan?')}");
	expect(source).toContain("await api(`/api/meal-planning/slots/${slot.id}`, 'DELETE')");
	expect(source).toContain('await loadWeek();');
	expect(source).not.toContain('<RowActions');
});

test('shopping stays optional and ingredient import remains in its authorized review flow', async () => {
	const mealPlanning = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const shopping = await readFile(new URL('../shopping/+page.svelte', import.meta.url), 'utf8');

	expect(mealPlanning).toContain("shell.modules.find((module) => module.key === 'meal_planning')");
	expect(mealPlanning).toContain("shell.modules.find((module) => module.key === 'shopping')");
	expect(mealPlanning).toContain("shoppingAccess?.capabilities.create ?? false");
	expect(mealPlanning).toContain('{#if canAddShoppingItems}<Button');
	expect(mealPlanning).not.toContain("'/api/shopping/");
	expect(shopping).toContain("if (!activeListId || !suggestionPreview || selectedSuggestionIds.length === 0) return;");
	expect(shopping).toContain("'/api/shopping/lists/' + activeListId + '/meal-suggestions/import'");
	expect(shopping).toContain('confirmed: true');
	expect(shopping).toContain('{#if activeList.can_add_items}');
});
