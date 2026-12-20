import { apiRequest } from '#lib/api-client';
import type { PantryItemsResponse } from '#lib/pantry';
import type { ShoppingList } from '#lib/shopping';
import type { HouseholdTask } from '#lib/tasks';
import type { UtilityMeter } from '#lib/utilities';
import type { Vehicle } from '#lib/vehicles';

export const triggerLabels = {
	pantry_low: 'Pantry item below minimum',
	meter_overdue: 'Meter reading overdue',
	vehicle_service: 'Vehicle service interval reached',
	task_completed: 'Task completed'
};

export const actionLabels = {
	add_shopping_item: 'Add a shopping item',
	create_task: 'Create a private task',
	create_notification: 'Send me an in-app notification'
};

export const resultLabels = { succeeded: 'Succeeded', skipped: 'Skipped', failed: 'Failed' };
export const runErrorLabels = {
	access_unavailable: 'A required record, module or permission is unavailable.',
	action_rejected: 'The action rejected the current data.',
	execution_failed: 'The action could not be completed.'
};

export type Trigger = keyof typeof triggerLabels;
export type Action = keyof typeof actionLabels;
export type Visibility = 'private' | 'household';
export type AutomationRun = {
	id: number;
	ran_at: string;
	result: keyof typeof resultLabels;
	error: keyof typeof runErrorLabels | null;
};

export type RuleForm = {
	name: string;
	visibility: Visibility;
	trigger: Trigger;
	subject_id: number | null;
	trigger_threshold: number | null;
	action: Action;
	shopping_list_id: number | null;
	action_text: string | null;
};

type RuleSummary = Pick<RuleForm, 'name' | 'visibility' | 'trigger' | 'action'> & {
	id: number;
	owner_user_id: number;
	enabled: boolean;
};

export type OwnedRule = RuleSummary & RuleForm & { can_manage: true; last_run: AutomationRun | null };
export type AutomationRule = OwnedRule | (RuleSummary & { can_manage: false });

type Subject = { id: number; name: string; visibility: Visibility; unit?: string };

export async function fetchSubjects(trigger: Trigger): Promise<Subject[]> {
	switch (trigger) {
		case 'pantry_low': {
			const { items } = await apiRequest<PantryItemsResponse>('/api/pantry');
			return items.filter((item) => item.min_quantity !== null);
		}
		case 'meter_overdue':
			return (await apiRequest<{ meters: UtilityMeter[] }>('/api/utilities/meters')).meters;
		case 'vehicle_service': {
			const { vehicles } = await apiRequest<{ vehicles: Vehicle[] }>('/api/vehicles');
			return vehicles.map((vehicle) => ({ ...vehicle, unit: vehicle.odometer_unit }));
		}
		case 'task_completed': {
			const { tasks } = await apiRequest<{ tasks: HouseholdTask[] }>('/api/tasks?status=all');
			return tasks.map((task) => ({ id: task.id, name: task.title, visibility: task.visibility }));
		}
	}
}

export async function fetchDestinations() {
	const { lists } = await apiRequest<{ lists: ShoppingList[] }>('/api/shopping/lists');
	return lists.filter((list) => list.can_add_items);
}

export function fetchRules(page: number) {
	return apiRequest<{ rules: AutomationRule[]; meta: { current_page: number; last_page: number } }>(`/api/automations?page=${page}`);
}

export function saveRule(form: RuleForm, id?: number) {
	const payload = {
		...form,
		name: form.name.trim(),
		action_text: form.action_text?.trim() || null,
		trigger_threshold: form.trigger === 'meter_overdue' || form.trigger === 'vehicle_service' ? form.trigger_threshold : null,
		shopping_list_id: form.action === 'add_shopping_item' ? form.shopping_list_id : null
	};
	return apiRequest<{ rule: OwnedRule }>(id === undefined ? '/api/automations' : `/api/automations/${id}`, id === undefined ? 'POST' : 'PUT', payload);
}

export function toggleRule(rule: OwnedRule) {
	return apiRequest<{ rule: OwnedRule }>(`/api/automations/${rule.id}/enabled`, 'PATCH', { enabled: !rule.enabled });
}

export function deleteRule(id: number) {
	return apiRequest<{ deleted: boolean }>(`/api/automations/${id}`, 'DELETE');
}

export function fetchHistory(id: number) {
	return apiRequest<{ runs: AutomationRun[] }>(`/api/automations/${id}/runs`);
}
