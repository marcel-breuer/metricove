import { describe, expect, test } from 'bun:test';
import { defaultTodayLayout, mergeTodayLayout, moveTodayWidget, setTodayWidgetSize } from './today-layout';

describe('Today layout', () => {
	test('keeps saved preferences in order and appends newly available widgets in default order', () => {
		const layout = mergeTodayLayout([
			{ key: 'readings', hidden: true, size: 'small' },
			{ key: 'shopping', hidden: false, size: 'large' },
			{ key: 'readings', hidden: false, size: 'large' }
		], ['pantry', 'due', 'readings']);

		expect(layout).toEqual([
			{ key: 'readings', hidden: true, size: 'small' },
			{ key: 'due', hidden: false, size: 'large' },
			{ key: 'pantry', hidden: false, size: 'small' }
		]);
		expect(mergeTodayLayout(layout, [])).toEqual([]);
		expect(mergeTodayLayout([{ key: 'due', hidden: false, size: 'small' }], ['due'])).toEqual([
			{ key: 'due', hidden: false, size: 'small' }
		]);
	});

	test('moves a widget to its target index without mutating the original layout', () => {
		const layout = defaultTodayLayout(['due', 'meals', 'shopping']);
		expect(moveTodayWidget(layout, 'due', 2).map(({ key }) => key)).toEqual(['meals', 'shopping', 'due']);
		expect(moveTodayWidget(layout, 'shopping', 0).map(({ key }) => key)).toEqual(['shopping', 'due', 'meals']);
		expect(moveTodayWidget(layout, 'due', -1)).toBe(layout);
		expect(moveTodayWidget(layout, 'due', 3)).toBe(layout);
		expect(moveTodayWidget(layout, 'pantry', 0)).toBe(layout);
		expect(layout.map(({ key }) => key)).toEqual(['due', 'meals', 'shopping']);
	});

	test('resizes one widget and clears order, visibility and size settings on reset', () => {
		const available = ['due', 'readings', 'analytics'] as const;
		const defaults = defaultTodayLayout(available);
		const resized = setTodayWidgetSize(defaults, 'due', 'large');
		expect(resized).toEqual([
			{ key: 'due', hidden: false, size: 'large' },
			{ key: 'readings', hidden: false, size: 'large' },
			{ key: 'analytics', hidden: false, size: 'large' }
		]);
		expect(mergeTodayLayout([], available)).toEqual([
			{ key: 'due', hidden: false, size: 'large' },
			{ key: 'readings', hidden: false, size: 'large' },
			{ key: 'analytics', hidden: false, size: 'large' }
		]);
		expect(defaults[0].size).toBe('large');
	});
});
