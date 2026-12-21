import { describe, expect, test } from 'bun:test';
import { groupShoppingItems, resolveSwipeAction, shouldCollapseCheckedItems } from './list-interactions';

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

	test('collapses checked items only in shopping mode when not expanded', () => {
		expect(shouldCollapseCheckedItems(true, false)).toBe(true);
		expect(shouldCollapseCheckedItems(true, true)).toBe(false);
		expect(shouldCollapseCheckedItems(false, false)).toBe(false);
	});
});
