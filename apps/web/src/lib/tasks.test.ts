import { describe, expect, it } from 'bun:test';
import { DEFAULT_TASK_FILTERS, taskFilterPreset, taskFiltersForPreset, taskFiltersFromSearchParams, taskFiltersToQuery, visibleTaskAssignees } from './tasks';

describe('visibleTaskAssignees', () => {
	it('uses only assignees in the authorized task list and removes duplicates', () => {
		expect(
			visibleTaskAssignees([
				{ assignee: { id: 7, name: 'Jordan' } },
				{ assignee: null },
				{ assignee: { id: 7, name: 'Jordan' } },
				{ assignee: { id: 9, name: 'Sam' } }
			])
		).toEqual([
			{ id: 7, name: 'Jordan' },
			{ id: 9, name: 'Sam' }
		]);
	});
});

describe('task filter URL state', () => {
	it('maps the quick presets to API filter parameters', () => {
		expect(taskFiltersToQuery(taskFiltersForPreset('mine', '42'))).toBe('assignee_id=42');
		expect(taskFiltersToQuery(taskFiltersForPreset('today', '42', 'Europe/Berlin'))).toBe('due=today&timezone=Europe%2FBerlin');
		expect(taskFiltersToQuery(taskFiltersForPreset('overdue', '42'))).toBe('due=overdue');
		expect(taskFiltersToQuery(taskFiltersForPreset('all', '42'))).toBe('status=all');
	});

	it('roundtrips valid filters and marks only exact presets as selected', () => {
		const filters = taskFiltersFromSearchParams(new URLSearchParams('status=all&priority=high&due=overdue&assignee_id=42&sort=assignee'));
		expect(taskFiltersToQuery(filters)).toBe('status=all&priority=high&due=overdue&assignee_id=42&sort=assignee');
		expect(taskFilterPreset(filters, '42')).toBeNull();
		expect(taskFilterPreset(taskFiltersForPreset('mine', '42'), '42')).toBe('mine');
		expect(taskFiltersToQuery(taskFiltersFromSearchParams(new URLSearchParams('status=invalid&assignee_id=0')))).toBe('');
		expect(DEFAULT_TASK_FILTERS.status).toBe('open');
	});
});
