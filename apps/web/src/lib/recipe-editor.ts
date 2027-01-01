export function nextServingCount(value: string, direction: -1 | 1): string {
	const current = Number(value);
	if (!Number.isFinite(current)) return direction > 0 ? '1' : '';
	return String(Math.min(1000, Math.max(1, current + direction)));
}

export function isIngredientAddKey(event: Pick<KeyboardEvent, 'key' | 'isComposing'>): boolean {
	return event.key === 'Enter' && !event.isComposing;
}
