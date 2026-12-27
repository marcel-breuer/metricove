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
	import { formatDate, formatDateTime, t, uiLanguage } from '#lib/i18n';
	import { cookQuantityLabel, type CookResult } from '#lib/cook-recipe';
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

	/** Batches list each change as "1. Title" with JSON text. Other strings stay exactly as sent. */
	function nested(key: string, value: unknown): object | null {
		if (typeof value === 'object') return value;
		if (typeof value !== 'string' || !/^\d+\. /.test(key)) return null;
		try {
			return JSON.parse(value) as object;
		} catch {
			return null;
		}
	}

	function valueText(key: string, value: unknown): string {
		if (value === null || value === undefined || value === '') return $t('Not set');
		if (typeof value === 'boolean') return $t(value ? 'Yes' : 'No');
		if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}T[\d:.]+(Z|[+-]\d{2}:\d{2})$/.test(value)) return formatDateTime(value);
		const content = nested(key, value);
		if (Array.isArray(content)) return content.map((item) => valueText('', item)).join(' · ');
		if (content) return visibleDetails(content).map(([name, item]) => `${label(name)}: ${valueText(name, item)}`).join(', ');
		return approvalDetailText(key, value);
	}

	function visibleDetails(details: object): Array<[string, unknown]> {
		return Object.entries(details).filter(([key]) => !['idempotency_key', 'expected_version'].includes(key));
	}

	/** Only cooking a recipe sends a summary: what leaves the pantry. */
	function pantryLines(action: ApprovalAction): string[] {
		const summary = action.summary as Partial<CookResult> | null | undefined;
		return (summary?.ingredients ?? []).map((item) => `${item.name}: ${$t('Deducted')} ${cookQuantityLabel(item.deducted, item.unit, $uiLanguage)}; ${$t('Missing')} ${cookQuantityLabel(item.shortfall, item.unit, $uiLanguage)}`);
	}

	function actionTitle(action: ApprovalAction): string {
		if (action.meter) return $t('Add a utility reading');
		const batch = /^Batch of (\d+) changes$/.exec(action.action);
		return batch ? $t('Batch of {count} changes', { count: Number(batch[1]) }) : $t(action.action);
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
							<div class="flex flex-wrap items-start gap-x-3 gap-y-4 sm:flex-nowrap">
								{#if action.state === 'pending'}
									<Checkbox class="mt-1" aria-label={$t('Select {title}', { title: actionTitle(action) })} checked={selected.includes(action.id)} onCheckedChange={() => toggle(action.id)} />
								{/if}
								<div class="min-w-0 flex-1">
									<h2 class="text-base font-semibold text-ink">{actionTitle(action)}</h2>
									<p class="mt-1 text-xs text-ink-muted">{$t('Requested by {name}', { name: action.token_name })} · {$t('Expires')} {formatDateTime(action.expires_at)}</p>
									{#if action.meter}
										<dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
											<div><dt class="text-xs font-medium text-ink-subtle">{$t('Meter')}</dt><dd class="mt-0.5 break-words font-medium text-ink-secondary">{action.meter}</dd></div>
											<div><dt class="text-xs font-medium text-ink-subtle">{$t('After approval')}</dt><dd class="mt-0.5 break-words text-ink-secondary">{$t('New reading: {value} {unit} on {date}', { value: approvalDetailText('value', action.value ?? ''), unit: action.unit ?? '', date: action.reading_date ? formatDate(action.reading_date) : '' })}<span class="mt-1 block text-xs text-ink-muted">{$t('Existing readings stay unchanged.')}</span></dd></div>
										</dl>
									{/if}
									{#if action.meter && action.note}<p class="mt-3 text-sm text-ink-muted">{$t('Note')}: {action.note}</p>{/if}
									{#if pantryLines(action).length > 0}<div class="mt-3 rounded-xl bg-page/70 p-3 text-sm text-ink-secondary"><p class="text-xs font-medium text-ink-subtle">{$t('Pantry')}</p><ul class="mt-1 space-y-1">{#each pantryLines(action) as line, index (index)}<li>{line}</li>{/each}</ul></div>{/if}
									{#if !action.meter && visibleDetails(action.details ?? {}).length > 0}<dl class="mt-3 rounded-xl bg-page/70 p-3 text-sm">{#each visibleDetails(action.details ?? {}) as [key, value] (key)}<div class="grid gap-1 py-1 sm:grid-cols-[minmax(0,10rem)_1fr] sm:gap-3"><dt class="text-xs font-medium text-ink-subtle">{label(key)}</dt><dd class="break-words text-ink-secondary">{valueText(key, value)}</dd></div>{/each}</dl>{/if}
									{#if action.state === 'pending'}<p class="mt-3 text-xs text-ink-subtle">{$t('Nothing is saved until you approve this change.')}</p>{/if}
								</div>
								{#if action.state === 'pending'}
									<div class="flex w-full flex-wrap gap-2 pl-8 sm:w-auto sm:shrink-0 sm:pt-1 sm:pl-0">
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
