export const todayWidgets = {
	due: { label: 'Due', size: 'small' },
	meals: { label: 'Meals today', size: 'small' },
	shopping: { label: 'Shopping', size: 'small' },
	pantry: { label: 'Expiring soon', size: 'small' },
	readings: { label: 'Latest readings', size: 'large' },
	analytics: { label: 'Pinned analytics', size: 'large' }
} as const;

export type TodayWidgetKey = keyof typeof todayWidgets;
export type TodayWidgetSize = 'small' | 'large';
export type TodayLayoutEntry = { key: TodayWidgetKey; hidden: boolean; size: TodayWidgetSize };
export type TodayLayoutResponse = { layout: TodayLayoutEntry[] };

export const todayWidgetKeys = Object.keys(todayWidgets) as TodayWidgetKey[];

export function defaultTodayLayout(available: readonly TodayWidgetKey[]): TodayLayoutEntry[] {
	return todayWidgetKeys
		.filter((key) => available.includes(key))
		.map((key) => ({ key, hidden: false, size: todayWidgets[key].size }));
}

export function mergeTodayLayout(saved: readonly TodayLayoutEntry[], available: readonly TodayWidgetKey[]): TodayLayoutEntry[] {
	const layout = new Map<TodayWidgetKey, TodayLayoutEntry>();
	for (const entry of saved) {
		if (available.includes(entry.key) && !layout.has(entry.key)) layout.set(entry.key, entry);
	}
	for (const entry of defaultTodayLayout(available)) {
		if (!layout.has(entry.key)) layout.set(entry.key, entry);
	}
	return [...layout.values()];
}

export function moveTodayWidget(layout: TodayLayoutEntry[], key: TodayWidgetKey, index: number): TodayLayoutEntry[] {
	const from = layout.findIndex((entry) => entry.key === key);
	if (from < 0 || from === index || index < 0 || index >= layout.length) return layout;

	const next = [...layout];
	const [entry] = next.splice(from, 1);
	next.splice(index, 0, entry);
	return next;
}

export function setTodayWidgetSize(layout: TodayLayoutEntry[], key: TodayWidgetKey, size: TodayWidgetSize): TodayLayoutEntry[] {
	return layout.map((entry) => entry.key === key ? { ...entry, size } : entry);
}
