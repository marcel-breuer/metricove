import { describe, expect, it } from 'bun:test';
import type { ShoppingList } from '#lib/shopping';
import { selectShoppingList } from './list-selection';

const list = (id: number, open_item_count: number): ShoppingList => ({
	id,
	name: `List ${id}`,
	visibility: 'private',
	is_private: true,
	item_count: open_item_count,
	open_item_count,
	can_edit: true,
	can_add_items: true,
	version: 1,
	categories: [],
	created_at: null,
	updated_at: null
});

describe('shopping list selection', () => {
	const lists = [list(1, 0), list(2, 3)];

	it('honors an explicit list before the saved selection', () => {
		expect(selectShoppingList(lists, 1, 2)?.id).toBe(1);
	});

	it('keeps a saved choice before preferring a list with open items', () => {
		expect(selectShoppingList(lists, null, 1)?.id).toBe(1);
	});

	it('uses a list with open items when there is no explicit or saved choice', () => {
		expect(selectShoppingList(lists, null, null)?.id).toBe(2);
		expect(selectShoppingList([list(1, 0)], null, null)?.id).toBe(1);
		expect(selectShoppingList([], null, null)).toBeNull();
	});
});
