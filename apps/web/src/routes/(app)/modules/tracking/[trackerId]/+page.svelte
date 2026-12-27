<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Chart from '#lib/ui/Chart.svelte';
	import RowActions from '#lib/ui/RowActions.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import Markdown from '#lib/ui/Markdown.svelte';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import RecordTabs from '#lib/ui/RecordTabs.svelte';
	import * as Tabs from '#lib/components/ui/tabs/index.js';
	import BackLink from '#lib/ui/BackLink.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Button from '#lib/ui/Button.svelte';
	import * as Collapsible from '#lib/components/ui/collapsible/index.js';
	import * as Table from '#lib/components/ui/table/index.js';
	import { ChevronRight } from '@lucide/svelte';
	import { t, uiLanguage } from '#lib/i18n';
	import { formatDate as formatLocaleDate, formatDateTime, numberLocale } from '#lib/i18n';
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import { getContext, onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { canonicalizeDecimalInput, formatDecimalInput, formatMeasurement, formatNumber, formatQuantityInput } from '#lib/number-format';
	import { recordTabUrl } from '#lib/ui/record-tabs';
	import { MoreHorizontal, Plus } from '@lucide/svelte';
	import {
		newTrackerField,
		type Tracker,
		type TrackerEntry,
		type TrackerField,
		type TrackerFieldDraft,
		type TrackerResponse,
		type TrackerRevision,
		type TrackerValue
	} from '#lib/tracking';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const trackerId = $derived(Number(page.params.trackerId));
	const entryRequested = $derived(page.url.searchParams.get('new') === 'entry');
	const access = $derived(shell.modules.find((module) => module.key === 'tracking'));
	const canCreate = $derived(access?.capabilities.create ?? false);
	const trackerTabs = [
		{ value: 'overview', label: 'Overview' },
		{ value: 'history', label: 'History' },
		{ value: 'fields', label: 'Fields' }
	];

	let tracker = $state<Tracker | null>(null);
	let revisions = $state<TrackerRevision[]>([]);
	let entries = $state<TrackerEntry[]>([]);
	let hasMoreEntries = $state(false);
	let loading = $state(true);
	let loadingMoreEntries = $state(false);
	let loadMoreSentinel: HTMLDivElement | null = $state(null);
	let savingEntry = $state(false);
	let savingSchema = $state(false);
	let deletingEntryId = $state<number | null>(null);
	let deletingTracker = $state(false);
	let deleteTargetEntry = $state<TrackerEntry | null>(null);
	let deleteModalOpen = $state(false);
	let deleteTrackerModalOpen = $state(false);
	let entryModalOpen = $state(false);
	let editingEntryId = $state<number | null>(null);
	let schemaOpen = $state(false);
	let loadError = $state('');
	let moreEntriesError = $state('');
	let error = $state('');
	let message = $state('');
	let recordedAt = $state(localDateTime());
	let note = $state('');
	let attachmentFile = $state<File | null>(null);
	let previewingAttachment = $state(false);
	let attachmentNotice = $state('');
	let entryValues = $state<Record<string, string>>({});
	let booleanValues = $state<Record<string, boolean>>({});
	let schemaName = $state('');
	let schemaDescription = $state('');
	let schemaFields = $state<TrackerFieldDraft[]>([]);
	let nextLocalKey = 1;
	const activeFields = $derived((tracker?.fields ?? []).filter((field) => field.active));
	const historyColumns = $derived(columnsForHistory(entries));
	const numericColumns = $derived(historyColumns.filter((field) => field.type === 'number'));
	const numericCharts = $derived(numericColumns.map((field) => {
		const series = numericSeries(field);
		return { field, series, latest: series.at(-1), summary: measurementSummary(series, field.unit) };
	}));
	const nonNumericColumns = $derived(historyColumns.filter((field) => field.type !== 'number'));

	onMount(() => {
		void loadTracker();
	});

	$effect(() => {
		if (!entryRequested || !canCreate || !tracker) return;
		entryModalOpen = true;
		void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
	});

	$effect(() => {
		const sentinel = loadMoreSentinel;
		if (!sentinel || !hasMoreEntries || moreEntriesError || typeof IntersectionObserver === 'undefined') return;

		const observer = new IntersectionObserver((observations) => {
			if (observations.some((observation) => observation.isIntersecting)) void loadMoreEntries();
		}, { rootMargin: '320px 0px' });
		observer.observe(sentinel);

		return () => observer.disconnect();
	});

	async function loadTracker(): Promise<void> {
		loading = true;
		loadError = '';

		try {
			const response = await fetch('/api/tracking/trackers/' + trackerId, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			const result = (await response.json()) as TrackerResponse;
			if (!response.ok || !result.tracker) {
				throw new Error(result.message ?? (response.status === 404 || response.status === 403
					? 'This tracker is unavailable to your account.'
					: 'Tracker details could not be loaded. Try again.'));
			}
			tracker = result.tracker;
			revisions = result.schema_revisions ?? [];

			const historyResponse = await fetch('/api/tracking/trackers/' + trackerId + '/entries?limit=30', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (historyResponse.status === 401) {
				await goto('/login');
				return;
			}
			const history = (await historyResponse.json()) as TrackerResponse;
			if (!historyResponse.ok) throw new Error(history.message ?? 'Measurement history is unavailable.');
			entries = history.entries ?? [];
			hasMoreEntries = history.has_more ?? false;
		} catch {
			loadError = 'Tracker details could not be loaded. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function loadMoreEntries(): Promise<void> {
		const lastEntry = entries[entries.length - 1];
		if (!lastEntry || !hasMoreEntries || loadingMoreEntries) return;
		loadingMoreEntries = true;
		moreEntriesError = '';
		try {
			const cursor = new URLSearchParams({
				limit: '30',
				before_recorded_at: lastEntry.recorded_at,
				before_id: String(lastEntry.id)
			});
			const response = await fetch('/api/tracking/trackers/' + trackerId + '/entries?' + cursor.toString(), {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as TrackerResponse;
			if (!response.ok) throw new Error(result.message ?? 'More measurements could not be loaded.');
			entries = [...entries, ...(result.entries ?? [])];
			hasMoreEntries = result.has_more ?? false;
		} catch {
			moreEntriesError = 'More measurements could not be loaded. Check your connection and try again.';
		} finally {
			loadingMoreEntries = false;
		}
	}

	function localDateTime(value?: string): string {
		const date = value ? new Date(value) : new Date();
		const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
		return local.toISOString().slice(0, 16);
	}

	function clearEntryForm(): void {
		editingEntryId = null;
		recordedAt = localDateTime();
		note = '';
		attachmentFile = null;
		attachmentNotice = '';
		entryValues = {};
		booleanValues = {};
	}

	function beginEdit(entry: TrackerEntry): void {
		editingEntryId = entry.id;
		recordedAt = localDateTime(entry.recorded_at);
		note = entry.note ?? '';
		entryValues = {};
		booleanValues = {};
		for (const field of activeFields) {
			const value = entry.values.find((item) => item.key === field.key)?.value;
			if (field.type === 'boolean') booleanValues[field.key] = value === true;
			else entryValues[field.key] = value === null || value === undefined
				? ''
				: field.type === 'number'
					? formatQuantityInput(String(value), $numberLocale)
					: String(value);
		}
		entryModalOpen = true;
	}

	async function saveEntry(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!tracker) return;
		error = '';
		message = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		const values: Record<string, string | boolean> = {};
		for (const field of activeFields) {
			values[field.key] = field.type === 'boolean'
				? (booleanValues[field.key] ?? false)
				: field.type === 'number'
					? canonicalizeDecimalInput(entryValues[field.key] ?? '', $numberLocale)
					: (entryValues[field.key] ?? '');
		}

		savingEntry = true;
		try {
			const updating = editingEntryId !== null;
			const formData = new FormData();
			formData.set('schema_version', String(tracker.schema_version));
			formData.set('recorded_at', new Date(recordedAt).toISOString());
			formData.set('note', note);
			formData.set('values', JSON.stringify(values));
			if (attachmentFile) formData.set('attachment', attachmentFile);
			if (updating) formData.set('_method', 'PATCH');
			const response = await fetch(
				updating ? '/api/tracking/entries/' + editingEntryId : '/api/tracking/trackers/' + tracker.id + '/entries',
				{
					method: 'POST',
					credentials: 'same-origin',
					headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
					body: formData
				}
			);
			const result = (await response.json()) as TrackerResponse & ApiResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) {
				error = firstError(result) || result.message || 'The measurement could not be saved.';
				return;
			}

			message = updating ? 'Measurement updated.' : 'Measurement saved.';
			clearEntryForm();
			entryModalOpen = false;
			await loadTracker();
		} catch {
			error = 'The measurement could not be saved. Check your connection and try again.';
		} finally {
			savingEntry = false;
		}
	}

	async function previewAttachment(): Promise<void> {
		if (!tracker || !attachmentFile) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		previewingAttachment = true;
		attachmentNotice = '';
		error = '';
		try {
			const formData = new FormData();
			formData.set('file', attachmentFile);
			const response = await fetch('/api/tracking/trackers/' + tracker.id + '/entries/attachment-preview', {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: formData
			});
			const result = await response.json() as { available?: boolean; suggestions?: Record<string, string>; message?: string } & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The file could not be analyzed.'; return; }
			for (const field of activeFields) {
				const suggestion = result.suggestions?.[field.key];
				if (suggestion !== undefined) entryValues[field.key] = field.type === 'number' ? formatQuantityInput(suggestion, $numberLocale) : suggestion;
			}
			attachmentNotice = result.message ?? (result.available ? 'Recognized values were added as suggestions. Please review them before saving.' : 'Automatic text recognition is unavailable. You can still attach the file and enter values manually.');
		} catch {
			error = 'The file could not be analyzed. Check your connection and try again.';
		} finally {
			previewingAttachment = false;
		}
	}

	async function deleteEntry(entry: TrackerEntry): Promise<void> {
		if (!entry.can_edit) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		deletingEntryId = entry.id;
		message = '';
		error = '';
		try {
			const response = await fetch('/api/tracking/entries/' + entry.id, {
				method: 'DELETE', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }
			});
			const result = (await response.json()) as ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = result.message ?? 'The measurement could not be deleted.'; return; }
			if (editingEntryId === entry.id) clearEntryForm();
			message = 'Measurement deleted.';
			deleteTargetEntry = null;
			deleteModalOpen = false;
			await loadTracker();
		} catch {
			error = 'The measurement could not be deleted. Check your connection and try again.';
		} finally {
			deletingEntryId = null;
		}
	}

	async function deleteTracker(): Promise<void> {
		if (!tracker?.can_manage_schema) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		deletingTracker = true;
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
			deleteModalOpen = false;
			await goto('/modules/tracking');
		} catch {
			error = 'The tracker could not be deleted. Check your connection and try again.';
		} finally {
			deletingTracker = false;
		}
	}

	async function beginSchemaEdit(): Promise<void> {
		if (!tracker) return;
		schemaName = tracker.name;
		schemaDescription = tracker.description ?? '';
		schemaFields = tracker.fields.filter((field) => field.active).map((field) => ({
			id: field.id,
			local_key: nextLocalKey++,
			label: field.label,
			type: field.type,
			unit: field.unit ?? '',
			required: field.required,
			minimum: field.minimum === null ? '' : formatQuantityInput(field.minimum, $numberLocale),
			maximum: field.maximum === null ? '' : formatQuantityInput(field.maximum, $numberLocale)
		}));
		await goto(recordTabUrl(page.url, 'fields'), { replaceState: true });
		schemaOpen = true;
	}

	function addSchemaField(): void {
		schemaFields = [...schemaFields, newTrackerField(nextLocalKey++)];
	}

	function removeSchemaField(index: number): void {
		if (schemaFields.length <= 1) return;
		schemaFields = schemaFields.filter((_, fieldIndex) => fieldIndex !== index);
	}

	async function saveSchema(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!tracker) return;
		error = '';
		message = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		const fields = schemaFields.map((field) => ({
			...(field.id ? { id: field.id } : {}),
			label: field.label,
			type: field.type,
			unit: field.type === 'number' ? field.unit : null,
			is_required: field.required,
			minimum: field.type === 'number' && field.minimum !== '' ? canonicalizeDecimalInput(field.minimum, $numberLocale) : null,
			maximum: field.type === 'number' && field.maximum !== '' ? canonicalizeDecimalInput(field.maximum, $numberLocale) : null
		}));

		savingSchema = true;
		try {
			const response = await fetch('/api/tracking/trackers/' + tracker.id, {
				method: 'PUT',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({
					schema_version: tracker.schema_version,
					name: schemaName,
					description: schemaDescription,
					fields
				})
			});
			const result = (await response.json()) as TrackerResponse & ApiResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) {
				error = firstError(result) || result.message || 'The tracker fields could not be updated.';
				return;
			}
			message = 'Field history updated. Earlier entries keep their original field labels and units.';
			schemaOpen = false;
			await loadTracker();
		} catch {
			error = 'The tracker fields could not be updated. Check your connection and try again.';
		} finally {
			savingSchema = false;
		}
	}

	function columnsForHistory(rows: TrackerEntry[]): TrackerValue[] {
		const byKey = new Map<string, TrackerValue>();
		for (const entry of rows) {
			for (const value of entry.values) {
				if (!byKey.has(value.key)) byKey.set(value.key, value);
			}
		}
		return Array.from(byKey.values());
	}

	function valueForEntry(entry: TrackerEntry, key: string): string {
		const item = entry.values.find((value) => value.key === key);
		if (!item || item.value === null) return '—';
		if (typeof item.value === 'boolean') return $t(item.value ? 'Yes' : 'No');
		if (item.type === 'date') return formatLocaleDate(String(item.value));
		const displayedValue = item.type === 'number' ? formatMeasurement(item.value, item.unit) : String(item.value);
		return displayedValue + (item.unit ? ' ' + item.unit : '');
	}

	function numericSeries(field: TrackerValue): Array<{ value: number; at: string }> {
		const points = entries.slice().reverse().flatMap((entry) => {
			const item = entry.values.find((value) => value.key === field.key);
			if (!item || item.type !== 'number' || typeof item.value !== 'string') return [];
			const value = Number(item.value);
			return Number.isFinite(value) ? [{ value, at: entry.recorded_at }] : [];
		});
		return points;
	}

	function measurementSummary(series: Array<{ value: number }>, unit?: string | null): string {
		const latest = series.at(-1);
		const previous = series.at(-2);
		if (!latest || !previous) return $t('No previous measurement to compare.');
		const difference = latest.value - previous.value;
		if (difference === 0) return $t('Same as the previous measurement.');
		const measurement = `${formatMeasurement(Math.abs(difference), undefined, $numberLocale)}${unit ? ` ${unit}` : ''}`;
		return difference > 0
			? $t('{measurement} more than the previous measurement.', { measurement })
			: $t('{measurement} less than the previous measurement.', { measurement });
	}

	function formatDate(value: string): string {
		return formatDateTime(value);
	}
</script>

<svelte:head>
	<title>{tracker ? tracker.name + ' · Tracking · Metricove' : 'Tracker history · Metricove'}</title>
	<meta name="description" content={$t("Record a measurement and review its private history.")} />
</svelte:head>

{#if loading}
	<Skeleton variant="list" label={$t("Loading tracker and history…")} />
{:else if loadError || !tracker}
	<Card as="section" variant="surface" class="p-6 sm:p-8">
		<p class="text-sm font-medium text-warning">{$t("Tracker unavailable")}</p>
		<h1 class="mt-2 text-2xl font-semibold text-ink">{$t("You cannot open this tracker.")}</h1>
		<ErrorState class="mt-3" message={loadError || $t("You cannot open this tracker.")} retry={() => void loadTracker()} />
		<a href="/modules/tracking" class="mt-6 inline-flex min-h-11 items-center rounded-xl bg-surface-subtle px-4 text-sm font-semibold text-ink-secondary hover:bg-line/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">{$t("Back to trackers")}</a>
	</Card>
{:else if tracker}
	<section class="mx-auto max-w-screen-xl">
		<BackLink href="/modules/tracking" label={$t('All trackers')} />
		<PageHeading class="mt-5" area="Data" title={tracker?.name ?? ''} translateTitle={false}>
			{#snippet details()}{#if tracker}
				<div class="flex flex-wrap items-center gap-2">
					<p class="text-sm font-medium text-accent-ink">{$t(tracker.visibility === 'household' ? 'Household template' : 'Private tracker')}</p>
					<Badge class="border-line-strong px-2 py-0.5 text-ink-muted font-normal leading-4 whitespace-normal">{$t("Fields")}</Badge>
				</div>
				{#if tracker.description}<Markdown class="mt-3 max-w-2xl text-sm leading-6 text-ink-muted" value={tracker.description} />{/if}
			{/if}{/snippet}
			{#snippet actions()}
				{#if tracker}
					<div class="flex items-center gap-2">
						{#if canCreate}
							<Button size="small" variant="primary" type="button" onclick={() => { clearEntryForm(); entryModalOpen = true; }}><Plus class="mr-2 size-4" aria-hidden="true" />{$t('Record')}</Button>
						{/if}
					{#if tracker.can_manage_schema}
						<DropdownMenu.Root>
							<DropdownMenu.Trigger>
								{#snippet child({ props })}<Button {...props} type="button" size="small" variant="secondary" aria-label={$t('Actions')}><MoreHorizontal class="size-4" aria-hidden="true" /></Button>{/snippet}
							</DropdownMenu.Trigger>
							<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
								<DropdownMenu.Item onSelect={beginSchemaEdit}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>
								<DropdownMenu.Item variant="destructive" disabled={deletingTracker} onSelect={() => (deleteTrackerModalOpen = true)}>{$t(deletingTracker ? 'Deleting…' : ACTION_LABELS.delete)}</DropdownMenu.Item>
							</DropdownMenu.Content>
						</DropdownMenu.Root>
					{/if}
					</div>
				{/if}
			{/snippet}
		</PageHeading>

		{#if message}<Notice tone="success" message={message} class="mt-6" />{/if}
		{#if error}<Notice tone="error" message={error} class="mt-6" />{/if}

		<Modal bind:open={schemaOpen} size="wide" title={$t('Update tracker fields.')} description={$t('Removed fields remain in past measurements.')}>
			{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
				<form id="tracker-schema-form" class="grid gap-x-8 gap-y-5 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]" onsubmit={saveSchema}>
					<div class="grid h-fit gap-4 sm:grid-cols-2 lg:grid-cols-1">
						<p class="text-sm leading-6 text-ink-muted sm:col-span-2 lg:col-span-1">{$t("Removed fields stay in past measurements. Once a field has values, its type and unit cannot change; add a new field for a new unit.")}</p>
						<label class="block text-sm font-medium text-ink-secondary">{$t("Tracker name")}<Input variant="soft" bind:value={schemaName} required maxlength={120} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
						<div class="block text-sm font-medium text-ink-secondary sm:col-span-2 lg:col-span-1"><label for="markdown-field-5">{$t("Description")}</label><MarkdownEditor id="markdown-field-5" bind:value={schemaDescription} maxlength={500} rows={4} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-2.5 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></div>
					</div>
					<div class="space-y-4">
					<div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5 lg:border-t-0 lg:pt-0">
						<div><h3 class="font-semibold text-ink">{$t("Current fields")}</h3><p class="mt-1 text-sm text-ink-muted">{$t("Leave a field out to retire it while retaining its history.")}</p></div>
						<Button size="small" variant="secondary" type="button" onclick={addSchemaField}>{$t(ACTION_LABELS.add)}</Button>
					</div>
					<ol class="space-y-3">
						{#each schemaFields as field, index (field.local_key)}
							<Card as="li" variant="inset" class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,1.2fr)_minmax(9rem,0.8fr)_minmax(8rem,0.7fr)_auto]">
								<label class="block text-sm font-medium text-ink-secondary">{$t("Field name")}<Input variant="soft" bind:value={field.label} required maxlength={120} class="mt-2 min-h-11 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
								<label class="block text-sm font-medium text-ink-secondary">{$t("Type")}<NativeSelect.Root variant="soft" bind:value={field.type} class="mt-2 w-full"><NativeSelect.Option value="number">{$t("Number")}</NativeSelect.Option><NativeSelect.Option value="text">{$t("Text")}</NativeSelect.Option><NativeSelect.Option value="date">{$t("Date")}</NativeSelect.Option><NativeSelect.Option value="boolean">{$t("Yes / no")}</NativeSelect.Option></NativeSelect.Root></label>
								{#if field.type === 'number'}<label class="block text-sm font-medium text-ink-secondary">{$t("Unit")}<Input variant="soft" bind:value={field.unit} required maxlength={32} class="mt-2 min-h-11 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>{/if}
								<div class="flex flex-wrap items-center gap-3 lg:justify-end"><label class="inline-flex min-h-11 items-center gap-2 text-sm text-ink-secondary"><Checkbox bind:checked={field.required} class="size-4" />{$t("Required")}</label><Button variant="ghost" type="button" disabled={schemaFields.length <= 1} onclick={() => removeSchemaField(index)} class="min-h-10 rounded-lg px-3 text-sm text-danger hover:bg-danger/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger disabled:opacity-40">{$t("Retire")}</Button></div>
								{#if field.type === 'number'}<div class="grid gap-3 sm:col-span-2 sm:grid-cols-2 lg:col-span-4"><label class="text-xs font-medium text-ink-muted">{$t("Minimum")}<Input variant="soft" bind:value={field.minimum} inputmode="decimal" class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("No minimum")} /></label><label class="text-xs font-medium text-ink-muted">{$t("Maximum")}<Input variant="soft" bind:value={field.maximum} inputmode="decimal" class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("No maximum")} /></label></div>{/if}
							</Card>
						{/each}
					</ol>
					</div>
				</form>
			{#snippet footer()}
				<Button size="medium" variant="ghost" type="button" onclick={() => (schemaOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
				<Button size="medium" variant="primary" type="submit" form="tracker-schema-form" disabled={savingSchema}>{$t(savingSchema ? 'Saving fields…' : ACTION_LABELS.save)}</Button>
			{/snippet}
		</Modal>

		{#if canCreate}
			<Modal bind:open={entryModalOpen} title={$t(editingEntryId ? 'Edit measurement' : 'Add measurement')} description={$t('Your entries are private to your account by default.')}>
			<Card as="section" variant="surface" class="p-5 sm:p-7" aria-labelledby="new-entry-heading">
				<div class="flex flex-wrap items-start justify-between gap-4">
					<div><p class="text-sm font-medium text-accent-ink">{$t("Quick entry")}</p><h2 id="new-entry-heading" class="mt-1 text-xl font-semibold text-ink">{$t(editingEntryId ? 'Edit measurement' : 'Record a measurement')}</h2><p class="mt-1 text-sm text-ink-muted">{$t("Your entries are private to your account by default.")}</p></div>
					{#if editingEntryId}<Button size="medium" variant="ghost" type="button" onclick={() => { clearEntryForm(); entryModalOpen = false; }}>{$t(ACTION_LABELS.cancel)}</Button>{/if}
				</div>
				<form class="mt-5 space-y-5" onsubmit={saveEntry}>
					<div class="grid gap-4 sm:grid-cols-2">
						<label class="block text-sm font-medium text-ink-secondary">{$t("Recorded at")}<Input variant="soft" bind:value={recordedAt} type="datetime-local" required class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
						<label class="block text-sm font-medium text-ink-secondary">{$t("Note")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span><Input variant="soft" bind:value={note} maxlength={1000} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Add context")} /></label>
					</div>
					<div class="grid gap-4 sm:grid-cols-2">
						{#each activeFields as field (field.key)}
							<div class="min-w-0">
								{#if field.type === 'boolean'}
									<label class="flex min-h-14 items-center gap-3 rounded-xl border border-line bg-page px-4 text-sm font-medium text-ink-secondary"><Checkbox bind:checked={booleanValues[field.key]} class="size-4" />{field.label}{$t(field.required ? ' · required' : '')}</label>
								{:else}
									<label class="block text-sm font-medium text-ink-secondary">{field.label}{$t(field.required ? ' · required' : '')}
										{#if field.type === 'number'}
										<span class="ml-1 text-xs font-normal text-ink-muted">{field.unit ?? ''}{field.minimum !== null || field.maximum !== null ? ' · ' + (field.minimum === null ? '−∞' : formatMeasurement(field.minimum, field.unit)) + ' ' + $t('to') + ' ' + (field.maximum === null ? '∞' : formatMeasurement(field.maximum, field.unit)) : ''}</span>
											<Input variant="soft" bind:value={entryValues[field.key]} type="text" inputmode="decimal" required={field.required} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Enter a decimal value")} />
										{:else if field.type === 'date'}
											<Input variant="soft" bind:value={entryValues[field.key]} type="date" required={field.required} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
										{:else}
											<Input variant="soft" bind:value={entryValues[field.key]} type="text" maxlength={5000} required={field.required} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
										{/if}
									</label>
								{/if}
							</div>
						{/each}
					</div>
					<Card variant="inset" class="p-4">
						<label class="block text-sm font-medium text-ink-secondary">{$t('Supporting file')} <span class="font-normal text-ink-subtle">{$t('(optional)')}</span>
							<Input variant="file" type="file" accept="application/pdf,image/jpeg,image/png" onchange={(event) => { attachmentFile = event.currentTarget.files?.[0] ?? null; attachmentNotice = ''; }} class="mt-2" />
						</label>
						<p class="mt-2 text-xs leading-5 text-ink-muted">{$t('Attach a PDF or image up to 10 MB. Extracted values are suggestions; check them before saving.')}</p>
						{#if attachmentFile}<div class="mt-3 flex flex-wrap items-center gap-3"><span class="max-w-full truncate text-sm text-ink-secondary">{attachmentFile.name}</span><Button size="small" variant="secondary" type="button" disabled={previewingAttachment} onclick={() => void previewAttachment()} class="min-h-10">{$t(previewingAttachment ? 'Reading file…' : 'Read file and suggest values')}</Button></div>{/if}
						{#if attachmentNotice}<Alert variant="plain" role="status" class="mt-3 text-sm text-ink-muted">{$t(attachmentNotice)}</Alert>{/if}
					</Card>
					<div class="flex justify-end border-t border-line pt-4"><Button size="medium" variant="primary" type="submit" disabled={savingEntry} class="disabled:cursor-wait disabled:opacity-60">{$t(savingEntry ? 'Saving…' : editingEntryId ? ACTION_LABELS.save : ACTION_LABELS.add)}</Button></div>
				</form>
			</Card>
			</Modal>
		{/if}

		<RecordTabs tabs={trackerTabs}>
		<Tabs.Content value="overview" class="mt-8 space-y-6">
		{#if entries.length === 0}
			<EmptyState variant="compact" title={$t('No measurements recorded.')} />
		{/if}
		{#if numericColumns.length > 0}
			<div class="grid gap-4 xl:grid-cols-2">
				{#each numericCharts as chart (chart.field.key)}
					<Card as="article" variant="surface" class="min-w-0 p-4 sm:p-5">
						<div>
							<h2 class="text-base font-semibold text-ink">{chart.field.label}</h2>
							<p class="mt-2 text-3xl font-semibold tabular-nums text-ink sm:text-4xl">{chart.latest ? formatMeasurement(chart.latest.value, undefined, $numberLocale) : '—'}{#if chart.field.unit}<span class="ml-1 text-base font-medium text-ink-muted">{chart.field.unit}</span>{/if}</p>
							<p class="mt-1 text-sm text-ink-muted">{chart.latest ? formatDate(chart.latest.at) : $t('No numeric values are available for this field yet.')}</p>
							<p class="mt-1 text-sm text-ink-secondary">{chart.summary}</p>
						</div>
						<Chart
							class="mt-5"
							title={$t('Measurements over time')}
							area="data"
							kind="line"
							unit={chart.field.unit ?? ''}
							seriesLabel={chart.field.label}
							summary={$t('Values recorded by date.')}
							formatValue={(value) => formatMeasurement(value, undefined, $numberLocale)}
							points={chart.series.map((point) => ({ label: formatDate(point.at), axisLabel: formatLocaleDate(point.at, { day: 'numeric', month: 'short' }), value: point.value }))}
						/>
					</Card>
				{/each}
			</div>
		{/if}
		{#if entries.length > 0 && nonNumericColumns.length > 0}
			<Card variant="surface" class="p-4 sm:p-5">
				<dl class="divide-y divide-line">
					{#each nonNumericColumns as field (field.key)}
						<div class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-baseline sm:gap-4">
							<dt class="text-sm text-ink-muted">{field.label}</dt>
							<dd class="break-words text-sm font-medium text-ink sm:text-right">{valueForEntry(entries[0], field.key)}</dd>
						</div>
					{/each}
				</dl>
			</Card>
		{/if}
		{#if entries.length > 0}
			<section aria-labelledby="recent-measurements-heading">
				<h2 id="recent-measurements-heading" class="mb-3 text-lg font-semibold text-ink">{$t('Recent measurements')}</h2>
				<Card variant="surface" class="overflow-hidden">
					<p id="recent-measurements-hint" class="px-4 pt-3 text-xs leading-5 text-ink-muted sm:hidden">{$t('Swipe or scroll horizontally to view all columns.')}</p>
					<Table.Root class="min-w-full border-collapse text-left" containerProps={{ class: 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink', role: 'region', 'aria-labelledby': 'recent-measurements-heading', 'aria-describedby': 'recent-measurements-hint', tabindex: 0 }}>
						<Table.Header class="bg-page text-xs text-ink-muted [&_tr]:border-0">
							<Table.Row variant="plain">
								<Table.Head scope="col" class="h-auto px-3 py-2 font-semibold text-ink-muted sm:px-4">{$t('Recorded at')}</Table.Head>
								{#each historyColumns as field (field.key)}<Table.Head scope="col" class="h-auto px-3 py-2 font-semibold text-ink-muted sm:px-4">{field.label}{field.unit ? ` (${field.unit})` : ''}</Table.Head>{/each}
							</Table.Row>
						</Table.Header>
						<Table.Body class="divide-y divide-line">
							{#each entries.slice(0, 5) as entry (entry.id)}
								<Table.Row variant="plain">
									<Table.Head scope="row" class="h-auto px-3 py-3 align-top font-medium text-ink-secondary sm:px-4"><time datetime={entry.recorded_at}>{formatDate(entry.recorded_at)}</time></Table.Head>
									{#each historyColumns as field (field.key)}<Table.Cell class="px-3 py-3 align-top text-ink-secondary sm:px-4">{valueForEntry(entry, field.key)}</Table.Cell>{/each}
								</Table.Row>
							{/each}
						</Table.Body>
					</Table.Root>
				</Card>
			</section>
		{/if}
		</Tabs.Content>
		<Tabs.Content value="history" class="mt-8">
		<section aria-labelledby="history-heading">
			<div class="flex flex-wrap items-end justify-between gap-3"><div><h2 id="history-heading" class="text-xl font-semibold text-ink">{$t("Measurement history")}</h2><p class="mt-1 text-sm text-ink-muted">{$t("The latest")} {formatNumber(entries.length)} {$t("entries you can view, newest first.")}</p></div></div>
			{#if entries.length === 0}
				<EmptyState title={$t('No measurements recorded.')} description="This history only includes entries you own or that an owner explicitly shared with you." class="mt-5" />
			{:else}
				<Card variant="surface" class="mt-5 overflow-hidden ">
					<p id="measurement-history-scroll-hint" class="px-4 pt-3 text-xs leading-5 text-ink-muted sm:hidden">{$t("Swipe or scroll horizontally to view all columns.")}</p>
					<Table.Root
						class="min-w-full border-collapse text-left"
						containerProps={{
							class: 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink',
							role: 'region',
							'aria-labelledby': 'history-heading',
							'aria-describedby': 'measurement-history-scroll-hint',
							tabindex: 0
						}}
					>
						<Table.Header class="bg-page text-xs text-ink-muted [&_tr]:border-0">
							<Table.Row variant="plain">
								<Table.Head scope="col" class="h-auto px-4 py-3 font-bold text-ink-muted sm:px-5">{$t("Recorded at")}</Table.Head>
								{#each historyColumns as field (field.key)}
									<Table.Head scope="col" class="h-auto px-4 py-3 font-bold text-ink-muted sm:px-5">{field.label}{field.unit ? ' (' + field.unit + ')' : ''}</Table.Head>
								{/each}
								<Table.Head scope="col" class="h-auto px-4 py-3 font-bold whitespace-normal text-ink-muted sm:px-5">{$t("Note")}</Table.Head>
								<Table.Head scope="col" class="h-auto p-0" aria-label={$t("Actions")} />
							</Table.Row>
						</Table.Header>
						<Table.Body class="divide-y divide-line">
							{#each entries as entry (entry.id)}
								<Table.Row variant="plain">
									<Table.Head scope="row" class="h-auto px-4 py-4 align-top text-ink-secondary sm:px-5">
										<time datetime={entry.recorded_at}>{formatDate(entry.recorded_at)}</time>
									</Table.Head>
									{#each historyColumns as field (field.key)}
										<Table.Cell class="px-4 py-4 align-top text-ink-secondary sm:px-5">{valueForEntry(entry, field.key)}</Table.Cell>
									{/each}
									<Table.Cell class="max-w-xs px-4 py-4 align-top whitespace-normal text-ink-muted sm:px-5">
										{entry.note ?? '—'}
										{#if entry.attachment}
											<a class="mt-2 block break-all text-xs font-medium text-accent-ink underline" href={entry.attachment.url}>{$t('View attached file')}: {entry.attachment.name}</a>
										{/if}
									</Table.Cell>
									<Table.Cell class="px-4 py-4 text-right align-top">
										{#if entry.can_edit}
											<div class="flex justify-end gap-2">
												<RowActions onEdit={() => beginEdit(entry)} onDelete={() => { deleteTargetEntry = entry; deleteModalOpen = true; }} />
											</div>
										{/if}
									</Table.Cell>
								</Table.Row>
							{/each}
						</Table.Body>
					</Table.Root>
					<p class="border-t border-line px-4 py-3 text-xs leading-5 text-ink-subtle">{$t("Showing {count} measurements. Values keep the field label and unit that were active when they were saved.", { count: entries.length })}</p>
				</Card>
				{#if hasMoreEntries && !moreEntriesError}<div class="mt-4 flex flex-col items-center gap-2"><div bind:this={loadMoreSentinel} class="h-px w-full" aria-hidden="true"></div><Button size="small" variant="secondary" type="button" onclick={() => void loadMoreEntries()} disabled={loadingMoreEntries} aria-live="polite" class="min-h-11 disabled:cursor-wait">{$t('Load more measurements')}</Button></div>{/if}
				{#if loadingMoreEntries}
					<Skeleton variant="line" label={$t('Loading older records…')} class="mt-3" />
				{:else if moreEntriesError}
					<ErrorState message={moreEntriesError} retry={() => void loadMoreEntries()} class="mt-3" />
				{/if}
			{/if}
		</section>
		</Tabs.Content>
		<Tabs.Content value="fields" class="mt-8">
		<section aria-labelledby="fields-heading">
			<h2 id="fields-heading" class="text-xl font-semibold text-ink">{$t('Fields')}</h2>
			{#if activeFields.length > 0}<Card variant="surface" class="mt-5 p-4"><ul class="divide-y divide-line">{#each activeFields as field (field.key)}<li class="flex flex-wrap justify-between gap-2 py-3 first:pt-0 last:pb-0"><span class="font-medium text-ink-secondary">{field.label}</span><span class="text-sm text-ink-muted">{$t(field.type === 'number' ? 'Number' : field.type === 'text' ? 'Text' : field.type === 'date' ? 'Date' : 'Yes / no')}{field.unit ? ` · ${field.unit}` : ''}</span></li>{/each}</ul></Card>{/if}
			{#if revisions.length > 0}
				<Card variant="surface" class="mt-5  p-5">
					<Collapsible.Root>
						<Collapsible.Trigger class="group flex w-full cursor-pointer items-center gap-1 text-left font-semibold text-ink-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
							<ChevronRight aria-hidden="true" class="size-3 shrink-0 group-data-[state=open]:rotate-90" />
							<span>{$t("Field history")} <span class="ml-1 text-sm font-normal text-ink-muted">({formatNumber(revisions.length)})</span></span>
						</Collapsible.Trigger>
						<Collapsible.Content><ol class="mt-4 divide-y divide-line">{#each revisions as revision (revision.version)}<li class="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between"><span class="text-sm text-ink-secondary">{$t("Version")} {revision.version} · {revision.schema.name} · {formatNumber(revision.schema.fields.length)} {$t(revision.schema.fields.length === 1 ? 'field' : 'fields')}</span><time datetime={revision.created_at} class="text-xs text-ink-subtle">{formatDate(revision.created_at)}</time></li>{/each}</ol></Collapsible.Content>
					</Collapsible.Root>
				</Card>
			{/if}
		</section>
		</Tabs.Content>
		</RecordTabs>
		{#if deleteTargetEntry}<ConfirmModal bind:open={deleteModalOpen} title={$t('Delete measurement?')} message={$t('Delete this measurement?')} busy={deletingEntryId === deleteTargetEntry.id} onConfirm={() => void deleteEntry(deleteTargetEntry!)} />{/if}
		{#if tracker}<ConfirmModal bind:open={deleteTrackerModalOpen} title={$t('Delete tracker?')} message={$t('Delete “{name}” and all its measurements?', { name: tracker.name })} busy={deletingTracker} onConfirm={() => void deleteTracker()} />{/if}
	</section>
{/if}
