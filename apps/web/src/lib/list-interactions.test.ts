import { describe, expect, test } from 'bun:test';
import { groupShoppingItems, resolveSwipeAction, shoppingGroupEdges, shouldCollapseCheckedItems } from './list-interactions';

describe('list interactions', () => {
	test('only resolves a horizontal swipe beyond the threshold', () => {
		expect(resolveSwipeAction(-70, 8)).toBe('complete');
		expect(resolveSwipeAction(70, 8)).toBe('delete');
		expect(resolveSwipeAction(-20, 2)).toBeNull();
		expect(resolveSwipeAction(-90, 100)).toBeNull();
	});

	test('groups categories alphabetically with uncategorized last and preserves manual order', () => {
		const items = [
			{ name: 'Yogurt', category: 'Dairy', is_checked: true },
			{ name: 'Pear', category: 'Produce', is_checked: false },
			{ name: 'Salt', category: null, is_checked: false },
			{ name: 'Apple', category: 'Produce', is_checked: false },
			{ name: 'Milk', category: 'Dairy', is_checked: false },
			{ name: 'Pepper', is_checked: false }
		];
		const groups = groupShoppingItems(items);
		expect(groups.map(({ category }) => category)).toEqual(['Dairy', 'Produce', null]);
		expect(groups.map(({ items }) => items.map(({ name }) => name)))
			.toEqual([['Milk', 'Yogurt'], ['Pear', 'Apple'], ['Salt', 'Pepper']]);
		expect(groupShoppingItems(items, true, 'en').map(({ items }) => items.map(({ name }) => name)))
			.toEqual([['Milk', 'Yogurt'], ['Apple', 'Pear'], ['Pepper', 'Salt']]);
		expect(items[0].name).toBe('Yogurt');
		expect(groupShoppingItems([])).toEqual([]);
	});

	test('marks the first and last item of each category and checked state by manual order', () => {
		const item = (id: number, sort_order: number, category: string | null, is_checked = false) => ({ id, sort_order, category, is_checked });
		const { first, last } = shoppingGroupEdges([
			item(1, 2, 'Dairy'), item(2, 1, 'Dairy'), item(3, 3, 'Dairy'), item(4, 0, 'Dairy', true),
			item(5, 5, null), item(6, 5, null)
		]);
		expect([...first].sort()).toEqual([2, 4, 5]);
		expect([...last].sort()).toEqual([3, 4, 6]);
		expect(shoppingGroupEdges([]).first.size).toBe(0);
	});

	test('collapses checked items only in shopping mode when not expanded', () => {
		expect(shouldCollapseCheckedItems(true, false)).toBe(true);
		expect(shouldCollapseCheckedItems(true, true)).toBe(false);
		expect(shouldCollapseCheckedItems(false, false)).toBe(false);
	});
});
