import type { ShoppingList } from '#lib/shopping';

export function selectShoppingList(
	lists: readonly ShoppingList[],
	explicitId: number | null,
	preferredId: number | null
): ShoppingList | null {
	return (explicitId === null ? undefined : lists.find((list) => list.id === explicitId))
		?? (preferredId === null ? undefined : lists.find((list) => list.id === preferredId))
		?? lists.find((list) => list.open_item_count > 0)
		?? lists[0]
		?? null;
}
