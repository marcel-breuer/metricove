import { describe, expect, it } from 'bun:test';
import { daysUntilDate, nextMealSlotId, openShoppingItemCount, todayAttentionCounts, todayAttentionSentence } from './today-display';
import type { MealPlanSlot } from './meal-planning';
import type { TodayDashboard } from './today-dashboard';

const emptyCards: TodayDashboard['cards'] = {};

function translate(key: string, values?: Record<string, string | number>): string {
	return Object.entries(values ?? {}).reduce((result, [name, value]) => result.replace('{' + name + '}', String(value)), key);
}

describe('Today display helpers', () => {
	it('builds the attention sentence from visible dashboard counts with singular and plural copy', () => {
		const cards: TodayDashboard['cards'] = {
			due: {
				tasks: [
					{ id: 1, title: 'Overdue', due_at: null, due_state: 'overdue' } as TodayDashboard['cards']['due'] extends { tasks: Array<infer T> } ? T : never,
					{ id: 2, title: 'Today one', due_at: null, due_state: 'today' } as TodayDashboard['cards']['due'] extends { tasks: Array<infer T> } ? T : never,
					{ id: 3, title: 'Today two', due_at: null, due_state: 'today' } as TodayDashboard['cards']['due'] extends { tasks: Array<infer T> } ? T : never
				],
				reminders: []
			},
			shopping: {
				lists: [{ id: 1, name: 'Groceries', open_item_count: 7 } as TodayDashboard['cards']['shopping'] extends { lists: Array<infer T> } ? T : never],
				active_list: { id: 1, name: 'Groceries', open_item_count: 7 } as TodayDashboard['cards']['shopping'] extends { active_list: infer T } ? T : never,
				items: []
			}
		};
		const counts = todayAttentionCounts(cards);

		expect(counts).toEqual({ overdueTasks: 1, tasksDueToday: 2, overdueReminders: 0, remindersDueToday: 0, shoppingItems: 7 });
		expect(todayAttentionSentence(counts, translate, String)).toBe('1 task is overdue, 2 tasks are due today, 7 things to buy.');
		expect(todayAttentionSentence({ ...counts, overdueTasks: 0, tasksDueToday: 1, shoppingItems: 0 }, translate, String)).toBe('1 task is due today.');
	});

	it('uses list open counts and falls back to the returned open items', () => {
		expect(openShoppingItemCount(undefined)).toBe(0);
		expect(openShoppingItemCount({ lists: [], active_list: null, items: [] })).toBe(0);
		expect(openShoppingItemCount({
			lists: [],
			active_list: { id: 1, name: 'Groceries', open_item_count: 9 } as NonNullable<TodayDashboard['cards']['shopping']>['active_list'],
			items: [{}, {}] as NonNullable<TodayDashboard['cards']['shopping']>['items']
		})).toBe(9);
		expect(openShoppingItemCount({
			lists: [],
			active_list: { id: 1, name: 'Groceries' } as NonNullable<TodayDashboard['cards']['shopping']>['active_list'],
			items: [{}, {}] as NonNullable<TodayDashboard['cards']['shopping']>['items']
		})).toBe(2);
	});

	it('computes date-only expiry differences without local timezone shifts', () => {
		expect(daysUntilDate('2026-12-27', '2026-12-27')).toBe(0);
		expect(daysUntilDate('2026-12-27', '2026-12-30')).toBe(3);
		expect(daysUntilDate('2026-12-27', '2026-12-25')).toBe(-2);
		expect(daysUntilDate('not-a-date', '2026-12-30')).toBeNull();
	});

	it('emphasizes the meal slot matching the current part of the day', () => {
		const slots = [
			{ id: 1, meal_type: 'breakfast' },
			{ id: 2, meal_type: 'lunch' },
			{ id: 3, meal_type: 'dinner' }
		] as MealPlanSlot[];

		expect(nextMealSlotId(slots, 8)).toBe(1);
		expect(nextMealSlotId(slots, 13)).toBe(2);
		expect(nextMealSlotId(slots, 18)).toBe(3);
		expect(nextMealSlotId(slots.slice(0, 1), 18)).toBeNull();
	});
});
