import { describe, expect, test } from 'bun:test';
import { groupShoppingItems, resolveSwipeAction, shouldCollapseCheckedItems } from './list-interactions';

describe('list interactions', () => {
	test('only resolves a horizontal swipe beyond the threshold', () => {
		expect(resolveSwipeAction(-70, 8)).toBe('complete');
		expect(resolveSwipeAction(70, 8)).toBe('delete');
		expect(resolveSwipeAction(-20, 2)).toBeNull();
		expect(resolveSwipeAction(-90, 100)).toBeNull();
	});

	test('sorts open shopping items and keeps checked items grouped', () => {
		const groups = groupShoppingItems([
			{ name: 'Milk', is_checked: true },
			{ name: 'Bread', is_checked: false },
			{ name: 'Apples', is_checked: false }
		]);
		expect(groups.open.map((item) => item.name)).toEqual(['Apples', 'Bread']);
		expect(groups.checkedCount).toBe(1);
	});

	test('collapses checked items only in shopping mode when not expanded', () => {
		expect(shouldCollapseCheckedItems(true, false)).toBe(true);
		expect(shouldCollapseCheckedItems(true, true)).toBe(false);
		expect(shouldCollapseCheckedItems(false, false)).toBe(false);
	});
});
