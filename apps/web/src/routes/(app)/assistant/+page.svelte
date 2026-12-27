<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import RowActions from '#lib/ui/RowActions.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Textarea } from '#lib/components/ui/textarea/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import Markdown from '#lib/ui/Markdown.svelte';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Disclosure from '#lib/ui/Disclosure.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { numberLocale, t } from '#lib/i18n';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { formatNumber } from '#lib/number-format';
	import { page } from '$app/state';
	import { getContext, onMount, tick } from 'svelte';
	import { csrfToken } from '#lib/auth';
	import { formatDate } from '#lib/i18n';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';

	type AssistantStatus = {
		available: boolean;
		provider: string;
		external: boolean;
		requires_external_consent: boolean;
		modules: string[];
	};

	type AssistantResponse = {
		answer?: string;
		message?: string;
		errors?: Record<string, string[]>;
	};
	type ContextEntry = { id: number; scope: 'user' | 'project'; project_key: string | null; kind: string; content: string; source: string | null; enabled: boolean; expires_at: string | null; version: number; updated_at: string };

	let status = $state<AssistantStatus | null>(null);
	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	let question = $state('');
	let answer = $state('');
	let askedQuestion = $state('');
	let loadError = $state('');
	let contextLoading = $state(true);
	let contextLoadError = $state(false);
	let error = $state('');
	let loading = $state(true);
	let submitting = $state(false);
	let allowExternalDataSharing = $state(false);
	let contextEnabled = $state(true);
	let contextEntries = $state<ContextEntry[]>([]);
	let contextScope = $state<'user' | 'project'>('user');
	let contextProject = $state('');
	let questionProject = $state('');
	let contextKind = $state('preference');
	let contextSource = $state('');
	let contextContent = $state('');
	let contextMessage = $state('');
	let contextError = $state('');
	let contextBusy = $state(false);
	let contextCreateOpen = $state(false);
	let contextEditOpen = $state(false);
	let contextDeleteOpen = $state(false);
	let contextToEdit = $state<ContextEntry | null>(null);
	let contextToDelete = $state<ContextEntry | null>(null);
	let editedContextContent = $state('');
	let lastSearchRequestId = '';
	const moduleLabels: Record<string, string> = {
		tasks: 'Tasks', notes: 'Notes', utilities: 'Utilities', vehicles: 'Vehicles', pantry: 'Pantry',
		shopping: 'Shopping', finance: 'Finance', recipes: 'Recipes', tracking: 'Tracking', meal_planning: 'Meal planning'
	};
	const promptKeys = ['What should I know about {module} right now?', 'What needs attention in {module}?', 'Summarize recent {module} activity.'];
	const suggestions = $derived((status?.modules ?? []).length > 0
		? promptKeys.map((key, index) => ({ key, moduleLabel: moduleLabels[(status?.modules ?? [])[index % (status?.modules.length ?? 1)] ?? ''] ?? 'Modules' }))
		: []);

	$effect(() => {
		const requestId = page.state.assistantSearchRequestId;
		const requestedQuestion = page.state.assistantQuestion;
		if (!requestId || requestId === lastSearchRequestId || !requestedQuestion) return;

		lastSearchRequestId = requestId;
		question = requestedQuestion.slice(0, 4000);
		void tick().then(() => document.getElementById('assistant-question')?.focus());
	});

	function useSuggestion(value: string): void {
		question = value;
		void tick().then(() => document.getElementById('assistant-question')?.focus());
	}

	onMount(() => {
		void loadStatus();
		void loadContext();
	});

	async function loadContext(): Promise<void> {
		contextLoading = true;
		contextLoadError = false;
		try {
			const response = await fetch('/api/ai/context', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (!response.ok) throw new Error('Saved context is unavailable.');
			const payload = await response.json();
			contextEntries = payload.items ?? [];
			contextEnabled = payload.enabled ?? true;
		} catch {
			contextLoadError = true;
		} finally {
			contextLoading = false;
		}
	}

	async function saveContext(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		const token = csrfToken();
		if (!token) { contextError = 'Reload this page and try again.'; return; }
		contextBusy = true;
		contextError = '';
		contextMessage = '';
		try {
			const response = await fetch('/api/ai/context', {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ scope: contextScope, project_key: contextScope === 'project' ? contextProject.trim() : null, kind: contextKind, content: contextContent.trim(), source: contextSource.trim() || null })
			});
			const payload = await response.json();
			if (!response.ok) throw new Error(Object.values(payload.errors ?? {}).flat()[0] ?? payload.message ?? 'Context could not be saved.');
			contextContent = '';
			contextSource = '';
			contextProject = '';
			contextScope = 'user';
			contextCreateOpen = false;
			contextMessage = 'Saved context. It will be used only for relevant questions.';
			await loadContext();
		} catch (cause) { contextError = cause instanceof Error ? cause.message : 'Context could not be saved.'; }
		finally { contextBusy = false; }
	}

	function beginContextEdit(entry: ContextEntry): void {
		contextToEdit = entry;
		editedContextContent = entry.content;
		contextEditOpen = true;
	}

	async function updateContext(): Promise<void> {
		const entry = contextToEdit;
		if (!entry) return;
		const token = csrfToken();
		if (!token) { contextError = 'Reload this page and try again.'; return; }
		contextBusy = true;
		try {
			const response = await fetch(`/api/ai/context/${entry.id}`, {
				method: 'PUT', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ scope: entry.scope, project_key: entry.project_key, kind: entry.kind, content: editedContextContent.trim(), enabled: entry.enabled, expected_version: entry.version })
			});
			const payload = await response.json();
			if (!response.ok) throw new Error(String(Object.values(payload.errors ?? {}).flat()[0] ?? 'Context could not be updated.'));
			contextEditOpen = false;
			contextToEdit = null;
			contextMessage = 'Saved context changes.';
			await loadContext();
		} catch (cause) { contextError = cause instanceof Error ? cause.message : 'Context could not be updated.'; }
		finally { contextBusy = false; }
	}

	async function deleteContext(): Promise<void> {
		const entry = contextToDelete;
		if (!entry) return;
		const token = csrfToken();
		if (!token) { contextError = 'Reload this page and try again.'; return; }
		try {
			const response = await fetch(`/api/ai/context/${entry.id}`, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
			if (!response.ok) throw new Error('Context could not be deleted.');
			contextDeleteOpen = false;
			contextToDelete = null;
			contextMessage = 'Deleted saved context.';
			await loadContext();
		} catch (cause) { contextError = cause instanceof Error ? cause.message : 'Context could not be deleted.'; }
	}

	async function setContextEnabled(enabled: boolean): Promise<void> {
		const token = csrfToken();
		if (!token) { contextError = 'Reload this page and try again.'; return; }
		try {
			const response = await fetch('/api/ai/context/preferences', { method: 'PATCH', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token }, body: JSON.stringify({ enabled }) });
			if (!response.ok) throw new Error('Privacy setting could not be updated.');
			contextEnabled = enabled;
			contextMessage = enabled ? 'Saved context is enabled.' : 'Saved context is disabled and will not be sent to the assistant.';
		} catch (cause) { contextError = cause instanceof Error ? cause.message : 'Privacy setting could not be updated.'; }
	}

	async function loadStatus(): Promise<void> {
		loading = true;
		loadError = '';

		try {
			const response = await fetch('/api/ai/assistant', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			const payload = (await response.json()) as AssistantResponse & AssistantStatus;
			if (!response.ok) throw new Error(payload.message ?? 'Assistant status is unavailable.');
			status = payload;
		} catch {
			loadError = 'Assistant status is unavailable.';
		} finally {
			loading = false;
		}
	}

	async function ask(): Promise<void> {
		const message = question.trim();
		if (!status?.available || !message || submitting) return;

		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		submitting = true;
		error = '';
		answer = '';

		try {
			const response = await fetch('/api/ai/assistant', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({
					message,
					allow_external_data_sharing: allowExternalDataSharing,
					...(questionProject.trim() ? { project_key: questionProject.trim() } : {})
				})
			});
			const payload = (await response.json()) as AssistantResponse;
			if (!response.ok) {
				error = Object.values(payload.errors ?? {}).flat()[0] ?? payload.message ?? 'The assistant could not answer.';
				return;
			}
			askedQuestion = message;
			answer = payload.answer ?? '';
			question = '';
			allowExternalDataSharing = false;
		} catch {
			error = 'The assistant is unavailable. Check your connection and try again.';
		} finally {
			submitting = false;
		}
	}
</script>

<svelte:head>
	<title>{$t("AI Assistant")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Ask read-only questions about data you are allowed to see.")} />
</svelte:head>

<section class="mx-auto max-w-3xl space-y-4">
	<PageHeading title="Assistant" description="Ask about household information you can view." />

	{#if loading}
		<Skeleton variant="list" label={$t('Loading assistant settings…')} />
	{:else if loadError}
		<ErrorState message={loadError} retry={() => void loadStatus()} />
	{:else if status && !status.available}
		<Alert variant="plain" role="status" class="rounded-2xl border border-warning/25 bg-warning/5 p-5 sm:p-6">
			<h2 class="font-semibold text-ink">{$t('Assistant is not configured')}</h2>
			{#if shell.currentUser?.is_admin}
				<p class="mt-1 text-sm leading-6 text-ink-secondary">{$t('Add an AI provider in Assistant settings to make the assistant available.')}</p>
				<a class="mt-3 inline-flex min-h-11 items-center font-medium text-accent-ink underline underline-offset-4" href="/admin/settings#assistant-heading">{$t('Configure assistant')}</a>
			{:else}
				<p class="mt-1 text-sm leading-6 text-ink-secondary">{$t('Ask a household administrator to configure an AI provider in Assistant settings.')}</p>
			{/if}
		</Alert>
	{:else if status}
		<p class="text-xs text-ink-subtle">{$t('Provider')}: {status.provider} · {$t('Configured')}</p>
		{#if status.external}
			<Alert variant="warning" role="none" class="border-warning/20 bg-warning/5 px-4 py-3 text-sm leading-5">{$t('This installation uses an external provider. Your question and any data requested through an assistant tool will be sent to that provider only after you confirm sharing for the request.')}</Alert>
		{:else}
			<p class="text-xs leading-5 text-ink-subtle">{$t('Provider choice is controlled by this installation. No external provider is contacted unless its administrator configures one and marks it external.')}</p>
		{/if}

		{#if status.modules.length === 0}
			<EmptyState variant="compact" title={$t('No data modules are currently available to the assistant.')} />
		{:else}
			{#if answer}
				<Card as="section" variant="surface" aria-labelledby="assistant-answer-title" class="space-y-4 p-5 sm:p-6">
					<div class="rounded-xl bg-page/70 p-4"><p class="text-xs font-medium text-ink-subtle">{$t('You asked')}</p><p class="mt-1 text-sm font-medium leading-6 text-ink">{askedQuestion}</p></div>
					<div><h2 id="assistant-answer-title" class="text-base font-semibold text-accent-ink">{$t('Answer')}</h2><Markdown class="mt-2 text-sm leading-7 text-ink-secondary" value={answer} /></div>
				</Card>
			{:else if suggestions.length > 0}
				<div>
					<p class="mb-2 text-xs font-medium text-ink-muted">{$t('Try asking')}</p>
					<div class="flex flex-wrap gap-2">
						{#each suggestions as suggestion (suggestion.key)}<Button variant="secondary" size="small" class="max-w-full whitespace-normal text-left" onclick={() => useSuggestion($t(suggestion.key, { module: $t(suggestion.moduleLabel) }))}>{$t(suggestion.key, { module: $t(suggestion.moduleLabel) })}</Button>{/each}
					</div>
				</div>
			{/if}

			<Disclosure summary="Project context key" hint={$t('(optional)')} defaultOpen={false}>
				<div class="max-w-xl pt-2">
					<Label variant="field" for="assistant-project" class="block text-sm font-medium text-ink-secondary">{$t('Project key')}</Label>
					<Input variant="soft" id="assistant-project" bind:value={questionProject} maxlength={120} placeholder={$t('e.g. budget-app')} class="mt-2 w-full" disabled={submitting} />
					<p class="mt-1 text-xs text-ink-muted">{$t('Use a saved project context only for questions about that project.')}</p>
				</div>
			</Disclosure>

			{@render savedContext()}

			{#if error}<Notice tone="error" message={$t(error)} />{/if}
			<Card as="form" variant="surface" onsubmit={(event) => { event.preventDefault(); void ask(); }} class="sticky bottom-20 z-10 rounded-[20px] border border-line/80 bg-surface p-4 shadow-lg sm:bottom-2 sm:p-5">
				<Label variant="field" for="assistant-question" class="block text-sm font-semibold text-ink">{$t('What would you like to know?')}</Label>
				<Textarea id="assistant-question" bind:value={question} maxlength={4000} rows={2} placeholder={$t('Ask about information in enabled modules.')} class="mt-2 min-h-16 max-h-56 resize-y text-sm leading-6 max-sm:text-base" disabled={submitting} />
				{#if status.requires_external_consent}
					<label class="mt-3 flex items-start gap-3 rounded-xl border border-line-strong bg-page p-3 text-sm leading-5 text-ink-secondary">
						<Checkbox bind:checked={allowExternalDataSharing} class="mt-0.5" />
						<span>{$t('I agree to send this question and any data requested through the assistant’s read-only tools to the external provider for this request.')}</span>
					</label>
				{/if}
				<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
					<p class="text-xs leading-5 text-ink-subtle">{$t('Requests and answers are not stored as chat history. The assistant cannot change records.')}</p>
					<div class="flex items-center gap-3"><span class="text-xs tabular-nums text-ink-subtle">{formatNumber(question.length, { locale: $numberLocale })}/{formatNumber(4000, { locale: $numberLocale })}</span><Button type="submit" disabled={submitting || !question.trim() || (status.requires_external_consent && !allowExternalDataSharing)}>{$t(submitting ? 'Thinking…' : 'Ask assistant')}</Button></div>
				</div>
			</Card>
		{/if}
	{/if}

	{#if !loading && !(status?.available && status.modules.length > 0)}{@render savedContext()}{/if}
</section>

{#snippet savedContext()}
	<Disclosure summary="Saved context" defaultOpen={false}>
		<div class="space-y-4 pt-2">
			<div class="flex flex-wrap items-start justify-between gap-3">
				<p class="max-w-2xl text-sm leading-6 text-ink-muted">{$t('Private notes and preferences can personalize future answers. Context is isolated to your account and is never treated as an instruction.')}</p>
				<Label variant="field" class="inline-flex items-center gap-3 text-sm text-ink-secondary"><Checkbox checked={contextEnabled} onCheckedChange={(checked) => void setContextEnabled(checked === true)} />{$t('Use saved context')}</Label>
			</div>
			<Button size="medium" variant="secondary" type="button" onclick={() => (contextCreateOpen = true)}>{$t(ACTION_LABELS.create)}</Button>
			<Modal bind:open={contextCreateOpen} title={$t('Save context')}>
				<form onsubmit={(event) => void saveContext(event)} class="grid gap-4 sm:grid-cols-2">
					{#if contextError}<Alert variant="plain" role="alert" class="sm:col-span-2 text-sm text-danger">{$t(contextError)}</Alert>{/if}
					<div><Label variant="field" for="context-scope" class="block text-sm font-medium text-ink-secondary">{$t('Applies to')}</Label><NativeSelect.Root variant="soft" id="context-scope" bind:value={contextScope} class="mt-2 w-full"><NativeSelect.Option value="user">{$t('All my questions')}</NativeSelect.Option><NativeSelect.Option value="project">{$t('One project key')}</NativeSelect.Option></NativeSelect.Root></div>
					{#if contextScope === 'project'}<div><Label variant="field" for="context-project" class="block text-sm font-medium text-ink-secondary">{$t('Project key')}</Label><Input variant="soft" id="context-project" bind:value={contextProject} required maxlength={120} class="mt-2 w-full" /></div>{/if}
					<div><Label variant="field" for="context-kind" class="block text-sm font-medium text-ink-secondary">{$t('Type')}</Label><Input variant="soft" id="context-kind" bind:value={contextKind} required maxlength={40} placeholder={$t('preference, goal, fact')} class="mt-2 w-full" /></div>
					<div><Label variant="field" for="context-source" class="block text-sm font-medium text-ink-secondary">{$t('Source')} <span class="font-normal text-ink-subtle">{$t('(optional)')}</span></Label><Input variant="soft" id="context-source" bind:value={contextSource} maxlength={120} placeholder={$t('Added by me')} class="mt-2 w-full" /></div>
					<div class="sm:col-span-2"><label for="context-content" class="block text-sm font-medium text-ink-secondary">{$t('Context')}</label><MarkdownEditor id="context-content" bind:value={contextContent} required maxlength={4000} rows={3} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-3 text-sm leading-6 text-ink max-sm:text-base" /></div>
					<div class="sm:col-span-2"><Button size="medium" variant="primary" type="submit" disabled={contextBusy || !contextContent.trim() || (contextScope === 'project' && !contextProject.trim())}>{$t(contextBusy ? 'Saving…' : ACTION_LABELS.save)}</Button></div>
				</form>
			</Modal>
			{#if contextLoading}
				<Skeleton variant="list" label={$t('Loading saved context…')} />
			{:else if contextLoadError}
				<ErrorState message={$t('Saved context is unavailable.')} retry={() => void loadContext()} />
			{:else if contextEntries.length}
				<ul class="divide-y divide-line border-y border-line">
					{#each contextEntries as entry (entry.id)}
						<li class="flex flex-col gap-3 py-3 sm:flex-row sm:items-start sm:justify-between">
							<div class="min-w-0 flex-1"><p class="text-xs font-medium text-accent-ink">{$t(entry.kind)} · {entry.scope === 'project' ? entry.project_key : $t('all questions')}</p><Markdown class="mt-2 text-sm leading-6 text-ink-secondary" value={entry.content} /><p class="mt-1 text-xs text-ink-subtle">{$t('Expires')} {entry.expires_at ? formatDate(entry.expires_at) : $t('never')} · {$t('Updated')} {formatDate(entry.updated_at)}</p></div>
								<RowActions onEdit={() => beginContextEdit(entry)} onDelete={() => { contextToDelete = entry; contextDeleteOpen = true; }} />
						</li>
					{/each}
				</ul>
			{:else}<EmptyState variant="compact" title={$t('No saved context yet.')} />{/if}
			{#if contextMessage}<Alert variant="plain" role="status" class="text-sm text-positive">{$t(contextMessage)}</Alert>{/if}
			{#if contextError}<Alert variant="plain" role="alert" class="text-sm text-danger">{$t(contextError)}</Alert>{/if}
			{#if contextToEdit}<Modal bind:open={contextEditOpen} title={$t('Edit saved context')}><form onsubmit={(event) => { event.preventDefault(); void updateContext(); }} class="space-y-4">{#if contextError}<Alert variant="plain" role="alert" class="text-sm text-danger">{$t(contextError)}</Alert>{/if}<div><Label variant="field" for="markdown-field-1" class="block text-sm font-medium text-ink-secondary">{$t('Context')}</Label><MarkdownEditor id="markdown-field-1" bind:value={editedContextContent} required maxlength={4000} rows={5} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-3 text-sm leading-6 text-ink max-sm:text-base" /></div><Button size="medium" variant="primary" type="submit" disabled={contextBusy || !editedContextContent.trim()}>{$t(contextBusy ? 'Saving…' : ACTION_LABELS.save)}</Button></form></Modal>{/if}
			{#if contextToDelete}<ConfirmModal bind:open={contextDeleteOpen} title={$t('Delete saved context?')} message={$t('Delete this saved context entry?')} confirmLabel={$t(ACTION_LABELS.delete)} onConfirm={() => void deleteContext()} />{/if}
		</div>
	</Disclosure>
{/snippet}
