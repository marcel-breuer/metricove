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
	import { formatDateTime, t } from '#lib/i18n';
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
	<PageHeading eyebrow="Household" title="Approvals" description="Review changes that connected MCP clients want to save." />
	{#if error}
		<Notice tone="error" message={error} class="mt-5" />
	{/if}
	{#if message}
		<Notice tone="success" class="mt-5" message={message} />
	{/if}
	<Card variant="glass" class="mt-7 rounded-[20px] p-5 sm:p-6">
		<div class="flex flex-wrap items-center justify-between gap-3">
			<div class="flex items-center gap-3 text-sm text-ink-secondary">
				<Checkbox id="select-all-pending" checked={allSelected} disabled={pending.length === 0} onCheckedChange={toggleAll} />
				<label for="select-all-pending">{$t('Select all pending')}</label>
			</div>
			<div class="flex flex-wrap gap-2">
				<Button size="small" disabled={selected.length === 0 || deciding} onclick={() => void decide(selected, 'approve')}>{$t('Approve selected')}</Button>
				<Button variant="secondary" size="small" disabled={selected.length === 0 || deciding} onclick={() => void decide(selected, 'reject')}>{$t('Reject selected')}</Button>
			</div>
		</div>
		{#if busy && actions.length === 0}
			<Skeleton variant="list" label={$t('Loading approvals…')} class="py-6" />
		{:else if loadError && actions.length === 0}
			<ErrorState message={loadError} retry={() => void load()} class="my-6" />
		{:else if actions.length === 0}
			<EmptyState title={$t('No pending actions.')} class="my-6" />
		{:else}
			<ul class="mt-4 space-y-4">
				{#each actions as action (action.id)}
					<li>
						<Card as="article" variant="inset" class="p-4">
							<div class="flex items-start gap-3">
								{#if action.state === 'pending'}
									<Checkbox class="mt-1" aria-label={$t(action.action)} checked={selected.includes(action.id)} onCheckedChange={() => toggle(action.id)} />
								{/if}
								<div class="min-w-0 flex-1">
									<h2 class="font-semibold text-ink">{action.meter ?? $t(action.action)}</h2>
									<p class="mt-1 text-xs text-ink-muted">{action.token_name} · {$t('Expires')} {formatDateTime(action.expires_at)}</p>
									<dl class="mt-3 space-y-2 text-sm">
										{#each Object.entries(action.details ?? {}) as [key, value] (key)}
											<div class="grid grid-cols-[minmax(0,8rem)_1fr] gap-3">
												<dt class="break-words text-ink-subtle">{label(key)}</dt>
												<dd class="break-words text-ink-secondary">{approvalDetailText(key, value)}</dd>
											</div>
										{/each}
									</dl>
								</div>
								{#if action.state === 'pending'}
									<div class="flex shrink-0 gap-2">
										<Button size="small" disabled={deciding} onclick={() => void decide([action.id], 'approve')}>{$t('Approve')}</Button>
										<Button variant="secondary" size="small" disabled={deciding} onclick={() => void decide([action.id], 'reject')}>{$t('Reject')}</Button>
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
