export type SwipeAction = 'complete' | 'delete';

export function resolveSwipeAction(deltaX: number, deltaY: number, threshold = 64): SwipeAction | null {
	if (Math.abs(deltaY) > Math.abs(deltaX) || Math.abs(deltaX) < threshold) return null;
	return deltaX < 0 ? 'complete' : 'delete';
}

/** Open items first (by name, shopping items carry no category), checked items last in their current order. */
export function groupShoppingItems<T extends { is_checked: boolean; name: string }>(items: T[]) {
	const open = items.filter((item) => !item.is_checked).sort((a, b) => a.name.localeCompare(b.name));
	const checked = items.filter((item) => item.is_checked);
	return { open, checked, checkedCount: checked.length };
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
