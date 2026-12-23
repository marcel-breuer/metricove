import { apiRequest } from '#lib/api-client';
import type { AvailableModule } from '#lib/app-shell';
import { buildQuickCreateGroups, quickCreateRegistry } from '#lib/navigation';
import { formatNumber } from '#lib/number-format';
import type { QuickAddResult, QuickAddTarget } from '#lib/quick-add';

export type QuickAddParsed = Extract<QuickAddResult, { target: QuickAddTarget }>;
export type PreviewRow = { label: string; value: string };

const weekdays: Record<string, number> = {
	sunday: 0, monday: 1, tuesday: 2, wednesday: 3, thursday: 4, friday: 5, saturday: 6,
	sonntag: 0, montag: 1, dienstag: 2, mittwoch: 3, donnerstag: 4, freitag: 5, samstag: 6
};

export const quickAddTargetLabels: Record<QuickAddTarget, string> = {
	'shopping-item': 'Shopping item',
	'meter-reading': 'Meter reading',
	'odometer-reading': 'Odometer reading',
	task: 'Task',
	note: 'Note'
};

/** Targets the member may create in enabled modules, using the same rules as the "New" menu. */
export function allowedQuickAddTargets(modules: AvailableModule[], isAdmin: boolean): Set<string> {
	const allowed = new Set<string>();
	for (const group of buildQuickCreateGroups(modules, isAdmin, '/')) {
		for (const action of group.actions) allowed.add(action.id);
	}
	return allowed;
}

/** The next occurrence of a weekday, never today, as a local calendar date (YYYY-MM-DD). */
export function nextWeekday(name: string, from: Date = new Date()): string | null {
	const target = weekdays[name.toLowerCase()];
	if (target === undefined) return null;
	const date = new Date(from.getFullYear(), from.getMonth(), from.getDate());
	date.setDate(date.getDate() + (((target - date.getDay() + 6) % 7) + 1));
	const pad = (value: number): string => String(value).padStart(2, '0');
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

export function quickAddPreview(parsed: QuickAddParsed, now: Date = new Date()): PreviewRow[] {
	const fields = parsed.fields;
	if (parsed.target === 'shopping-item') {
		return [
			{ label: 'Name', value: fields.name },
			{ label: 'Quantity', value: [fields.quantity && formatNumber(fields.quantity), fields.unit].filter(Boolean).join(' ') }
		];
	}
	if (parsed.target === 'task') {
		return [
			{ label: 'Title', value: fields.title },
			{ label: 'Due', value: nextWeekday(fields.due, now) ?? fields.due }
		];
	}
	if (parsed.target === 'note') return [{ label: 'Title', value: fields.title }];
	return [{ label: 'Value', value: formatNumber(fields.value) }];
}

export function quickAddFormHref(target: QuickAddTarget): string {
	return quickCreateRegistry.find((action) => action.id === target)?.href ?? '/';
}

/** The module page that shows a record saved through quick add. */
export function quickAddModuleHref(target: QuickAddTarget): string {
	return quickAddFormHref(target).split('?')[0];
}

/** Readings need a meter or vehicle choice, so they open the prefilled form instead of saving directly. */
export const quickAddSavesDirectly = (target: QuickAddTarget): boolean => target === 'shopping-item' || target === 'task' || target === 'note';

/** Saves through the normal module API, so every permission and validation rule still applies. */
export async function saveQuickAdd(parsed: QuickAddParsed, now: Date = new Date()): Promise<void> {
	const fields = parsed.fields;
	if (parsed.target === 'shopping-item') {
		const { lists } = await apiRequest<{ lists: { id: number; can_add_items: boolean }[] }>('/api/shopping/lists');
		const list = lists.find((candidate) => candidate.can_add_items);
		if (!list) throw new Error('No shopping list is available for adding items.');
		await apiRequest(`/api/shopping/lists/${list.id}/items`, 'POST', {
			name: fields.name,
			quantity: fields.quantity || null,
			unit: fields.unit || null
		});
		return;
	}
	if (parsed.target === 'task') {
		const day = nextWeekday(fields.due, now);
		const dueAt = day ? new Date(`${day}T09:00:00`).toISOString() : null;
		await apiRequest('/api/tasks', 'POST', {
			title: fields.title,
			due_at: dueAt,
			priority: 'medium',
			timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'
		});
		return;
	}
	if (parsed.target === 'note') {
		await apiRequest('/api/notes', 'POST', { title: fields.title, body: '' });
		return;
	}
	throw new Error('This quick add opens the form.');
}
