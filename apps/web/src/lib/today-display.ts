import type { MealPlanSlot } from './meal-planning';
import type { TodayDashboard } from './today-dashboard';

export type TodayAttentionCounts = {
	overdueTasks: number;
	tasksDueToday: number;
	overdueReminders: number;
	remindersDueToday: number;
	shoppingItems: number;
};

export type TodayTranslator = (key: string, values?: Record<string, string | number>) => string;

type ShoppingCard = NonNullable<TodayDashboard['cards']['shopping']>;

export function todayAttentionCounts(cards: TodayDashboard['cards']): TodayAttentionCounts {
	const tasks = cards.due?.tasks ?? [];
	const reminders = cards.due?.reminders ?? [];

	return {
		overdueTasks: tasks.filter((task) => task.due_state === 'overdue').length,
		tasksDueToday: tasks.filter((task) => task.due_state === 'today').length,
		overdueReminders: reminders.filter((reminder) => reminder.due_state === 'overdue').length,
		remindersDueToday: reminders.filter((reminder) => reminder.due_state === 'today').length,
		shoppingItems: openShoppingItemCount(cards.shopping)
	};
}

export function openShoppingItemCount(shopping: ShoppingCard | undefined): number {
	const count = shopping?.active_list?.open_item_count;
	return typeof count === 'number' && Number.isFinite(count)
		? Math.max(0, count)
		: shopping?.items.length ?? 0;
}

export function todayAttentionSentence(
	counts: TodayAttentionCounts,
	translate: TodayTranslator,
	formatCount: (count: number) => string
): string {
	const parts: string[] = [];
	const countPhrase = (singular: string, plural: string, count: number) => translate(
		count === 1 ? singular : plural,
		{ count: formatCount(count) }
	);

	if (counts.overdueTasks > 0) parts.push(countPhrase('{count} task is overdue', '{count} tasks are overdue', counts.overdueTasks));
	if (counts.tasksDueToday > 0) parts.push(countPhrase('{count} task is due today', '{count} tasks are due today', counts.tasksDueToday));
	if (counts.overdueReminders > 0) parts.push(countPhrase('{count} reminder is overdue', '{count} reminders are overdue', counts.overdueReminders));
	if (counts.remindersDueToday > 0) parts.push(countPhrase('{count} reminder is due today', '{count} reminders are due today', counts.remindersDueToday));
	if (counts.shoppingItems > 0) parts.push(countPhrase('{count} thing to buy', '{count} things to buy', counts.shoppingItems));

	return parts.length > 0 ? parts.join(', ') + '.' : translate('Nothing needs your attention today.');
}

function dayNumber(value: string): number | null {
	if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
	const timestamp = Date.parse(value + 'T00:00:00.000Z');
	return Number.isFinite(timestamp) ? timestamp / 86_400_000 : null;
}

export function daysUntilDate(today: string, target: string): number | null {
	const todayNumber = dayNumber(today);
	const targetNumber = dayNumber(target);
	return todayNumber === null || targetNumber === null ? null : targetNumber - todayNumber;
}

const mealOrder: Record<MealPlanSlot['meal_type'], number> = {
	breakfast: 0,
	lunch: 1,
	dinner: 2
};

export function nextMealSlotId(slots: MealPlanSlot[], hour: number): number | null {
	const nextOrder = hour < 10 ? 0 : hour < 16 ? 1 : 2;
	return slots
		.filter((slot) => mealOrder[slot.meal_type] >= nextOrder)
		.sort((left, right) => mealOrder[left.meal_type] - mealOrder[right.meal_type])[0]?.id ?? null;
}
