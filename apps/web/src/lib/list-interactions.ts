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
