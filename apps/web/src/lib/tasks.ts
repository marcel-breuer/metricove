export type TaskPriority = 'low' | 'medium' | 'high';
export type TaskFrequency = 'daily' | 'weekly' | 'monthly' | 'yearly';
export type TaskVisibility = 'private' | 'household';

export type TaskChecklistItem = {
	id: number;
	title: string;
	position: number;
	due_at: string | null;
	reminder_lead_minutes: number;
	is_completed: boolean;
	completed_by: string | null;
	completed_at: string | null;
};

export type HouseholdTask = {
	id: number;
	title: string;
	description: string | null;
	due_at: string | null;
	timezone: string;
	priority: TaskPriority;
	recurrence_frequency: TaskFrequency | null;
	recurrence_interval: number;
	visibility: TaskVisibility;
	is_completed: boolean;
	completed_at: string | null;
	occurrence_number: number;
	version: number;
	assignee: { id: number; name: string } | null;
	can_edit: boolean;
	can_edit_checklist: boolean;
	can_complete: boolean;
	checklist_items: TaskChecklistItem[];
};

export type TaskAssignee = { id: number; name: string };

export type TaskFilters = {
	status: 'open' | 'completed' | 'all';
	priority: 'all' | TaskPriority;
	due: 'all' | 'today' | 'overdue' | 'upcoming' | 'none';
	assigneeId: string;
	sort: 'due_at' | 'priority' | 'assignee';
	timezone: string;
};

export type TaskFilterPreset = 'mine' | 'today' | 'overdue' | 'all';

export const DEFAULT_TASK_FILTERS: TaskFilters = {
	status: 'open', priority: 'all', due: 'all', assigneeId: '', sort: 'due_at', timezone: 'UTC'
};

function localTimezone(): string {
	return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
}

function validTimezone(value: string | null): string {
	if (!value) return localTimezone();
	try {
		Intl.DateTimeFormat('en', { timeZone: value });
		return value;
	} catch {
		return localTimezone();
	}
}

export function taskFiltersFromSearchParams(params: Pick<URLSearchParams, 'get'>): TaskFilters {
	const status = params.get('status');
	const priority = params.get('priority');
	const due = params.get('due');
	const sort = params.get('sort');
	return {
		status: status === 'completed' || status === 'all' ? status : 'open',
		priority: priority === 'low' || priority === 'medium' || priority === 'high' ? priority : 'all',
		due: due === 'today' || due === 'overdue' || due === 'upcoming' || due === 'none' ? due : 'all',
		assigneeId: /^[1-9]\d*$/.test(params.get('assignee_id') ?? '') ? params.get('assignee_id')! : '',
		sort: sort === 'priority' || sort === 'assignee' ? sort : 'due_at',
		timezone: validTimezone(params.get('timezone'))
	};
}

export function taskFiltersToQuery(filters: TaskFilters): string {
	const params = new URLSearchParams();
	if (filters.status !== 'open') params.set('status', filters.status);
	if (filters.priority !== 'all') params.set('priority', filters.priority);
	if (filters.due !== 'all') params.set('due', filters.due);
	if (filters.assigneeId) params.set('assignee_id', filters.assigneeId);
	if (filters.sort !== 'due_at') params.set('sort', filters.sort);
	if (filters.due === 'today') params.set('timezone', filters.timezone || localTimezone());
	return params.toString();
}

export function taskFiltersForPreset(preset: TaskFilterPreset, userId: string, timezone = localTimezone()): TaskFilters {
	const filters = { ...DEFAULT_TASK_FILTERS, timezone };
	if (preset === 'mine') filters.assigneeId = userId;
	if (preset === 'today') filters.due = 'today';
	if (preset === 'overdue') filters.due = 'overdue';
	if (preset === 'all') filters.status = 'all';
	return filters;
}

export function taskFilterPreset(filters: TaskFilters, userId: string): TaskFilterPreset | null {
	for (const preset of ['mine', 'today', 'overdue', 'all'] as const) {
		const expected = taskFiltersForPreset(preset, userId, filters.timezone);
		if (taskFiltersToQuery(filters) === taskFiltersToQuery(expected)) return preset;
	}
	return null;
}

/** Extract filter choices from a task list the API has already authorized for the current member. */
export function visibleTaskAssignees(tasks: Pick<HouseholdTask, 'assignee'>[]): TaskAssignee[] {
	const options = new Map<number, TaskAssignee>();
	for (const task of tasks) {
		if (task.assignee) options.set(task.assignee.id, task.assignee);
	}
	return [...options.values()];
}

export type TaskCompletion = {
	id: number;
	occurrence_number: number;
	completed_by: string | null;
	completed_at: string;
	checklist_items: Array<{ title: string; is_completed: boolean; completed_by: string | null; completed_at: string | null }>;
};

export type TasksResponse = {
	tasks?: HouseholdTask[];
	task?: HouseholdTask;
	assignees?: TaskAssignee[];
	completions?: TaskCompletion[];
	message?: string;
	errors?: Record<string, string[]>;
};
