<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext, untrack } from 'svelte';
	import { notesRequest as api } from '#lib/api-client';
	import { formatDate, t } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import { plainTextNotePreview, type NoteFolder, type PersonalNote, type NotesResponse } from '#lib/notes';
	import Button from '#lib/ui/Button.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import Disclosure from '#lib/ui/Disclosure.svelte';
	import FilterChips from '#lib/ui/FilterChips.svelte';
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

	function setFolder(folder: string): void {
		folderFilter = folder;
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
		<Panel>
			<form class="flex min-w-0 gap-2" onsubmit={applySearch}>
				<Label for="note-search" class="sr-only">{$t('Search notes')}</Label>
				<Input variant="soft" id="note-search" bind:value={searchInput} placeholder={$t('Search title, text or tags')} class="min-w-0 flex-1" />
				<Button type="submit" variant="secondary">{$t('Search')}</Button>
			</form>
			<div class="mt-3 grid gap-2">
				<FilterChips label={$t('Note status')} options={[{ value: 'active', label: 'Active notes' }, { value: 'archived', label: 'Archived notes' }]} value={statusFilter} onSelect={(value) => setStatus(value === 'archived' ? 'archived' : 'active')} />
				{#if folders.length > 0}<FilterChips label={$t('Note folders')} options={[{ value: '', label: 'All folders' }, ...folders.map((folder) => ({ value: String(folder.id), label: folder.name }))]} value={folderFilter} onSelect={setFolder} />{/if}
			</div>
			{#if foldersLoading}<Skeleton variant="line" label={$t('Loading note folders…')} class="mt-3" />{:else if foldersError}<ErrorState message={foldersError} retry={() => void loadFolders()} class="mt-3" />{/if}
			{#if loading}<Skeleton variant="list" label={$t('Loading notes…')} class="mt-5" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadNotes()} class="mt-5" />
			{:else if notes.length === 0}<EmptyState title={$t(search.trim() || statusFilter === 'archived' || folderFilter ? 'No notes match your search.' : 'No notes yet.')} class="mt-5" />
			{:else}
				<ul class="mt-5 divide-y divide-line border-y border-line">
					{#each notes as note (note.id)}
						<li class="py-3">
							<a href="/modules/notes/{note.id}" class="block rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring">
								<span class="flex flex-wrap items-baseline gap-x-2 gap-y-1"><span class="font-semibold text-ink">{note.title}</span>{#if note.shared_with_household}<span class="text-xs text-ink-muted">{$t('Shared')}</span>{/if}</span>
								<span class="mt-1 block line-clamp-2 max-w-3xl text-sm leading-5 text-ink-muted">{plainTextNotePreview(note.preview) || $t('No preview text.')}</span>
								<span class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-ink-subtle">
									{#each note.tags as tag (tag.id)}<span>#{tag.name}</span>{/each}
									{#if note.updated_at}<time class="ml-auto" datetime={note.updated_at}>{formatDate(note.updated_at)}</time>{/if}
								</span>
							</a>
						</li>
					{/each}
				</ul>
				<div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-ink-muted"><span>{$t('Showing {count} notes', { count: pagination.total })}</span><div class="flex gap-2"><Button size="small" variant="ghost" disabled={pagination.current_page <= 1} onclick={() => { pagination.current_page--; void loadNotes(); }}>{$t('Previous')}</Button><Button size="small" variant="ghost" disabled={pagination.current_page >= pagination.last_page} onclick={() => { pagination.current_page++; void loadNotes(); }}>{$t('Next')}</Button></div></div>
			{/if}
		</Panel>
		{#if canCreate || canEdit}
			<Disclosure summary="Manage folders" defaultOpen={false} class="mt-4">
				<div class="space-y-3 pt-2">
					{#if canCreate}<form class="flex flex-wrap gap-2" onsubmit={saveFolder}><Label for="note-folder-name" class="sr-only">{$t('Folder name')}</Label><Input variant="soft" id="note-folder-name" bind:value={folderName} placeholder={$t('New folder')} maxlength={80} class="min-w-0 flex-1" /><Button variant="secondary" size="medium" type="submit">{$t(ACTION_LABELS.create)}</Button></form>{/if}
					{#if folderEditId}<form class="flex flex-wrap gap-2" onsubmit={saveFolder}><Label for="note-folder-edit" class="sr-only">{$t('Folder name')}</Label><Input variant="soft" id="note-folder-edit" bind:value={folderEditName} maxlength={80} required class="min-w-0 flex-1" /><Button size="medium" variant="secondary" type="submit">{$t(ACTION_LABELS.save)}</Button><Button size="medium" variant="ghost" type="button" onclick={() => { folderEditId = null; folderEditName = ''; }}>{$t(ACTION_LABELS.cancel)}</Button></form>{/if}
					{#if folders.length === 0}<EmptyState variant="compact" title={$t('No folders yet.')} />{/if}
					<ul class="divide-y divide-line">{#each folders as folder (folder.id)}<li class="flex min-w-0 items-center justify-between gap-3 py-2"><span class="min-w-0 truncate text-sm text-ink-secondary">{folder.name} <span class="text-xs text-ink-subtle">({formatNumber(folder.note_count)})</span></span>{#if canEdit}<RowActions onEdit={() => { folderEditId = folder.id; folderEditName = folder.name; }} onRemove={() => void deleteFolder(folder)} />{/if}</li>{/each}</ul>
				</div>
			</Disclosure>
		{/if}
	{/if}
	{#if canCreate}<NoteEditor bind:open={editorOpen} {folders} canShare={access?.capabilities.manage === true} onSaved={(note) => noteCreated(note)} />{/if}
</div>
