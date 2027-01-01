<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import RowActions from '#lib/ui/RowActions.svelte';
	import TaskCheck from '#lib/ui/TaskCheck.svelte';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import SlidersHorizontal from '@lucide/svelte/icons/sliders-horizontal';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Markdown from '#lib/ui/Markdown.svelte';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import { afterNavigate, goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext } from 'svelte';
	import { get } from 'svelte/store';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { formatDate, formatDateTime, t } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import { defaultVisibility } from '#lib/visibility-default';
	import { OFFLINE_SYNCED_EVENT, isNetworkFailure, pendingChanges, queueChange, readSnapshot, saveSnapshot } from '#lib/offline';
	import Button from '#lib/ui/Button.svelte';
	import { swipeActions } from '#lib/list-interactions';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import FilterChips from '#lib/ui/FilterChips.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { DEFAULT_TASK_FILTERS, taskFilterPreset, taskFiltersForPreset, taskFiltersFromSearchParams, taskFiltersToQuery, visibleTaskAssignees, type HouseholdTask, type TaskAssignee, type TaskChecklistItem, type TaskCompletion, type TaskFilterPreset, type TaskFilters, type TasksResponse } from '#lib/tasks';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'tasks'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canManage = $derived(access?.capabilities.manage ?? false);
	const canCreateShared = $derived(shell.currentUser?.is_admin === true && canManage);
	const createRequested = $derived(page.url.searchParams.get('new') === 'task');
	const canAssign = $derived(canManage);

	let tasks = $state<HouseholdTask[]>([]);
	let assignees = $state<TaskAssignee[]>([]);
	let visibleAssignees = $state<TaskAssignee[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let loadError = $state('');
	let historyLoading = $state<Record<number, boolean>>({});
	let historyErrors = $state<Record<number, boolean>>({});
	let error = $state('');
	let message = $state('');
	const initialTaskFilters = taskFiltersFromSearchParams(new URLSearchParams(page.url.searchParams.toString()));
	let taskFilters = $state<TaskFilters>(initialTaskFilters);
	let lastFilterQuery = taskFiltersToQuery(initialTaskFilters);
	const activePreset = $derived(taskFilterPreset(taskFilters, String(shell.currentUser?.id ?? '')));
	const hasActiveTaskFilters = $derived(taskFiltersToQuery(taskFilters) !== '');
	const presetOptions = $derived([
		{ value: 'mine', label: 'Mine', disabled: !shell.currentUser },
		{ value: 'today', label: 'Today' },
		{ value: 'overdue', label: 'Overdue' },
		{ value: 'all', label: 'All' }
	]);
	let editing = $state<HouseholdTask | null>(null);
	let formOpen = $state(false);
	let deleteTarget = $state<HouseholdTask | null>(null);
	let deleteOpen = $state(false);
	let title = $state('');
	let description = $state('');
	let dueInput = $state('');
	let priority = $state<'low' | 'medium' | 'high'>('medium');
	let assigneeId = $state('');
	let taskTimezone = $state(Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC');
	let visibility = $state<'private' | 'household'>('private');
	let visibilityChosen = $state(false);
	$effect(() => {
		if (formOpen && !editing && !visibilityChosen) visibility = defaultVisibility(canCreateShared);
	});
	let frequency = $state<'none' | 'daily' | 'weekly' | 'monthly' | 'yearly'>('none');
	let interval = $state('1');
	let historyOpen = $state<number | null>(null);
	let histories = $state<Record<number, TaskCompletion[]>>({});
	let checklistOpenId = $state<number | null>(null);
	let descriptionOpenId = $state<number | null>(null);
	let filtersOpen = $state(false);
	let checklistTitle = $state('');
	let checklistDueInput = $state('');
	let checklistLead = $state('0');
	let editingChecklistItemId = $state<number | null>(null);
	let checklistEditTitle = $state('');
	let checklistEditDueInput = $state('');
	let checklistEditLead = $state('0');
	let checklistDeleteTarget = $state<{ task: HouseholdTask; item: TaskChecklistItem } | null>(null);
	let checklistDeleteOpen = $state(false);

	afterNavigate(() => {
		const nextFilters = taskFiltersFromSearchParams(page.url.searchParams);
		const nextQuery = taskFiltersToQuery(nextFilters);
		if (nextQuery === lastFilterQuery) return;
		lastFilterQuery = nextQuery;
		taskFilters = nextFilters;
		void loadTasks();
	});

	$effect(() => {
		if (!createRequested || (!canCreate && !canCreateShared)) return;
		resetForm();
		formOpen = true;
		void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
	});

	$effect(() => {
		if (!shell.loading && canView) {
			void loadTasks();
			if (canAssign) void loadAssignees();
		} else if (!shell.loading) loading = false;
	});

	$effect(() => {
		const reload = () => void loadTasks();
		window.addEventListener(OFFLINE_SYNCED_EVENT, reload);
		return () => window.removeEventListener(OFFLINE_SYNCED_EVENT, reload);
	});

	/** Shows the last unfiltered task list this device saw, with completions still waiting to sync applied. */
	async function showSavedTasks(): Promise<boolean> {
		if (!shell.currentUser) return false;
		const saved = await readSnapshot<HouseholdTask[]>(shell.currentUser.id, 'tasks');
		if (!saved) return false;
		const queued = new Set((await pendingChanges(shell.currentUser.id)).filter((change) => change.kind === 'task-complete').map((change) => change.entityId));
		tasks = saved.map((task) => queued.has(task.id) ? { ...task, is_completed: true } : task);
		message = 'Offline: showing saved data. Changes sync when you are back online.';
		return true;
	}

	async function api<T>(path: string, method = 'GET', body?: object): Promise<T> {
		const headers: Record<string, string> = { Accept: 'application/json' };
		if (method !== 'GET') {
			const token = csrfToken();
			if (!token) throw new Error('Reload this page and try again.');
			headers['X-XSRF-TOKEN'] = token;
			headers['Content-Type'] = 'application/json';
		}
		const response = await fetch(path, {
			method,
			credentials: 'same-origin',
			headers,
			...(body ? { body: JSON.stringify(body) } : {})
		});
		if (response.status === 401) {
			await goto('/login');
			throw new Error('Your session has expired.');
		}
		const result = (await response.json()) as T & ApiResponse;
		if (!response.ok) throw new Error(firstError(result) || result.message || 'Tasks could not complete that request.');
		return result as T;
	}

	async function loadTasks(): Promise<void> {
		loading = true;
		loadError = '';
		const query = taskFiltersToQuery(taskFilters);
		try {
			const result = await api<TasksResponse>('/api/tasks' + (query ? '?' + query : ''));
			tasks = result.tasks ?? [];
			if (shell.currentUser && !query) await saveSnapshot(shell.currentUser.id, 'tasks', tasks);
			if (!taskFilters.assigneeId) visibleAssignees = visibleTaskAssignees(tasks);
		} catch (cause) {
			if (!(isNetworkFailure(cause) && await showSavedTasks())) loadError = 'Tasks could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function loadAssignees(): Promise<void> {
		try {
			const result = await api<TasksResponse>('/api/tasks/assignees');
			assignees = result.assignees ?? [];
		} catch {
			assignees = [];
		}
	}

	function resetForm(): void {
		formOpen = false;
		error = '';
		editing = null;
		title = '';
		description = '';
		dueInput = '';
		priority = 'medium';
		assigneeId = '';
		taskTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
		visibility = defaultVisibility(canCreateShared);
		visibilityChosen = false;
		frequency = 'none';
		interval = '1';
	}

	function editTask(task: HouseholdTask): void {
		formOpen = true;
		editing = task;
		title = task.title;
		description = task.description ?? '';
		dueInput = task.due_at ? dateToLocalInput(task.due_at) : '';
		priority = task.priority;
		assigneeId = task.assignee ? String(task.assignee.id) : '';
		taskTimezone = task.timezone;
		visibility = task.visibility;
		frequency = task.recurrence_frequency ?? 'none';
		interval = String(task.recurrence_interval);
		message = '';
		error = '';
	}

	function dateToLocalInput(value: string): string {
		const date = new Date(value);
		const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
		return local.toISOString().slice(0, 16);
	}

	async function saveTask(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		error = '';
		message = '';
		saving = true;
		const payload = {
			title,
			description: description.trim() || null,
			due_at: dueInput ? new Date(dueInput).toISOString() : null,
			timezone: taskTimezone,
			priority,
			assignee_id: assigneeId ? Number(assigneeId) : null,
			recurrence_frequency: frequency === 'none' ? null : frequency,
			recurrence_interval: frequency === 'none' ? 1 : Number(interval),
			...(!editing ? { visibility: canCreateShared ? visibility : 'private' } : {}),
			...(editing ? { expected_version: editing.version } : {})
		};
		try {
			const result = await api<TasksResponse>(editing ? '/api/tasks/' + editing.id : '/api/tasks', editing ? 'PATCH' : 'POST', payload);
			message = editing ? 'Task updated.' : 'Task created.';
			resetForm();
			await loadTasks();
			if (result.task) await loadHistory(result.task.id, true);
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The task could not be saved.';
		} finally {
			saving = false;
		}
	}

	async function completeTask(task: HouseholdTask): Promise<void> {
		error = '';
		message = '';
		try {
			await api<TasksResponse>('/api/tasks/' + task.id + '/complete', 'POST', { expected_version: task.version });
			message = task.recurrence_frequency ? 'Task occurrence completed. The next one is scheduled.' : 'Task completed.';
			await loadTasks();
			if (historyOpen === task.id) await loadHistory(task.id, true);
		} catch (cause) {
			if (isNetworkFailure(cause) && shell.currentUser) {
				await queueChange({
					accountId: shell.currentUser.id,
					kind: 'task-complete',
					entityId: task.id,
					parentId: null,
					label: task.title,
					path: '/api/tasks/' + task.id + '/complete',
					method: 'POST',
					body: { expected_version: task.version }
				});
				tasks = tasks.map((row) => row.id === task.id ? { ...row, is_completed: true } : row);
				message = 'Saved on this device. It syncs when you are back online.';
				return;
			}
			error = cause instanceof Error ? cause.message : 'The task could not be completed.';
			if (error.toLowerCase().includes('changed')) await loadTasks();
		}
	}

	async function addChecklistItem(event: SubmitEvent, task: HouseholdTask): Promise<void> {
		event.preventDefault();
		error = '';
		message = '';
		try {
			await api<TasksResponse>('/api/tasks/' + task.id + '/checklist-items', 'POST', {
				title: checklistTitle,
				due_at: checklistDueInput ? new Date(checklistDueInput).toISOString() : null,
				reminder_lead_minutes: checklistDueInput ? Number(checklistLead) : 0,
				expected_version: task.version
			});
			checklistTitle = '';
			checklistDueInput = '';
			checklistLead = '0';
			message = 'Checklist item added.';
			await loadTasks();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The checklist item could not be added.';
			if (error.toLowerCase().includes('changed')) await loadTasks();
		}
	}

	function editChecklistItem(item: TaskChecklistItem): void {
		editingChecklistItemId = item.id;
		checklistEditTitle = item.title;
		checklistEditDueInput = item.due_at ? dateToLocalInput(item.due_at) : '';
		checklistEditLead = String(item.reminder_lead_minutes);
	}

	async function saveChecklistItem(event: SubmitEvent, task: HouseholdTask, item: TaskChecklistItem): Promise<void> {
		event.preventDefault();
		error = '';
		try {
			await api<TasksResponse>('/api/tasks/' + task.id + '/checklist-items/' + item.id, 'PATCH', {
				title: checklistEditTitle,
				due_at: checklistEditDueInput ? new Date(checklistEditDueInput).toISOString() : null,
				reminder_lead_minutes: checklistEditDueInput ? Number(checklistEditLead) : 0,
				expected_version: task.version
			});
			editingChecklistItemId = null;
			message = 'Checklist item updated.';
			await loadTasks();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The checklist item could not be updated.';
			if (error.toLowerCase().includes('changed')) await loadTasks();
		}
	}

	async function setChecklistItemCompleted(task: HouseholdTask, item: TaskChecklistItem, completed: boolean): Promise<void> {
		error = '';
		message = '';
		try {
			await api<TasksResponse>('/api/tasks/' + task.id + '/checklist-items/' + item.id + '/completion', 'PATCH', {
				completed,
				expected_version: task.version
			});
			message = completed ? 'Checklist item completed.' : 'Checklist item reopened.';
			await loadTasks();
			if (historyOpen === task.id) await loadHistory(task.id, true);
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'Checklist progress could not be updated.';
			if (error.toLowerCase().includes('changed')) await loadTasks();
		}
	}

	async function moveChecklistItem(task: HouseholdTask, item: TaskChecklistItem, direction: -1 | 1): Promise<void> {
		const ordered = [...task.checklist_items].sort((a, b) => a.position - b.position);
		const index = ordered.findIndex((candidate) => candidate.id === item.id);
		const target = index + direction;
		if (index < 0 || target < 0 || target >= ordered.length) return;
		[ordered[index], ordered[target]] = [ordered[target], ordered[index]];
		try {
			await api<TasksResponse>('/api/tasks/' + task.id + '/checklist-items/order', 'PATCH', {
				item_ids: ordered.map((candidate) => candidate.id),
				expected_version: task.version
			});
			await loadTasks();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'Checklist order could not be updated.';
			if (error.toLowerCase().includes('changed')) await loadTasks();
		}
	}

	async function deleteChecklistItem(): Promise<void> {
		if (!checklistDeleteTarget) return;
		const { task, item } = checklistDeleteTarget;
		try {
			await api<TasksResponse>('/api/tasks/' + task.id + '/checklist-items/' + item.id, 'DELETE', { expected_version: task.version });
			checklistDeleteTarget = null;
			checklistDeleteOpen = false;
			message = 'Checklist item deleted.';
			await loadTasks();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The checklist item could not be deleted.';
			if (error.toLowerCase().includes('changed')) await loadTasks();
		}
	}

	async function deleteTask(task: HouseholdTask): Promise<void> {
		error = '';
		message = '';
		try {
			await api<TasksResponse>('/api/tasks/' + task.id, 'DELETE');
			message = 'Task deleted.';
			deleteTarget = null;
			deleteOpen = false;
			if (editing?.id === task.id) resetForm();
			await loadTasks();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The task could not be deleted.';
		}
	}

	async function toggleHistory(task: HouseholdTask): Promise<void> {
		if (historyOpen === task.id) {
			historyOpen = null;
			return;
		}
		historyOpen = task.id;
		await loadHistory(task.id);
	}

	async function loadHistory(taskId: number, force = false): Promise<void> {
		if (!force && (histories[taskId] || historyLoading[taskId])) return;
		historyLoading[taskId] = true;
		historyErrors[taskId] = false;
		try {
			const result = await api<TasksResponse>('/api/tasks/' + taskId + '/history');
			histories = { ...histories, [taskId]: result.completions ?? [] };
		} catch {
			historyErrors[taskId] = true;
		} finally {
			historyLoading[taskId] = false;
		}
	}

	function updateFilters(): void {
		const query = taskFiltersToQuery(taskFilters);
		const url = new URL(page.url.href);
		for (const key of ['status', 'priority', 'due', 'assignee_id', 'sort', 'timezone']) url.searchParams.delete(key);
		for (const [key, value] of new URLSearchParams(query)) url.searchParams.set(key, value);
		lastFilterQuery = query;
		void goto(url.href, { reset: false });
		void loadTasks();
	}

	function selectPreset(preset: string): void {
		if (!['mine', 'today', 'overdue', 'all'].includes(preset)) return;
		const userId = String(shell.currentUser?.id ?? '');
		if (preset === 'mine' && !userId) return;
		taskFilters = taskFiltersForPreset(preset as TaskFilterPreset, userId, Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC');
		updateFilters();
	}

	function clearTaskFilters(): void {
		taskFilters = { ...DEFAULT_TASK_FILTERS, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC' };
		updateFilters();
	}

	function describeRecurrence(task: HouseholdTask): string {
		if (!task.recurrence_frequency) return '';
		const translate = get(t);
		const frequencyLabel = translate(task.recurrence_frequency[0].toUpperCase() + task.recurrence_frequency.slice(1));
		return task.recurrence_interval === 1
			? translate('Repeats {frequency}', { frequency: frequencyLabel })
			: translate('Repeats every {interval} {frequency}', { interval: formatNumber(task.recurrence_interval), frequency: frequencyLabel });
	}

	function taskMetadataLabel(task: HouseholdTask): string {
		const translate = get(t);
		return [
			task.due_at ? `${translate(isOverdue(task) ? 'Overdue' : 'Due')} ${formatDateTime(task.due_at)}` : translate('No due date'),
			task.assignee?.name,
			task.recurrence_frequency ? describeRecurrence(task) : undefined
		].filter(Boolean).join(' · ');
	}

	function isOverdue(task: HouseholdTask): boolean {
		return !task.is_completed && task.due_at !== null && new Date(task.due_at).getTime() < Date.now();
	}
</script>

<svelte:head>
	<title>{$t('Tasks')} · Metricove</title>
	<meta name="description" content={$t('Coordinate private and shared household tasks, owners and repeatable routines.')} />
</svelte:head>

<svelte:window onfocus={updateFilters} />

<div class="space-y-6">
	<PageHeading area="Household" title="Tasks" description={$t('Assign household work, set a due date and keep recurring chores moving.')}>
		{#snippet actions()}
			{#if canCreate || canCreateShared || editing}
				<Button size="medium" variant="primary" onclick={() => { resetForm(); formOpen = true; }}>{$t(ACTION_LABELS.create)}</Button>
			{/if}
		{/snippet}
	</PageHeading>

	{#if error}<Notice tone="error" message={$t(error)} />{/if}
	{#if message}<Notice tone="success" message={$t(message)} />{/if}

	{#if !shell.loading && !canView}
		<Panel>
			<h2 class="text-lg font-semibold text-ink">{$t('Tasks are not available')}</h2>
			<p class="mt-2 text-sm leading-6 text-ink-muted">{$t('Ask a household administrator to enable Tasks and give your account read-only permission.')}</p>
		</Panel>
	{:else}
		{#if canCreate || canCreateShared || editing}
			<Modal bind:open={formOpen} size="wide" title={$t(editing ? 'Edit task' : 'Create task')} description={$t(editing ? 'Keep the next step clear.' : 'A task everyone can understand.')}>
				{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
				<form id="task-form" class="grid gap-x-6 gap-y-5 md:grid-cols-2 lg:grid-cols-4" onsubmit={saveTask}>
				<Label variant="field" class="block gap-0 md:col-span-2 lg:col-span-4">
					<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Task title')}</span>
					<Input variant="soft" required maxlength={180} bind:value={title} placeholder={$t('e.g. Book the car service')} />
				</Label>
				<div class="block md:col-span-2 lg:col-span-4"><Label for="markdown-extra-72554" variant="field" class="gap-0">
					<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Details')}</span>
					</Label><MarkdownEditor id="markdown-extra-72554" maxlength={4000} bind:value={description} rows={6} placeholder={$t('Add the context someone needs to get it done.')} class="resize-y" /></div>
				<Label variant="field" class="block gap-0">
					<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Due date')}</span>
					<Input variant="soft" type="datetime-local" bind:value={dueInput} oninput={() => (taskTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC')} />
				</Label>
				<Label variant="field" class="block gap-0">
					<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Priority')}</span>
					<NativeSelect.Root variant="soft" bind:value={priority}>
						<option value="low">{$t('Low')}</option><option value="medium">{$t('Medium')}</option><option value="high">{$t('High')}</option>
					</NativeSelect.Root>
				</Label>
				{#if canAssign}
					<Label variant="field" class="block gap-0">
						<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Assignee')}</span>
						<NativeSelect.Root variant="soft" bind:value={assigneeId}><option value="">{$t('Unassigned')}</option>{#each assignees as assignee (assignee.id)}<option value={String(assignee.id)}>{assignee.name}</option>{/each}</NativeSelect.Root>
					</Label>
				{/if}
				<Label variant="field" class="block gap-0">
					<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Repeats')}</span>
					<NativeSelect.Root variant="soft" bind:value={frequency}>
						<option value="none">{$t('Does not repeat')}</option><option value="daily">{$t('Daily')}</option><option value="weekly">{$t('Weekly')}</option><option value="monthly">{$t('Monthly')}</option><option value="yearly">{$t('Yearly')}</option>
					</NativeSelect.Root>
				</Label>
				{#if frequency !== 'none'}
					<Label variant="field" class="block gap-0">
						<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Every')}</span>
						<Input variant="soft" type="number" min="1" max="99" bind:value={interval} required />
					</Label>
				{/if}
				{#if canCreateShared && !editing}
						<Label variant="field" class="block gap-0">
						<span class="mb-1.5 block text-sm font-medium text-ink-secondary">{$t('Visibility')}</span>
						<NativeSelect.Root variant="soft" bind:value={visibility} onchange={() => (visibilityChosen = true)}><option value="private">{$t('Private')}</option><option value="household">{$t('Shared with household')}</option></NativeSelect.Root>
					</Label>
				{/if}
				</form>
				{#if !editing}<p class="mt-6 text-xs leading-5 text-ink-muted">{$t('Tasks are private by default. Household tasks are visible to members with access.')}</p>{/if}
				{#snippet footer()}
					<Button size="medium" variant="ghost" type="button" disabled={saving} onclick={resetForm}>{$t(ACTION_LABELS.cancel)}</Button>
					<Button size="medium" variant="primary" type="submit" form="task-form" disabled={saving || (!editing && !canCreate && !canCreateShared)}>{saving ? $t('Saving…') : $t(editing ? ACTION_LABELS.save : ACTION_LABELS.create)}</Button>
				{/snippet}
			</Modal>
		{/if}

		<Panel>
			{#if !loading}
				<div class="flex min-w-0 items-center gap-2">
					<FilterChips label={$t('Task views')} options={presetOptions} value={activePreset ?? ''} onSelect={selectPreset} class="flex-1" />
					<Button variant="secondary" size="small" type="button" aria-expanded={filtersOpen} aria-controls="task-filters" aria-label={$t('Filter and sort')} onclick={() => (filtersOpen = !filtersOpen)} class="min-h-11 min-w-11 shrink-0 gap-2 rounded-full">
						<SlidersHorizontal aria-hidden="true" class="size-4" /><span class="hidden sm:inline">{$t('Filter and sort')}</span>
					</Button>
				</div>
				{#if filtersOpen}
					<div id="task-filters" class="surface-inset mt-3 grid gap-3 rounded-2xl border border-line p-4 sm:grid-cols-2 xl:grid-cols-5">
						<Label variant="field" class="gap-1 text-xs text-ink-muted">{$t('Status')}<NativeSelect.Root variant="soft" bind:value={taskFilters.status} onchange={updateFilters}><option value="open">{$t('Open')}</option><option value="completed">{$t('Completed')}</option><option value="all">{$t('All')}</option></NativeSelect.Root></Label>
						<Label variant="field" class="gap-1 text-xs text-ink-muted">{$t('Priority')}<NativeSelect.Root variant="soft" bind:value={taskFilters.priority} onchange={updateFilters}><option value="all">{$t('All priorities')}</option><option value="high">{$t('High')}</option><option value="medium">{$t('Medium')}</option><option value="low">{$t('Low')}</option></NativeSelect.Root></Label>
						<Label variant="field" class="gap-1 text-xs text-ink-muted">{$t('Due date')}<NativeSelect.Root variant="soft" bind:value={taskFilters.due} onchange={updateFilters}><option value="all">{$t('Any date')}</option><option value="today">{$t('Today')}</option><option value="overdue">{$t('Overdue')}</option><option value="upcoming">{$t('Upcoming')}</option><option value="none">{$t('No due date')}</option></NativeSelect.Root></Label>
						<Label variant="field" class="gap-1 text-xs text-ink-muted">{$t('Assignee')}<NativeSelect.Root variant="soft" bind:value={taskFilters.assigneeId} onchange={updateFilters}><option value="">{$t('Anyone')}</option>{#each visibleAssignees as assignee (assignee.id)}<option value={String(assignee.id)}>{assignee.name}</option>{/each}</NativeSelect.Root></Label>
						<Label variant="field" class="gap-1 text-xs text-ink-muted">{$t('Sort by')}<NativeSelect.Root variant="soft" bind:value={taskFilters.sort} onchange={updateFilters}><option value="due_at">{$t('Due date')}</option><option value="priority">{$t('Priority')}</option><option value="assignee">{$t('Assignee')}</option></NativeSelect.Root></Label>
					</div>
				{/if}
			{/if}

			{#if loading}
				<Skeleton variant="list" label={$t('Loading tasks…')} class="mt-6" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadTasks()} class="mt-6" />
			{:else if tasks.length === 0}
				<EmptyState
					class="mt-6"
					title={hasActiveTaskFilters ? 'No tasks match these filters.' : 'Nothing on the list yet.'}
					description={hasActiveTaskFilters ? 'Clear filters to see all open tasks.' : 'Add a household task to get started.'}
					actionLabel={hasActiveTaskFilters ? 'Clear filters' : undefined}
					onAction={hasActiveTaskFilters ? clearTaskFilters : undefined}
				/>
			{:else}
				<ul class="mt-5 divide-y divide-line border-y border-line">
					{#each tasks as task (task.id)}
						<li id="task-{task.id}" class="py-2.5">
							<div use:swipeActions={{ complete: task.can_complete && !task.is_completed ? () => void completeTask(task) : undefined, delete: task.can_edit ? () => { deleteTarget = task; deleteOpen = true; } : undefined }} class="flex min-w-0 items-start gap-2 sm:items-center sm:gap-3">
								<TaskCheck title={task.title} completed={task.is_completed} repeating={Boolean(task.recurrence_frequency)} disabled={!task.can_complete} onclick={() => void completeTask(task)} />
								<div class="min-w-0 flex-1">
									<div class="flex flex-wrap items-center gap-x-2 gap-y-1">
										<h3 class="min-w-0 truncate text-sm font-semibold text-ink {task.is_completed ? 'text-ink-muted line-through' : ''}" title={task.title}>{task.title}</h3>
										{#if task.priority !== 'medium'}<span class="text-xs font-medium {task.priority === 'high' ? 'text-danger' : 'text-ink-secondary'}">{$t(task.priority[0].toUpperCase() + task.priority.slice(1))}</span>{/if}
										{#if task.visibility === 'private'}<span class="text-xs text-ink-muted">{$t('Private')}</span>{/if}
										{#if task.is_completed}<span class="text-xs text-positive">{$t('Completed')}</span>{/if}
									</div>
									<p class="mt-1 min-w-0 truncate whitespace-nowrap text-xs text-ink-muted" title={taskMetadataLabel(task)}>
										<span class={isOverdue(task) ? 'font-medium text-danger' : ''}>{#if task.due_at}{#if isOverdue(task)}{$t('Overdue')}{:else}{$t('Due')}{/if}{' · '}<span class="sm:hidden" aria-hidden="true">{formatDate(task.due_at, { month: 'numeric', day: 'numeric' })}</span><span class="sr-only sm:hidden">{formatDateTime(task.due_at)}</span><span class="hidden sm:inline">{formatDateTime(task.due_at)}</span>{:else}{$t('No due date')}{/if}</span>
										{#if task.assignee}{' · '}<span>{task.assignee.name}</span>{/if}
										{#if task.recurrence_frequency}{' · '}<span class="hidden sm:inline">{describeRecurrence(task)}</span><span class="sm:hidden">{#if task.recurrence_interval === 1}{$t(task.recurrence_frequency[0].toUpperCase() + task.recurrence_frequency.slice(1))}{:else}{$t('Every')} {formatNumber(task.recurrence_interval)} {$t(task.recurrence_frequency[0].toUpperCase() + task.recurrence_frequency.slice(1))}{/if}</span>{/if}
									</p>
									{#if task.description || task.checklist_items.length > 0}
										<div class="flex flex-wrap gap-x-4">
											{#if task.description}<button type="button" class="inline-flex min-h-11 items-center gap-1 text-xs font-medium text-ink-muted hover:text-ink focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-expanded={descriptionOpenId === task.id} onclick={() => (descriptionOpenId = descriptionOpenId === task.id ? null : task.id)}>{$t(descriptionOpenId === task.id ? 'Hide details' : 'Details')}<span class="sr-only">: {task.title}</span></button>{/if}
											{#if task.checklist_items.length > 0}
												{@const completedCount = task.checklist_items.filter((item) => item.is_completed).length}
												<button type="button" class="inline-flex min-h-11 items-center gap-1 text-xs font-medium text-ink-muted hover:text-ink focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-expanded={checklistOpenId === task.id} aria-label={$t('Checklist for {title}: {done} of {total}', { title: task.title, done: formatNumber(completedCount), total: formatNumber(task.checklist_items.length) })} onclick={() => (checklistOpenId = checklistOpenId === task.id ? null : task.id)}>
													<span aria-hidden="true">{$t('Checklist')}</span><span aria-hidden="true">{formatNumber(completedCount)} {$t('of')} {formatNumber(task.checklist_items.length)}</span>
												</button>
											{/if}
										</div>
									{/if}
								</div>
								<div class="flex shrink-0 items-center">
									<DropdownMenu.Root>
										<DropdownMenu.Trigger>
											{#snippet child({ props })}
												<button {...props} type="button" class="grid size-11 place-items-center rounded-full text-ink-muted hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label={$t('Task actions for {title}', { title: task.title })}>
													<MoreHorizontal aria-hidden="true" class="size-5" />
												</button>
											{/snippet}
										</DropdownMenu.Trigger>
										<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
											{#if task.can_edit}<DropdownMenu.Item onSelect={() => editTask(task)}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>{/if}
											<DropdownMenu.Item onSelect={() => void toggleHistory(task)}>{$t(historyOpen === task.id ? 'Hide history' : 'History')}</DropdownMenu.Item>
											{#if task.can_edit_checklist && !task.is_completed}<DropdownMenu.Item onSelect={() => { checklistTitle = ''; checklistOpenId = task.id; }}>{$t('Add checklist item')}</DropdownMenu.Item>{/if}
											{#if task.can_edit}<DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" onSelect={() => { deleteTarget = task; deleteOpen = true; }}>{$t(ACTION_LABELS.delete)}</DropdownMenu.Item>{/if}
										</DropdownMenu.Content>
									</DropdownMenu.Root>
								</div>
							</div>
							{#if descriptionOpenId === task.id && task.description}<Markdown class="ml-14 mt-2 max-w-3xl text-sm leading-6 text-ink-secondary" value={task.description} />{/if}
							{#if checklistOpenId === task.id}
								{#if task.checklist_items.length === 0}<EmptyState variant="compact" title={$t('No checklist items yet.')} class="mt-2" />{/if}
								<ol class="mt-3 divide-y divide-line border-y border-line">
										{#each task.checklist_items as item, index (item.id)}
											<li id="task-{task.id}-checklist-item-{item.id}" class="py-3">
												{#if editingChecklistItemId === item.id}
													<form class="grid gap-3 sm:grid-cols-2" onsubmit={(event) => void saveChecklistItem(event, task, item)}>
										<Label variant="field" class="gap-0 sm:col-span-2"><span class="mb-1 block text-xs text-ink-muted">{$t('Checklist item')}</span><Input variant="soft" required maxlength={180} bind:value={checklistEditTitle} /></Label>
										<Label variant="field" class="gap-0"><span class="mb-1 block text-xs text-ink-muted">{$t('Due date')}</span><Input variant="soft" type="datetime-local" bind:value={checklistEditDueInput} /></Label>
										<Label variant="field" class="gap-0"><span class="mb-1 block text-xs text-ink-muted">{$t('Remind before due')}</span><NativeSelect.Root variant="soft" bind:value={checklistEditLead} disabled={!checklistEditDueInput}><option value="0">{$t('At due time')}</option><option value="15">15 {$t('minutes')}</option><option value="60">1 {$t('hour')}</option><option value="1440">1 {$t('day')}</option><option value="10080">1 {$t('week')}</option></NativeSelect.Root></Label>
														<div class="flex gap-2 sm:col-span-2"><Button variant="primary" type="submit" size="medium">{$t(ACTION_LABELS.save)}</Button><Button type="button" variant="ghost" size="medium" onclick={() => (editingChecklistItemId = null)}>{$t(ACTION_LABELS.cancel)}</Button></div>
													</form>
												{:else}
													<div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
										<Label variant="field" class="flex min-w-0 items-start gap-3 text-sm text-ink-secondary">
											<Checkbox checked={item.is_completed} disabled={!task.can_complete || task.is_completed} onCheckedChange={(checked) => void setChecklistItemCompleted(task, item, checked === true)} class="mt-0.5 border-line-strong bg-page text-accent-ink data-checked:border-accent data-checked:bg-accent data-checked:text-on-accent focus:ring-accent-ink" />
															<span class={item.is_completed ? 'text-ink-subtle line-through' : ''}>{item.title}<span class="mt-1 block text-xs text-ink-subtle">{#if item.due_at}{$t('Due')} {formatDateTime(item.due_at)}{#if item.reminder_lead_minutes > 0} · {$t('Reminder set')}{/if}{:else}{$t('No due date')}{/if}{#if item.completed_by} · {$t('Completed by')} {item.completed_by}{/if}</span></span>
										</Label>
										{#if task.can_edit_checklist && !task.is_completed}<div class="flex flex-wrap items-center gap-3"><div class="flex gap-1"><Button variant="ghost" size="small" aria-label={$t('Move up')} disabled={index === 0} onclick={() => void moveChecklistItem(task, item, -1)}>↑</Button><Button variant="ghost" size="small" aria-label={$t('Move down')} disabled={index === task.checklist_items.length - 1} onclick={() => void moveChecklistItem(task, item, 1)}>↓</Button></div><RowActions onEdit={() => editChecklistItem(item)} onDelete={() => { checklistDeleteTarget = { task, item }; checklistDeleteOpen = true; }} /></div>{/if}
													</div>
												{/if}
											</li>
										{/each}
									</ol>
									{#if task.can_edit_checklist && !task.is_completed}
										<form class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2" onsubmit={(event) => void addChecklistItem(event, task)}>
											<Label variant="field" class="gap-0 sm:col-span-2"><span class="mb-1 block text-xs text-ink-muted">{$t('New checklist item')}</span><Input variant="soft" required maxlength={180} bind:value={checklistTitle} placeholder={$t('e.g. Take a photo of the meter')} /></Label>
											<Label variant="field" class="gap-0"><span class="mb-1 block text-xs text-ink-muted">{$t('Due date')}</span><Input variant="soft" type="datetime-local" bind:value={checklistDueInput} /></Label>
							<Label variant="field" class="gap-0"><span class="mb-1 block text-xs text-ink-muted">{$t('Remind before due')}</span><NativeSelect.Root variant="soft" bind:value={checklistLead} disabled={!checklistDueInput}><option value="0">{$t('At due time')}</option><option value="15">15 {$t('minutes')}</option><option value="60">1 {$t('hour')}</option><option value="1440">1 {$t('day')}</option><option value="10080">1 {$t('week')}</option></NativeSelect.Root></Label>
											<div class="sm:col-span-2"><Button size="medium" variant="primary" type="submit">{$t(ACTION_LABELS.add)}</Button></div>
										</form>
									{/if}
							{/if}
							{#if historyOpen === task.id}
								<div class="mt-4 border-t border-line pt-4"><p class="text-xs font-semibold text-ink-muted">{$t('Completion history')}</p>
									{#if historyLoading[task.id]}<Skeleton variant="line" label={$t('Loading completion history…')} class="mt-2" />
								{:else if historyErrors[task.id]}<ErrorState message={$t('Completion history could not be loaded.')} retry={() => void loadHistory(task.id, true)} class="mt-2" />
								{:else if (histories[task.id] ?? []).length === 0}<EmptyState variant="compact" title={$t('No completed occurrences yet.')} class="mt-2" />{:else}<ol class="mt-3 divide-y divide-line border-y border-line">{#each histories[task.id] as completion (completion.id)}<li class="py-3"><div class="flex flex-wrap justify-between gap-2 text-sm text-ink-secondary"><span>{$t('Occurrence')} {formatNumber(completion.occurrence_number)} · {completion.completed_by ?? $t('Former member')}</span><time datetime={completion.completed_at}>{formatDateTime(completion.completed_at)}</time></div>{#if completion.checklist_items.length > 0}<ul class="mt-2 space-y-1 text-xs text-ink-muted">{#each completion.checklist_items as item, itemIndex (`${completion.id}-${itemIndex}`)}<li>{item.is_completed ? '✓' : '○'} {item.title}{#if item.completed_by} · {item.completed_by}{/if}</li>{/each}</ul>{/if}</li>{/each}</ol>{/if}
								</div>
							{/if}
						</li>
					{/each}
				</ul>
				<p class="mt-4 text-xs text-ink-subtle">{$t('Showing up to 200 visible tasks.')}</p>
			{/if}
		</Panel>
	{/if}
	{#if deleteTarget}<ConfirmModal bind:open={deleteOpen} title={$t('Delete task?')} message={$t('Delete this task and its completion history?')} onConfirm={() => void deleteTask(deleteTarget!)} />{/if}
	{#if checklistDeleteTarget}<ConfirmModal bind:open={checklistDeleteOpen} title={$t('Delete checklist item?')} message={$t('Delete this checklist item from the task and future occurrences?')} onConfirm={() => void deleteChecklistItem()} />{/if}
</div>
