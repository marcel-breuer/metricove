export type SwipeAction = 'complete' | 'delete';

export function resolveSwipeAction(deltaX: number, deltaY: number, threshold = 64): SwipeAction | null {
	if (Math.abs(deltaY) > Math.abs(deltaX) || Math.abs(deltaX) < threshold) return null;
	return deltaX < 0 ? 'complete' : 'delete';
}

export function groupShoppingItems<T extends { is_checked: boolean; name: string; category?: string | null }>(
	items: readonly T[],
	sortByName = false,
	locale?: string
): { category: string | null; items: T[] }[] {
	const groups = new Map<string | null, T[]>();
	for (const item of items) {
		const category = item.category || null;
		const group = groups.get(category);
		if (group) group.push(item);
		else groups.set(category, [item]);
	}

	const collator = new Intl.Collator(locale);
	return [...groups.entries()]
		.sort(([a], [b]) => a === null ? 1 : b === null ? -1 : collator.compare(a, b))
		.map(([category, items]) => ({
			category,
			items: items.sort((a, b) => Number(a.is_checked) - Number(b.is_checked)
				|| (sortByName ? collator.compare(a.name, b.name) : 0))
		}));
}

/** Ids of the first and last item of every category, per checked state, in manual order. One pass over all items. */
export function shoppingGroupEdges(
	items: readonly { id: number; sort_order: number; is_checked: boolean; category?: string | null }[]
): { first: Set<number>; last: Set<number> } {
	type Item = (typeof items)[number];
	const edges = new Map<string, [Item, Item]>();
	const before = (a: Item, b: Item) => (a.sort_order - b.sort_order || a.id - b.id) < 0;
	for (const item of items) {
		const key = JSON.stringify([item.is_checked, item.category ?? null]);
		const edge = edges.get(key);
		if (!edge) edges.set(key, [item, item]);
		else if (before(item, edge[0])) edge[0] = item;
		else if (before(edge[1], item)) edge[1] = item;
	}
	const pairs = [...edges.values()];
	return { first: new Set(pairs.map(([first]) => first.id)), last: new Set(pairs.map(([, last]) => last.id)) };
}

export function shouldCollapseCheckedItems(shoppingMode: boolean, expanded: boolean): boolean {
	return shoppingMode && !expanded;
}

export type SwipeCallbacks = { complete?: () => void; delete?: () => void };

export function swipeActions(node: HTMLElement, callbacks: SwipeCallbacks) {
	let start: { x: number; y: number } | null = null;
	// Vertical scrolling stays with the browser; only a clear horizontal move is a swipe.
	node.style.touchAction = 'pan-y';
	const down = (event: PointerEvent) => {
		if (event.pointerType !== 'touch' || (event.target as HTMLElement).closest('button,input,select,a')) return;
		start = { x: event.clientX, y: event.clientY };
	};
	const up = (event: PointerEvent) => {
		if (!start || event.pointerType !== 'touch') return;
		const action = resolveSwipeAction(event.clientX - start.x, event.clientY - start.y);
		start = null;
		if (action === 'complete') callbacks.complete?.();
		if (action === 'delete') callbacks.delete?.();
	};
	node.addEventListener('pointerdown', down, { passive: true });
	node.addEventListener('pointerup', up, { passive: true });
	node.addEventListener('pointercancel', () => { start = null; }, { passive: true });
	return {
		update(next: SwipeCallbacks) { callbacks = next; },
		destroy() { node.removeEventListener('pointerdown', down); node.removeEventListener('pointerup', up); }
	};
}
