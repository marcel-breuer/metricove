import { beforeEach, describe, expect, it, mock } from 'bun:test';
import type { AvailableModule } from '#lib/app-shell';

const calls: { path: string; method?: string; body?: object }[] = [];
let lists: { id: number; can_add_items: boolean }[] = [];
mock.module('#lib/api-client', () => ({
	apiRequest: async (path: string, method?: string, body?: object) => {
		calls.push({ path, method, body });
		return { lists };
	}
}));

const actions = await import('./quick-add-actions');

const moduleWith = (key: string, create: boolean, view = true): AvailableModule =>
	({ key, capabilities: { view, create, edit: false, manage: false } }) as unknown as AvailableModule;

beforeEach(() => {
	calls.length = 0;
	lists = [{ id: 3, can_add_items: false }, { id: 7, can_add_items: true }];
});

describe('quick add actions', () => {
	it('resolves the next weekday and never today', () => {
		const wednesday = new Date(2026, 9, 21); // 2026-10-21 is a Wednesday
		expect(actions.nextWeekday('friday', wednesday)).toBe('2026-10-23');
		expect(actions.nextWeekday('Mittwoch', wednesday)).toBe('2026-10-28');
		expect(actions.nextWeekday('someday', wednesday)).toBeNull();
	});

	it('offers only targets the member can create in enabled modules', () => {
		const modules = [moduleWith('tasks', true), moduleWith('notes', false), moduleWith('shopping', true, false)];
		const allowed = actions.allowedQuickAddTargets(modules, false);
		expect(allowed.has('task')).toBe(true);
		expect(allowed.has('note')).toBe(false);
		expect(allowed.has('shopping-item')).toBe(false);
		expect(allowed.has('meter-reading')).toBe(false);
	});

	it('saves a shopping item to the first list the member can add to', async () => {
		await actions.saveQuickAdd({ target: 'shopping-item', fields: { name: 'milk', quantity: '2', unit: 'l' }, confidence: 1 });
		expect(calls[1]).toEqual({ path: '/api/shopping/lists/7/items', method: 'POST', body: { name: 'milk', quantity: '2', unit: 'l' } });
	});

	it('refuses to save a shopping item when no list accepts items', async () => {
		lists = [{ id: 3, can_add_items: false }];
		await expect(actions.saveQuickAdd({ target: 'shopping-item', fields: { name: 'milk', quantity: '2', unit: 'l' }, confidence: 1 })).rejects.toThrow();
		expect(calls).toHaveLength(1);
	});

	it('creates a task due on the next matching weekday', async () => {
		await actions.saveQuickAdd({ target: 'task', fields: { title: 'take out bins', due: 'friday' }, confidence: 1 }, new Date(2026, 9, 21));
		const body = calls[0].body as { title: string; due_at: string; priority: string };
		expect(calls[0].path).toBe('/api/tasks');
		expect(body.title).toBe('take out bins');
		expect(new Date(body.due_at).getDate()).toBe(23);
		expect(body.priority).toBe('medium');
	});

	it('opens the form for readings instead of saving', () => {
		expect(actions.quickAddSavesDirectly('meter-reading')).toBe(false);
		expect(actions.quickAddSavesDirectly('note')).toBe(true);
		expect(actions.quickAddFormHref('odometer-reading')).toBe('/modules/vehicles?new=odometer');
		expect(actions.quickAddModuleHref('task')).toBe('/modules/tasks');
	});
});
