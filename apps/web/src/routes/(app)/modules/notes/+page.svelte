<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { field } from '#lib/ui/styles';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext, untrack } from 'svelte';
	import { notesRequest as api } from '#lib/api-client';
	import { formatDateTime, t } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import type { NoteFolder, PersonalNote, NotesResponse } from '#lib/notes';
	import Badge from '#lib/ui/Badge.svelte';
	import Button from '#lib/ui/Button.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import NoteEditor from './NoteEditor.svelte';
	import RowActions from '#lib/ui/RowActions.svelte';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'notes'));
	const canView = $derived(access?.capabilities.view === true);
	const canCreate = $derived(access?.capabilities.create === true);
	const createRequested = $derived(page.url.searchParams.get('new') === 'note');
	const canEdit = $derived(access?.capabilities.edit === true);

	let notes = $state<PersonalNote[]>([]);
	let folders = $state<NoteFolder[]>([]);
	let pagination = $state({ current_page: 1, last_page: 1, per_page: 30, total: 0 });
	let search = $state('');
	let searchInput = $state('');
	let folderFilter = $state('');
	let statusFilter = $state<'active' | 'archived'>('active');
	let loading = $state(true);
	let loadError = $state('');
	let foldersError = $state('');
	let foldersLoading = $state(true);
	let error = $state('');
	let editorOpen = $state(false);
	let folderName = $state('');
	let folderEditId = $state<number | null>(null);
	let folderEditName = $state('');

	$effect(() => {
		if (!createRequested || !canCreate) return;
		editorOpen = true;
		void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
	});

	$effect(() => {
		if (!shell.loading && canView) {
			// Filters trigger their own reloads; only shell access changes should rerun this.
			untrack(() => {
				void loadFolders();
				void loadNotes();
			});
		} else if (!shell.loading) loading = false;
	});

	async function loadFolders(): Promise<void> {
		foldersError = '';
		foldersLoading = true;
		try {
			const result = await api<NotesResponse>('/api/notes/folders');
			folders = result.folders ?? [];
		} catch {
			foldersError = 'Note folders could not be loaded.';
		} finally {
			foldersLoading = false;
		}
	}

	async function loadNotes(): Promise<void> {
		loading = true;
		loadError = '';
		const query = new URLSearchParams({ status: statusFilter, page: String(pagination.current_page) });
		if (search.trim()) query.set('search', search.trim());
		if (folderFilter) query.set('folder_id', folderFilter);
		try {
			const result = await api<NotesResponse>('/api/notes?' + query.toString());
			notes = result.notes ?? [];
			pagination = result.pagination ?? { current_page: 1, last_page: 1, per_page: 30, total: 0 };
		} catch {
			loadError = 'Notes could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function noteCreated(note: PersonalNote | null): Promise<void> {
		if (note) await goto(`/modules/notes/${note.id}`);
		else await loadNotes();
	}

	async function saveFolder(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		try {
			if (folderEditId) {
				const folder = folders.find((item) => item.id === folderEditId);
				if (!folder) return;
				await api<NotesResponse>('/api/notes/folders/' + folder.id, 'PATCH', { name: folderEditName, expected_version: folder.version });
			} else {
				await api<NotesResponse>('/api/notes/folders', 'POST', { name: folderName });
			}
			folderName = '';
			folderEditId = null;
			folderEditName = '';
			await loadFolders();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The folder could not be saved.';
		}
	}

	async function deleteFolder(folder: NoteFolder): Promise<void> {
		try {
			await api<NotesResponse>('/api/notes/folders/' + folder.id, 'DELETE');
			if (folderFilter === String(folder.id)) folderFilter = '';
			await Promise.all([loadFolders(), loadNotes()]);
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The folder could not be deleted.';
		}
	}

	function applySearch(event: SubmitEvent): void {
		event.preventDefault();
		search = searchInput.trim();
		pagination.current_page = 1;
		void loadNotes();
	}

	function setStatus(status: 'active' | 'archived'): void {
		statusFilter = status;
		pagination.current_page = 1;
		void loadNotes();
	}
</script>

<svelte:head>
	<title>{$t('Notes')} · Metricove</title>
	<meta name="description" content={$t('Keep private Markdown notes organized, searchable and selectively shared.')} />
</svelte:head>

<div class="space-y-6">
	<PageHeading area="Household" title="Notes" description={$t('Keep ideas and household knowledge in one organized place.')}>
		{#snippet actions()}
			{#if canView && canCreate}<Button size="medium" variant="primary" onclick={() => (editorOpen = true)}>{$t(ACTION_LABELS.create)}</Button>{/if}
		{/snippet}
	</PageHeading>
	{#if error}<Notice tone="error" message={error} />{/if}

	{#if !shell.loading && !canView}
		<Panel><h2 class="text-lg font-semibold">{$t('Notes are not available')}</h2><p class="mt-2 text-sm leading-6 text-ink-muted">{$t('Ask a household administrator to enable Notes and give your account read-only permission.')}</p></Panel>
	{:else}
		<div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_min(18rem,33%)]">
			<Panel>
				<h2 class="text-lg font-semibold">{$t('Your notebook')}</h2>
				<div class="mt-4 grid gap-3 md:grid-cols-[repeat(auto-fit,minmax(min(100%,9rem),1fr))] md:items-end">
					<form class="flex gap-2" onsubmit={applySearch}><Label for="note-search" class="sr-only">{$t('Search notes')}</Label><Input variant="glass" id="note-search" bind:value={searchInput} placeholder={$t('Search title, text or tags')} class="min-w-0 flex-1" /><Button type="submit" variant="secondary">{$t('Search')}</Button></form>
					<div class="{field} gap-1"><Label for="note-folder-filter" class="text-xs text-ink-muted">{$t('Folder')}</Label><NativeSelect.Root variant="glass" id="note-folder-filter" bind:value={folderFilter} onchange={() => { pagination.current_page = 1; void loadNotes(); }}><NativeSelect.Option value="">{$t('All folders')}</NativeSelect.Option>{#each folders as folder (folder.id)}<NativeSelect.Option value={String(folder.id)}>{folder.name}</NativeSelect.Option>{/each}</NativeSelect.Root>
						{#if foldersLoading}
							<Skeleton variant="line" label={$t('Loading note folders…')} />
						{:else if foldersError}
							<ErrorState message={foldersError} retry={() => void loadFolders()} />
						{/if}
					</div>
					<div class="{field} gap-1"><Label for="note-status-filter" class="text-xs text-ink-muted">{$t('Show')}</Label><NativeSelect.Root variant="glass" id="note-status-filter" value={statusFilter} onchange={(event) => setStatus(event.currentTarget.value === 'archived' ? 'archived' : 'active')}><NativeSelect.Option value="active">{$t('Active notes')}</NativeSelect.Option><NativeSelect.Option value="archived">{$t('Archived notes')}</NativeSelect.Option></NativeSelect.Root></div>
				</div>
				{#if loading}<Skeleton variant="list" label={$t('Loading notes…')} class="mt-5" />
				{:else if loadError}
					<ErrorState message={loadError} retry={() => void loadNotes()} class="mt-5" />
				{:else if notes.length === 0}<EmptyState title={$t('No notes match your search.')} class="mt-5" />
				{:else}
					<ul class="mt-5 grid gap-3 md:grid-cols-2">
						{#each notes as note (note.id)}
							<li>
								<Card as="a" variant="glass" href="/modules/notes/{note.id}" class="flex h-full flex-col rounded-xl px-4 py-3 transition-colors hover:border-line-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
									<span class="flex items-center justify-between gap-2"><span class="truncate font-medium text-ink">{note.title}</span>{#if note.shared_with_household}<Badge tone="accent" class="shrink-0">{$t('Shared')}</Badge>{/if}</span>
									<span class="mt-1 line-clamp-2 text-sm leading-5 text-ink-muted">{note.preview || $t('No preview text.')}</span>
									<span class="mt-auto flex flex-wrap items-center gap-1.5 pt-2">
										{#each note.tags as tag (tag.id)}<Badge>{tag.name}</Badge>{/each}
										{#if note.updated_at}<span class="ml-auto text-xs text-ink-subtle">{formatDateTime(note.updated_at)}</span>{/if}
									</span>
								</Card>
							</li>
						{/each}
					</ul>
					<div class="mt-4 flex items-center justify-between gap-2 text-xs text-ink-muted"><span>{$t('Showing {count} notes', { count: pagination.total })}</span><div class="flex gap-2"><Button size="small" variant="ghost" disabled={pagination.current_page <= 1} onclick={() => { pagination.current_page--; void loadNotes(); }}>{$t('Previous')}</Button><Button size="small" variant="ghost" disabled={pagination.current_page >= pagination.last_page} onclick={() => { pagination.current_page++; void loadNotes(); }}>{$t('Next')}</Button></div></div>
				{/if}
			</Panel>

			{#if canCreate || canEdit}
				<Panel class="h-fit">
					<h2 class="text-sm font-semibold">{$t('Private folders')}</h2>
					{#if canCreate}<form class="mt-3 flex gap-2" onsubmit={saveFolder}><Label for="note-folder-name" class="sr-only">{$t('Folder name')}</Label><Input variant="glass" id="note-folder-name" bind:value={folderName} placeholder={$t('New folder')} maxlength={80} class="min-w-0 flex-1" /><Button variant="secondary" size="medium" type="submit">{$t(ACTION_LABELS.create)}</Button></form>{/if}
					{#if folderEditId}<form class="mt-3 flex flex-wrap gap-2" onsubmit={saveFolder}><Label for="note-folder-edit" class="sr-only">{$t('Folder name')}</Label><Input variant="glass" id="note-folder-edit" bind:value={folderEditName} maxlength={80} required class="min-w-0 flex-1" /><Button size="medium" variant="secondary" type="submit">{$t(ACTION_LABELS.save)}</Button><Button size="medium" variant="ghost" type="button" onclick={() => { folderEditId = null; folderEditName = ''; }}>{$t(ACTION_LABELS.cancel)}</Button></form>{/if}
					<ul class="mt-3 space-y-1">{#each folders as folder (folder.id)}<li class="flex items-center justify-between gap-2 rounded-lg py-1.5 text-sm text-ink-secondary"><span class="truncate">{folder.name} <span class="text-xs text-ink-subtle">({formatNumber(folder.note_count)})</span></span>{#if canEdit}<RowActions onEdit={() => { folderEditId = folder.id; folderEditName = folder.name; }} onRemove={() => void deleteFolder(folder)} />{/if}</li>{/each}</ul>
				</Panel>
			{/if}
		</div>
	{/if}
	{#if canCreate}<NoteEditor bind:open={editorOpen} {folders} onSaved={(note) => noteCreated(note)} />{/if}
</div>
