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
	expect(source).toContain('grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]');
	expect(source).toContain("aria-label={$t('Actions for {meal}', { meal: slot.dish_label })}");
	expect(source).toContain('{$t(ACTION_LABELS.remove)}');
	expect(source).toContain('This removes the meal from your plan. The linked recipe stays unchanged.');
	expect(source).toContain("title={$t('Remove meal from the plan?')}");
	expect(source).toContain("await api(`/api/meal-planning/slots/${slot.id}`, 'DELETE')");
	expect(source).toContain('await loadWeek();');
	expect(source).not.toContain('<RowActions');
});
