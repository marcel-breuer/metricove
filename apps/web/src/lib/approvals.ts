import { apiRequest } from '#lib/api-client';
import { formatNumber } from '#lib/number-format';

export const approvalFieldLabels: Record<string, string> = {
	name: 'Name', quantity: 'Quantity', ingredients: 'Ingredients', servings: 'Servings', description: 'Description',
	recipe_id: 'Recipe', tracker_id: 'Tracker', schema_version: 'Tracker schema version', recorded_at: 'Recorded at',
	vehicle_id: 'Vehicle', reading_id: 'Reading', reading_date: 'Date', meter_id: 'Meter', list_id: 'Shopping list',
	item_id: 'Item', slot_id: 'Meal plan slot', task_id: 'Task', widget_id: 'Analytics widget', transaction_id: 'Transaction',
	finance_category_id: 'Finance category', expected_version: 'Record version', quantity_delta: 'Quantity change',
	category_id: 'Finance category', budget_id: 'Finance budget', entry_id: 'Recurring entry', amount: 'Amount', currency: 'Currency',
	period_start: 'Period start', period_end: 'Period end', frequency: 'Frequency', starts_on: 'Starts on', next_due_on: 'Next due date', ends_on: 'Ends on',
	is_active: 'Active', meter_type: 'Meter type', alert_threshold: 'Alert threshold', make: 'Make', model: 'Model', model_year: 'Model year',
	fuel_type: 'Fuel type', odometer_unit: 'Odometer unit', title: 'Title', service_type: 'Service type', occurred_on: 'Occurred on',
	odometer_value: 'Odometer value', provider: 'Provider', coverage_type: 'Coverage type', valid_from: 'Valid from', valid_until: 'Valid until',
	fields: 'Fields', label: 'Field name', type: 'Data type', unit: 'Unit', is_required: 'Required field', minimum: 'Minimum', maximum: 'Maximum', visibility: 'Visibility',
	best_before_on: 'Best-before date', planned_for: 'Planned for', dish_type: 'Dish type', dish_name: 'Dish',
	meal_type: 'Meal', metric_key: 'Metric', range_key: 'Time range', chart_type: 'Chart type', preparation_minutes: 'Preparation minutes',
	recurrence_frequency: 'Recurrence', recurrence_interval: 'Recurrence interval', assignee_id: 'Assignee',
	record_id: 'Record', cost_id: 'Cost entry', completed: 'Completed', due_at: 'Due', item_ids: 'Item order', week_start: 'Week starting',
	reminder_lead_minutes: 'Reminder lead time (minutes)'
};

const approvalNumberFields = new Set([
	'advance_payment_monthly', 'alert_threshold', 'amount', 'base_fee_monthly', 'end_soc', 'fuel_liters', 'fuel_odometer_value',
	'fuel_unit_price', 'kwh', 'maximum', 'min_quantity', 'minimum', 'odometer', 'odometer_value', 'preparation_minutes', 'quantity',
	'quantity_delta', 'recurrence_interval', 'reminder_lead_minutes', 'servings', 'start_soc', 'total_cost', 'unit_price', 'value'
]);

/** Localize known numeric fields only, so ids, versions and model years stay unchanged. */
export function approvalDetailText(key: string, value: unknown): string {
	if (approvalNumberFields.has(key) && (typeof value === 'number' || typeof value === 'string')) return formatNumber(value);
	return typeof value === 'string' ? value : JSON.stringify(value);
}

export type ApprovalAction = {
	id: string;
	action: string;
	state: string;
	details?: Record<string, unknown>;
	summary?: unknown;
	token_name: string;
	expires_at: string;
	meter?: string;
	reading_date?: string;
	value?: string | number;
	unit?: string;
	note?: string | null;
};
export type BulkStatus = 'approved' | 'rejected' | 'not_found' | 'disabled' | 'unavailable' | 'forbidden' | 'invalid';
export type BulkResult = { id: string; status: BulkStatus };

/** Pending previews that the owner can still decide; approved ones wait for the client. */
export function decidable(actions: ApprovalAction[]): ApprovalAction[] {
	return actions.filter((action) => action.state === 'pending');
}

export async function fetchApprovals(): Promise<ApprovalAction[]> {
	const result = await apiRequest<{ actions: ApprovalAction[] }>('/api/profile/mcp');
	return result.actions;
}

export async function decideApprovals(ids: string[], decision: 'approve' | 'reject'): Promise<BulkResult[]> {
	const result = await apiRequest<{ results: BulkResult[] }>('/api/profile/mcp/actions/bulk', 'POST', { decision, preview_ids: ids });
	return result.results;
}

/** Splits a bulk response into the number that worked and the ids that need attention. */
export function summarizeBulk(results: BulkResult[]): { done: number; failed: BulkResult[] } {
	const failed = results.filter((result) => result.status !== 'approved' && result.status !== 'rejected');
	return { done: results.length - failed.length, failed };
}
