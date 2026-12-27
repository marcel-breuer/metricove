<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { onMount } from 'svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { formatDate, formatDateTime, t } from '#lib/i18n';
	import { refreshUnreadCount } from '#lib/notifications';
	import {
		approvalDetailText,
		approvalFieldLabels,
		decidable,
		decideApprovals,
		fetchApprovals,
		summarizeBulk,
		type ApprovalAction
	} from '#lib/approvals';

	let actions = $state<ApprovalAction[]>([]);
	let selected = $state<string[]>([]);
	let busy = $state(true);
	let deciding = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	const pending = $derived(decidable(actions));
	const allSelected = $derived(pending.length > 0 && selected.length === pending.length);

	onMount(() => {
		void load();
	});

	async function load(): Promise<void> {
		loadError = '';
		busy = true;
		try {
			actions = await fetchApprovals();
			selected = selected.filter((id) => decidable(actions).some((action) => action.id === id));
		} catch {
			loadError = $t('Approvals are unavailable.');
		} finally {
			busy = false;
		}
	}

	function toggle(id: string): void {
		selected = selected.includes(id) ? selected.filter((value) => value !== id) : [...selected, id];
	}

	function toggleAll(): void {
		selected = allSelected ? [] : pending.map((action) => action.id);
	}

	function label(key: string): string {
		return $t(approvalFieldLabels[key] ?? key.replaceAll('_', ' '));
	}

	function isRecord(value: unknown): value is Record<string, unknown> {
		return typeof value === 'object' && value !== null && !Array.isArray(value);
	}

	function readableValue(value: unknown): string {
		if (Array.isArray(value)) return value.map((item) => readableValue(item)).join(' · ');
		if (isRecord(value)) return Object.entries(value).map(([key, item]) => `${label(key)}: ${readableValue(item)}`).join(' · ');
		if (typeof value === 'string') {
			try {
				const parsed: unknown = JSON.parse(value);
				if (isRecord(parsed) || Array.isArray(parsed)) return readableValue(parsed);
			} catch {
				return value;
			}
			return value;
		}
		return value === null || value === undefined ? $t('Not provided') : String(value);
	}

	function target(action: ApprovalAction): string {
		if (action.meter) return action.meter;
		const details = action.details ?? {};
		for (const key of ['recipe_id', 'meter_id', 'vehicle_id', 'task_id', 'tracker_id', 'list_id', 'widget_id', 'transaction_id', 'record_id']) {
			if (details[key] !== undefined) return `${$t(approvalFieldLabels[key] ?? key)} #${readableValue(details[key])}`;
		}
		return action.action;
	}

	function actionTitle(action: ApprovalAction): string {
		return action.meter ? $t('Add a utility reading') : $t(action.action);
	}

	function hasBeforeAfter(value: unknown): value is Record<string, unknown> & { before: unknown; after: unknown } {
		return isRecord(value) && 'before' in value && 'after' in value;
	}

	function detailsFor(action: ApprovalAction): Array<[string, unknown]> {
		return Object.entries(action.details ?? {}).filter(([key]) => !['idempotency_key', 'expected_version'].includes(key));
	}

	async function decide(ids: string[], decision: 'approve' | 'reject'): Promise<void> {
		if (ids.length === 0) return;
		deciding = true;
		error = '';
		message = '';
		try {
			const { done, failed } = summarizeBulk(await decideApprovals(ids, decision));
			message = decision === 'approve'
				? $t('{count} approved', { count: done })
				: $t('{count} rejected', { count: done });
			if (failed.length > 0) error = $t('{count} could not be updated. They may have expired or changed.', { count: failed.length });
			selected = [];
			await load();
			await refreshUnreadCount();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('The actions could not be updated.');
		} finally {
			deciding = false;
		}
	}
</script>

<svelte:head>
	<title>{$t('Approvals')} {$t('· Metricove')}</title>
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading eyebrow="Household" title="Approvals" description="Review each requested change before Metricove saves it." />
	{#if error}
		<Notice tone="error" message={error} class="mt-5" />
	{/if}
	{#if message}
		<Notice tone="success" class="mt-5" message={message} />
	{/if}
	<Card variant="surface" class="mt-7  p-5 sm:p-6">
		{#if pending.length > 0}
			<div class="flex flex-wrap items-center justify-between gap-3">
				<div class="flex items-center gap-3 text-sm text-ink-secondary">
					<Checkbox id="select-all-pending" checked={allSelected} onCheckedChange={toggleAll} />
					<label for="select-all-pending">{$t('Select all pending')}</label>
				</div>
				<div class="flex flex-wrap gap-2">
					<Button size="small" disabled={selected.length === 0 || deciding} onclick={() => void decide(selected, 'approve')}>{$t('Approve selected changes')}</Button>
					<Button variant="secondary" size="small" disabled={selected.length === 0 || deciding} onclick={() => void decide(selected, 'reject')}>{$t('Reject selected changes')}</Button>
				</div>
			</div>
		{/if}
		{#if busy && actions.length === 0}
			<Skeleton variant="list" label={$t('Loading approvals…')} class="py-6" />
		{:else if loadError && actions.length === 0}
			<ErrorState message={loadError} retry={() => void load()} class="my-6" />
		{:else if actions.length === 0}
			<EmptyState title={$t('No pending actions.')} class="my-6" />
		{:else}
			<ul class="mt-4 space-y-3">
				{#each actions as action (action.id)}
					<li>
						<Card as="article" variant="inset" class="p-4 sm:p-5">
							<div class="flex flex-col gap-4 sm:flex-row sm:items-start">
								{#if action.state === 'pending'}
									<Checkbox class="mt-1" aria-label={$t('Select {title}', { title: actionTitle(action) })} checked={selected.includes(action.id)} onCheckedChange={() => toggle(action.id)} />
								{/if}
								<div class="min-w-0 flex-1">
									<h2 class="text-base font-semibold text-ink">{actionTitle(action)}</h2>
									<p class="mt-1 text-xs text-ink-muted">{$t('Requested by {name}', { name: action.token_name })} · {$t('Expires')} {formatDateTime(action.expires_at)}</p>
									<dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
										<div><dt class="text-xs font-medium text-ink-subtle">{$t('Target')}</dt><dd class="mt-0.5 break-words font-medium text-ink-secondary">{target(action)}</dd></div>
										{#if action.meter}
											<div><dt class="text-xs font-medium text-ink-subtle">{$t('Before')}</dt><dd class="mt-0.5 break-words text-ink-secondary">{$t('Existing readings stay unchanged.')}</dd></div>
											<div><dt class="text-xs font-medium text-ink-subtle">{$t('After approval')}</dt><dd class="mt-0.5 break-words text-ink-secondary">{$t('New reading: {value} {unit} on {date}', { value: approvalDetailText('value', action.value ?? ''), unit: readableValue(action.unit), date: action.reading_date ? formatDate(action.reading_date) : '' })}</dd></div>
										{:else if hasBeforeAfter(action.summary)}
											<div><dt class="text-xs font-medium text-ink-subtle">{$t('Before')}</dt><dd class="mt-0.5 break-words text-ink-secondary">{readableValue(action.summary.before)}</dd></div>
											<div><dt class="text-xs font-medium text-ink-subtle">{$t('After approval')}</dt><dd class="mt-0.5 break-words text-ink-secondary">{readableValue(action.summary.after)}</dd></div>
										{/if}
									</dl>
									{#if action.meter && action.note}<p class="mt-3 text-sm text-ink-muted">{$t('Note')}: {readableValue(action.note)}</p>{/if}
									{#if !action.meter && action.summary && !hasBeforeAfter(action.summary)}<div class="mt-3 rounded-xl bg-page/70 p-3"><p class="text-xs font-medium text-ink-subtle">{$t('Requested change')}</p><p class="mt-1 text-sm leading-6 text-ink-secondary">{readableValue(action.summary)}</p></div>
									{:else if !action.meter && detailsFor(action).length > 0}<dl class="mt-3 rounded-xl bg-page/70 p-3 text-sm">{#each detailsFor(action) as [key, value] (key)}<div class="grid gap-1 py-1 sm:grid-cols-[minmax(0,10rem)_1fr] sm:gap-3"><dt class="text-xs font-medium text-ink-subtle">{label(key)}</dt><dd class="break-words text-ink-secondary">{approvalDetailText(key, value)}</dd></div>{/each}</dl>{/if}
									<p class="mt-3 text-xs text-ink-subtle">{$t('Nothing is saved until you approve this change.')}</p>
								</div>
								{#if action.state === 'pending'}
									<div class="flex flex-wrap gap-2 sm:shrink-0 sm:pt-1">
										<Button size="small" class="whitespace-normal" disabled={deciding} onclick={() => void decide([action.id], 'approve')}>{$t('Approve this change')}</Button>
										<Button variant="secondary" size="small" class="whitespace-normal" disabled={deciding} onclick={() => void decide([action.id], 'reject')}>{$t('Reject this change')}</Button>
									</div>
								{:else}
									<p class="shrink-0 text-sm text-positive">{$t('Approved')}</p>
								{/if}
							</div>
						</Card>
					</li>
				{/each}
			</ul>
		{/if}
	</Card>
</section>
