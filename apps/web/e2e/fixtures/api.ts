import type { Page } from '@playwright/test';

export async function mockApi(page: Page): Promise<void> {
	await page.route('**/api/**', async (route) => {
		const url = new URL(route.request().url());
		const path = url.pathname;
		if (url.pathname.endsWith('/setup/status')) {
			await route.fulfill({ json: { setup_required: false } });
			return;
		}
		if (path.endsWith('/auth/session')) {
			await route.fulfill({ json: { user: { id: 1, name: 'Test User', email: 'test@example.com', is_admin: true, language: 'en', number_locale: 'en-US', default_currency: 'USD', currency_display: 'code', monthly_digest_enabled: false }, household: { measurement_units: [] } } });
			return;
		}
		if (path === '/api/modules') {
			await route.fulfill({ json: { available_modules: ['shopping', 'tasks', 'notes'].map((key) => ({ key, enabled: true, capabilities: { view: true, create: true, edit: true, manage: true } })) } });
			return;
		}
		if (path === '/api/shopping/lists') {
			await route.fulfill({ json: { lists: [{ id: 1, name: 'Weekly groceries', visibility: 'household', is_private: false, version: 1, item_count: 1, open_item_count: 1, can_edit: true, can_add_items: true, created_at: null, updated_at: null }], items: [{ id: 1, name: 'Apples', quantity: '4', unit: null, sort_order: 1, is_checked: false, checked_at: null, checked_by: null, pantry_received: false, version: 1, can_edit: true, created_at: null, updated_at: null }] } });
			return;
		}
		if (path === '/api/tasks') {
			await route.fulfill({ json: { tasks: [{ id: 1, title: 'Water the plants', description: null, due_at: null, timezone: 'UTC', priority: 'medium', recurrence_frequency: null, recurrence_interval: 1, visibility: 'private', is_completed: false, completed_at: null, occurrence_number: 1, version: 1, assignee: null, can_edit: true, can_edit_checklist: true, can_complete: true, checklist_items: [] }] } });
			return;
		}
		if (path === '/api/notes/folders') {
			await route.fulfill({ json: { folders: [] } });
			return;
		}
		if (path === '/api/notes') {
			await route.fulfill({ json: { notes: [{ id: 1, title: 'Pantry inventory', body: 'Check pantry', tags: [], visibility: 'private', version: 1, updated_at: null }], pagination: { current_page: 1, last_page: 1, per_page: 20, total: 1 } } });
			return;
		}
		if (path === '/api/reminders') {
			await route.fulfill({ json: { reminders: [] } });
			return;
		}
		if (path === '/api/reminders/preferences') {
			await route.fulfill({ json: { preferences: {} } });
			return;
		}
		if (path === '/api/automations') {
			await route.fulfill({ json: { rules: [{ id: 1, name: 'Weekly task reminder', visibility: 'private', trigger: 'task_completed', action: 'create_notification', owner_user_id: 1, enabled: true, can_manage: true, subject_id: null, trigger_threshold: null, shopping_list_id: null, action_text: null, last_run: null }], meta: { current_page: 1, last_page: 1 } } });
			return;
		}
		if (path === '/api/profile/mcp') {
			await route.fulfill({ json: { endpoint: 'https://example.test/mcp', allowed_scopes: [], module_permissions: {}, tokens: [], actions: [] } });
			return;
		}
		if (path === '/api/notifications/preferences') {
			await route.fulfill({ json: { preferences: { reminder: 'in_app', task_due: 'in_app', task_assigned: 'in_app', mcp_approval: 'in_app' } } });
			return;
		}
		if (path === '/api/tasks/assignees') {
			await route.fulfill({ json: { assignees: [{ id: 1, name: 'Test User' }] } });
			return;
		}
		if (path === '/api/approvals') {
			await route.fulfill({ json: [] });
			return;
		}
		if (path === '/api/notifications/unread-count') {
			await route.fulfill({ json: { unread_count: 0 } });
			return;
		}
		if (path === '/api/ai/assistant') {
			await route.fulfill({ json: { available: false } });
			return;
		}
		if (path === '/api/search/recent') {
			await route.fulfill({ json: { results: [{ type: 'tasks', title: 'Weekly groceries', url: '/modules/tasks' }] } });
			return;
		}
		if (path === '/api/search') {
			const query = url.searchParams.get('q');
			await route.fulfill({ json: { results: query === 'groceries' ? [{ type: 'tasks', title: 'Weekly groceries', url: '/modules/tasks' }] : [] } });
			return;
		}
		if (path === '/api/dashboard/today') {
			await route.fulfill({ json: { date: '2026-12-21', first_run: false, onboarding_modules: [], cards: { due: { tasks: [{ id: 1, title: 'Water the plants', description: null, due_at: '2026-12-21T09:00:00Z', timezone: 'UTC', priority: 'medium', recurrence_frequency: null, recurrence_interval: 1, visibility: 'private', is_completed: false, completed_at: null, occurrence_number: 1, version: 1, assignee: null, can_edit: true, can_edit_checklist: true, can_complete: true, checklist_items: [], due_state: 'today' }], reminders: [] } } } });
			return;
		}
		if (path === '/api/onboarding') {
			await route.fulfill({ json: { dismissed: true, steps: [] } });
			return;
		}
		if (path === '/api/profile/today-layout') {
			await route.fulfill({ json: { layout: [] } });
			return;
		}
		if (path === '/api/profile') {
			await route.fulfill({ json: { user: { id: 1, name: 'Test User', email: 'test@example.com', language: 'en' } } });
			return;
		}
		await route.fulfill({ json: {} });
	});
}
