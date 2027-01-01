<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import MarkdownInline from '#lib/ui/MarkdownInline.svelte';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import Notice from '#lib/ui/Notice.svelte';
	import Button from '#lib/ui/Button.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { formatDate, numberLocale, t, visibilityLabel } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext, onMount } from 'svelte';
	import { get } from 'svelte/store';
	import { MoreHorizontal, Plus, RotateCw } from '@lucide/svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import Modal from '#lib/ui/Modal.svelte';
	import QuickRecordPicker from '#lib/ui/QuickRecordPicker.svelte';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import { defaultVisibility } from '#lib/visibility-default';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { canonicalizeDecimalInput, formatNumber } from '#lib/number-format';
	import { newTrackerField, type Tracker, type TrackerFieldDraft, type TrackerResponse, type TrackerValue } from '#lib/tracking';

	type TrackerListSummary = Tracker & {
		latest_entry?: { id: number; recorded_at: string; values: TrackerValue[] } | null;
	};
	type TrackerListResponse = TrackerResponse & { trackers?: TrackerListSummary[] };

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'tracking'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreatePrivate = $derived(access?.capabilities.create ?? false);
	const canCreateShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const createRequested = $derived(page.url.searchParams.get('create') === '1');
	const entryPickerRequested = $derived(page.url.searchParams.get('new') === 'entry');

	let trackers = $state<TrackerListSummary[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let deletingTrackerId = $state<number | null>(null);
	let trackerToDelete = $state<Tracker | null>(null);
	let deleteModalOpen = $state(false);
	let createOpen = $state(false);
	let entryPickerOpen = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let visibility = $state<'private' | 'household'>('private');
	let visibilityChosen = $state(false);
	$effect(() => {
		if (createOpen && !visibilityChosen) visibility = defaultVisibility(canCreateShared);
	});
	let name = $state('');
	let description = $state('');
	let nextLocalKey = 2;
	let fields = $state<TrackerFieldDraft[]>([newTrackerField(1)]);

	$effect(() => {
		if (entryPickerRequested && !shell.loading && !loading && canCreatePrivate) {
			entryPickerOpen = true;
			void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
		}
	});

	onMount(() => {
		void loadTrackers();
	});

	$effect(() => {
		if (!createRequested || (!canCreatePrivate && !canCreateShared)) return;
		createOpen = true;
		visibilityChosen = false;
		visibility = defaultVisibility(canCreateShared);
		void goto('/modules/tracking', { replaceState: true });
	});

	async function loadTrackers(): Promise<void> {
		loading = true;
		loadError = '';

		if (!canView) {
			trackers = [];
			loading = false;
			return;
		}

		try {
			const response = await fetch('/api/tracking/trackers', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			const result = (await response.json()) as TrackerListResponse;
			if (!response.ok) throw new Error(result.message ?? 'Trackers are unavailable. Check your access and try again.');
			trackers = result.trackers ?? [];
		} catch {
			loadError = 'Trackers are unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	function trackerValueText(value: TrackerValue): string {
		if (value.value === null) return '—';
		if (value.type === 'boolean') return get(t)(value.value ? 'Yes' : 'No');
		if (value.type === 'date') return formatDate(String(value.value), { day: 'numeric', month: 'short', year: 'numeric' });
		if (value.type === 'number') return formatNumber(String(value.value), { locale: $numberLocale });
		return String(value.value);
	}

	function addField(): void {
		fields = [...fields, newTrackerField(nextLocalKey++)];
	}

	function removeField(index: number): void {
		if (fields.length <= 1) return;
		fields = fields.filter((_, fieldIndex) => fieldIndex !== index);
	}

	function apiFields(): Array<Record<string, string | boolean | number | null>> {
		return fields.map((field) => ({
			label: field.label,
			type: field.type,
			unit: field.type === 'number' ? field.unit : null,
			is_required: field.required,
			minimum: field.type === 'number' && field.minimum !== '' ? canonicalizeDecimalInput(field.minimum, $numberLocale) : null,
			maximum: field.type === 'number' && field.maximum !== '' ? canonicalizeDecimalInput(field.maximum, $numberLocale) : null
		}));
	}

	async function createTracker(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}
		if (visibility === 'private' && !canCreatePrivate) {
			error = 'Your administrator must give you permission to create a private tracker.';
			return;
		}
		if (visibility === 'household' && !canCreateShared) {
			error = 'Only an active administrator with manage access can create a household tracker.';
			return;
		}

		saving = true;
		try {
			const response = await fetch('/api/tracking/trackers', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ name, description, visibility, fields: apiFields() })
			});
			const result = (await response.json()) as TrackerResponse & ApiResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok || !result.tracker) {
				error = firstError(result) || result.message || 'The tracker could not be created.';
				return;
			}

			message = visibility === 'household'
				? 'Household tracker created. Get read-only access to open its fields and history.'
				: 'Private tracker created. Get read-only access to open its fields and history.';
			name = '';
			description = '';
			visibility = defaultVisibility(canCreateShared);
			visibilityChosen = false;
			fields = [newTrackerField(nextLocalKey++)];
			if (canView) {
				await goto('/modules/tracking/' + result.tracker.id);
				return;
			}
			await loadTrackers();
		} catch {
			error = 'The tracker could not be created. Check your connection and try again.';
		} finally {
			saving = false;
		}
	}

	async function deleteTracker(tracker: Tracker): Promise<void> {
		if (!tracker.can_manage_schema) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		deletingTrackerId = tracker.id;
		message = '';
		error = '';
		try {
			const response = await fetch('/api/tracking/trackers/' + tracker.id, {
				method: 'DELETE', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }
			});
			const result = (await response.json()) as ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = result.message ?? 'The tracker could not be deleted.'; return; }
			message = 'Tracker deleted.';
			trackerToDelete = null;
			await loadTrackers();
		} catch {
			error = 'The tracker could not be deleted. Check your connection and try again.';
		} finally {
			deletingTrackerId = null;
		}
	}
</script>

<svelte:head>
	<title>{$t("Tracking")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Build household trackers and record private measurements over time.")} />
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading area="Data" title="Tracking" description="Follow household measurements with dated entries and units.">
		{#snippet actions()}
			{#if canCreatePrivate || canCreateShared}
				<Button size="medium" variant={trackers.length === 0 ? 'primary' : 'secondary'} type="button" onclick={() => (createOpen = true)}>{$t(ACTION_LABELS.create)}</Button>
			{/if}
		{/snippet}
	</PageHeading>

	{#if message}<Notice tone="success" message={message} class="mt-6" />{/if}
	{#if error}<Notice tone="error" message={error} class="mt-6" />{/if}

	{#if canView}
		<section class="mt-8" aria-labelledby="trackers-heading">
			<div class="flex items-start justify-between gap-3">
				<div class="min-w-0"><h2 id="trackers-heading" class="text-xl font-semibold text-ink">{$t("Your trackers")}</h2><p class="mt-1 max-w-2xl text-sm leading-5 text-ink-muted">{$t("Shared templates are available to members with tracking access; entries stay private to each owner.")}</p></div>
				<Button size="small" variant="ghost" type="button" aria-label={$t('Refresh')} title={$t('Refresh')} onclick={() => void loadTrackers()} disabled={loading} class="size-11 min-h-11 min-w-11 shrink-0 p-0"><RotateCw class="size-4" aria-hidden="true" /><span class="sr-only">{$t('Refresh')}</span></Button>
			</div>
			{#if loading}
				<Skeleton variant="list" label={$t("Loading trackers…")} class="mt-5" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadTrackers()} class="mt-5" />
			{:else if trackers.length === 0}
				<EmptyState title={$t('No trackers yet.')} description="Create a private tracker for yourself, or ask an administrator to create a household template. Existing measurements are never visible to administrators unless their owner shares them." class="mt-5" />
			{:else}
				<Card as="ul" variant="surface" class="mt-5 divide-y divide-line">
					{#each trackers as tracker (tracker.id)}
						<li class="grid min-w-0 gap-4 p-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:p-5">
							<a href={'/modules/tracking/' + tracker.id} class="group min-w-0 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								<span class="flex flex-wrap items-center gap-x-2 gap-y-1"><span class="break-words font-semibold text-ink">{tracker.name}</span><Badge>{$t(visibilityLabel(tracker.visibility))}</Badge></span>
								<MarkdownInline class="mt-1 block text-sm leading-5 text-ink-muted" value={tracker.description ?? tracker.fields.map((field) => field.label).join(' · ')} />
								{#if tracker.latest_entry?.values.length}
									<span class="mt-4 grid gap-3 border-t border-line pt-4 sm:grid-cols-2 lg:grid-cols-3">
										{#each tracker.latest_entry.values as value (value.key)}
											<span class="min-w-0"><span class="block break-words text-xs text-ink-muted">{value.label}</span><span class={`mt-1 block break-words tabular-nums ${value.type === 'number' ? 'text-2xl font-semibold text-ink' : 'text-base font-medium text-ink'}`}>{trackerValueText(value)}{#if value.type === 'number' && value.unit}<span class="ml-1 text-sm font-normal text-ink-secondary">{value.unit}</span>{/if}</span></span>
										{/each}
									</span>
									<span class="mt-3 block text-xs tabular-nums text-ink-muted">{$t('Latest entry')}: {formatDate(tracker.latest_entry.recorded_at, { day: 'numeric', month: 'short', year: 'numeric' })}</span>
								{:else}
									<span class="mt-3 block text-sm text-ink-muted">{$t('No entries yet')}</span>
								{/if}
							</a>
							<div class="flex items-center justify-end gap-2">
								{#if canCreatePrivate}<Button href={`/modules/tracking/${tracker.id}?new=entry`} size="small" variant="primary"><Plus class="mr-2 size-4" aria-hidden="true" />{$t('Record')}</Button>{/if}
								{#if tracker.can_manage_schema}
									<DropdownMenu.Root>
										<DropdownMenu.Trigger>
											{#snippet child({ props })}<Button {...props} type="button" size="small" variant="ghost" aria-label={$t('Actions for {name}', { name: tracker.name })} title={$t('Actions for {name}', { name: tracker.name })} class="size-11 min-h-11 min-w-11 p-0"><MoreHorizontal class="size-4" aria-hidden="true" /></Button>{/snippet}
										</DropdownMenu.Trigger>
										<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
											<DropdownMenu.Item variant="destructive" disabled={deletingTrackerId === tracker.id} onSelect={() => { trackerToDelete = tracker; deleteModalOpen = true; }}>{$t(deletingTrackerId === tracker.id ? 'Deleting…' : ACTION_LABELS.delete)}</DropdownMenu.Item>
										</DropdownMenu.Content>
									</DropdownMenu.Root>
								{/if}
							</div>
						</li>
					{/each}
				</Card>
			{/if}
		</section>
	{:else}
		<Alert variant="warning" role="none" class="mt-8 rounded-2xl border-warning/20 bg-warning/5 p-5 leading-6">
			<p class="font-semibold">{$t("Read-only access is not enabled.")}</p>
			<p class="mt-1 text-warning/75">{$t("You can create a tracker if you have permission to add records, but reading fields and history requires explicit permission.")}</p>
		</Alert>
	{/if}

	{#if canCreatePrivate || canCreateShared}
		<Modal bind:open={createOpen} size="wide" title={$t('Start with a tracker.')} description={$t('Choose fields for the measurements you want to follow.')}>
			{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
			<form id="tracker-create-form" class="grid gap-x-8 gap-y-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]" onsubmit={createTracker}>
				<div class="grid h-fit gap-4 sm:grid-cols-2 lg:grid-cols-1">
					<label class="block text-sm font-medium text-ink-secondary">{$t("Tracker name")}
						<Input variant="soft" bind:value={name} required maxlength={120} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Daily steps")} />
					</label>
					<label class="block text-sm font-medium text-ink-secondary">{$t("Visibility")}
						<NativeSelect.Root variant="soft" bind:value={visibility} onchange={() => (visibilityChosen = true)} class="mt-2 w-full">
							{#if canCreatePrivate}<NativeSelect.Option value="private">{$t("Private to me")}</NativeSelect.Option>{/if}
							{#if canCreateShared}<NativeSelect.Option value="household">{$t("Household template")}</NativeSelect.Option>{/if}
						</NativeSelect.Root>
					</label>
					<div class="block text-sm font-medium text-ink-secondary sm:col-span-2 lg:col-span-1"><label for="markdown-extra-96929">{$t("Description")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span>
						</label><MarkdownEditor id="markdown-extra-96929" bind:value={description} maxlength={500} rows={4} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("What does this tracker help you follow?")} /></div>
				</div>

				<div class="border-t border-line pt-6 lg:border-t-0 lg:pt-0">
					<div class="flex flex-wrap items-end justify-between gap-3">
						<div><h3 class="text-base font-semibold text-ink">{$t("Fields")}</h3><p class="mt-1 text-sm text-ink-muted">{$t("Add numeric, text, date or yes/no fields.")}</p></div>
						<Button size="small" variant="secondary" type="button" onclick={addField}>{$t(ACTION_LABELS.add)}</Button>
					</div>
					<ol class="mt-4 space-y-4">
						{#each fields as field, index (field.local_key)}
							<Card as="li" variant="inset" class="p-4">
								<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.2fr)_minmax(10rem,0.8fr)_minmax(9rem,0.7fr)_auto]">
									<label class="block text-sm font-medium text-ink-secondary">{$t("Field name")}
										<Input variant="soft" bind:value={field.label} required maxlength={120} class="mt-2 min-h-11 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Steps")} />
									</label>
									<label class="block text-sm font-medium text-ink-secondary">{$t("Type")}
										<NativeSelect.Root variant="soft" bind:value={field.type} class="mt-2 w-full">
											<NativeSelect.Option value="number">{$t("Number")}</NativeSelect.Option><NativeSelect.Option value="text">{$t("Text")}</NativeSelect.Option><NativeSelect.Option value="date">{$t("Date")}</NativeSelect.Option><NativeSelect.Option value="boolean">{$t("Yes / no")}</NativeSelect.Option>
										</NativeSelect.Root>
									</label>
									{#if field.type === 'number'}
										<label class="block text-sm font-medium text-ink-secondary">{$t("Unit")}
											<Input variant="soft" bind:value={field.unit} required maxlength={32} class="mt-2 min-h-11 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("kg, steps…")} />
										</label>
									{:else}
										<div class="hidden lg:block"></div>
									{/if}
									<div class="flex flex-wrap items-center gap-3 pt-1 sm:col-span-2 lg:col-span-1 lg:justify-end">
										<label class="inline-flex min-h-11 items-center gap-2 text-sm text-ink-secondary"><Checkbox bind:checked={field.required} class="size-4" />{$t("Required")}</label>
						<Button size="small" variant="ghost" type="button" disabled={fields.length <= 1} onclick={() => removeField(index)} class="disabled:opacity-40 text-ink-muted hover:text-destructive">{$t(ACTION_LABELS.remove)}</Button>
									</div>
								</div>
								{#if field.type === 'number'}
									<div class="mt-4 grid gap-4 sm:grid-cols-2">
										<label class="block text-xs font-medium text-ink-muted">{$t("Minimum")} <span class="font-normal">{$t("(optional)")}</span><Input variant="soft" bind:value={field.minimum} inputmode="decimal" class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("No minimum")} /></label>
										<label class="block text-xs font-medium text-ink-muted">{$t("Maximum")} <span class="font-normal">{$t("(optional)")}</span><Input variant="soft" bind:value={field.maximum} inputmode="decimal" class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("No maximum")} /></label>
									</div>
								{/if}
							</Card>
						{/each}
					</ol>
				</div>

				<div class="space-y-2 text-xs leading-5 text-ink-subtle lg:col-span-2">
					<p>{$t("Number fields require a unit and are stored as exact decimals. Field type and unit are preserved after the first saved value.")}</p>
					<p>{$t("Private trackers and entries remain hidden from administrators unless explicitly shared by their owner.")}</p>
				</div>
			</form>
			{#snippet footer()}
				<Button size="medium" variant="ghost" type="button" disabled={saving} onclick={() => (createOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
				<Button size="medium" variant="primary" type="submit" form="tracker-create-form" disabled={saving}>{$t(saving ? 'Creating…' : ACTION_LABELS.create)}</Button>
			{/snippet}
		</Modal>
		{#if trackerToDelete}<ConfirmModal bind:open={deleteModalOpen} title={$t('Delete tracker?')} message={$t('Delete “{name}” and all its measurements?', { name: trackerToDelete.name })} busy={deletingTrackerId === trackerToDelete.id} onConfirm={() => void deleteTracker(trackerToDelete!)} />{/if}
	{:else}
		<Card as="p" variant="surface" class="mt-8  px-4 py-5 text-sm leading-6 text-ink-muted">{$t("Your account does not have permission to create a tracker. Ask an administrator to grant it.")}</Card>
	{/if}
	<QuickRecordPicker bind:open={entryPickerOpen} title={$t('Choose a tracker')} description={$t('Choose a tracker you can access to add an entry.')} emptyMessage={$t('No trackers are available to read. Create one or ask for read-only access.')} busy={loading} {loadError} onRetry={() => void loadTrackers()} records={trackers.map((tracker) => ({ id: tracker.id, label: tracker.name }))} onSelect={(id) => void goto(`/modules/tracking/${id}?new=entry`)} />
</section>
