<script lang="ts">
	import { onMount } from 'svelte';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import Button from '#lib/ui/Button.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import IconActionRow from '#lib/ui/IconActionRow.svelte';
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import { formatDateTime, t, visibilityLabel } from '#lib/i18n';
	import {
		actionLabels, deleteRule, fetchHistory, fetchRules, resultLabels, runErrorLabels, toggleRule, triggerLabels,
		type AutomationRule, type AutomationRun, type OwnedRule
	} from '#lib/automations';
	import AutomationForm from './AutomationForm.svelte';

	let rules = $state<AutomationRule[]>([]);
	let page = $state(1);
	let lastPage = $state(1);
	let loading = $state(true);
	let loadError = $state(false);
	let mutationError = $state('');
	let busyRule = $state<number | null>(null);
	let editorOpen = $state(false);
	let editing = $state<OwnedRule>();
	let confirmOpen = $state(false);
	let deleting = $state<OwnedRule>();
	let historyOpen = $state(false);
	let historyRule = $state<OwnedRule>();
	let historyLoading = $state(false);
	let historyError = $state(false);
	let runs = $state<AutomationRun[]>([]);

	onMount(() => { void load(); });

	async function load(nextPage = page): Promise<void> {
		loading = true;
		loadError = false;
		try {
			const result = await fetchRules(nextPage);
			if (nextPage > result.meta.last_page) {
				await load(result.meta.last_page);
				return;
			}
			rules = result.rules;
			page = result.meta.current_page;
			lastPage = result.meta.last_page;
		} catch {
			loadError = true;
		} finally {
			loading = false;
		}
	}

	function openEditor(rule?: OwnedRule): void {
		editing = rule;
		editorOpen = true;
	}

	function saved(rule: OwnedRule): void {
		editorOpen = false;
		if (editing) rules = rules.map((previous) => previous.id === rule.id ? rule : previous);
		else void load(1);
	}

	async function toggle(rule: OwnedRule): Promise<void> {
		busyRule = rule.id;
		mutationError = '';
		try {
			const response = await toggleRule(rule);
			rules = rules.map((previous) => previous.id === rule.id ? response.rule : previous);
		} catch {
			mutationError = 'Could not change the rule status. Check module access and try again.';
		} finally {
			busyRule = null;
		}
	}

	async function remove(): Promise<void> {
		if (!deleting) return;
		busyRule = deleting.id;
		mutationError = '';
		try {
			await deleteRule(deleting.id);
			confirmOpen = false;
			await load();
		} catch {
			confirmOpen = false;
			mutationError = 'Could not delete the rule.';
		} finally {
			busyRule = null;
		}
	}

	async function openHistory(rule: OwnedRule): Promise<void> {
		historyRule = rule;
		historyOpen = true;
		historyLoading = true;
		historyError = false;
		runs = [];
		try {
			const response = await fetchHistory(rule.id);
			if (historyRule?.id === rule.id) runs = response.runs;
		} catch {
			if (historyRule?.id === rule.id) historyError = true;
		} finally {
			if (historyRule?.id === rule.id) historyLoading = false;
		}
	}

	function lastRunText(run: AutomationRun): string {
		const text = $t('Last run {date} · {result}', { date: formatDateTime(run.ran_at), result: $t(resultLabels[run.result]) });
		return run.error ? `${text} ${$t(runErrorLabels[run.error])}` : text;
	}
</script>

<svelte:head>
	<title>{$t('Automations')} {$t('· Metricove')}</title>
</svelte:head>

<section class="mx-auto w-full max-w-5xl">
	<PageHeading title={$t('Automations')} description={$t('Set up rules for recurring household tasks and reminders.')}>
		{#snippet actions()}
			<Button onclick={() => openEditor()}>{$t('New rule')}</Button>
		{/snippet}
	</PageHeading>

	<div class="mt-6 space-y-4">
		{#if mutationError}
			<Notice tone="error" message={$t(mutationError)} />
		{/if}
		{#if loading}
			<Skeleton variant="list" label={$t('Loading automations')} />
		{:else if loadError}
			<ErrorState message={$t('Could not load automations.')} retry={() => void load()} />
		{:else if rules.length === 0}
			<EmptyState title={$t('No automation rules yet')} />
		{:else}
			<Card variant="surface" class="px-4 sm:px-6">
				<ul class="divide-y divide-line border-y border-line">
					{#each rules as rule (rule.id)}
						<li>
							<IconActionRow area="data" icon="settings" title={rule.name} meta={`${$t(rule.enabled ? 'Enabled' : 'Paused')} · ${$t(visibilityLabel(rule.visibility))} · ${$t(triggerLabels[rule.trigger])} → ${$t(actionLabels[rule.action])}`} note={rule.can_manage && rule.last_run ? lastRunText(rule.last_run) : undefined} muted={!rule.enabled}>
								{#snippet children()}
									{#if rule.can_manage}
										<Button variant={rule.enabled ? 'secondary' : 'primary'} size="small" disabled={busyRule !== null} onclick={() => void toggle(rule)}>{$t(rule.enabled ? 'Pause' : 'Enable')}</Button>
										<DropdownMenu.Root>
											<DropdownMenu.Trigger disabled={busyRule !== null}>
												{#snippet child({ props })}<button {...props} type="button" class="grid size-11 place-items-center rounded-full text-ink-muted hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label={$t('Actions for {title}', { title: rule.name })}><MoreHorizontal aria-hidden="true" class="size-5" /></button>{/snippet}
											</DropdownMenu.Trigger>
											<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
												<DropdownMenu.Item onSelect={() => openEditor(rule)}>{$t('Edit')}</DropdownMenu.Item>
												<DropdownMenu.Item onSelect={() => void openHistory(rule)}>{$t('Run history')}</DropdownMenu.Item>
												<DropdownMenu.Separator />
												<DropdownMenu.Item variant="destructive" onSelect={() => { deleting = rule; confirmOpen = true; }}>{$t('Delete')}</DropdownMenu.Item>
											</DropdownMenu.Content>
										</DropdownMenu.Root>
									{/if}
								{/snippet}
							</IconActionRow>
						</li>
					{/each}
				</ul>
			</Card>
			{#if lastPage > 1}
				<div class="flex items-center justify-between gap-2">
					<Button size="small" variant="secondary" disabled={page === 1} onclick={() => void load(page - 1)}>{$t('Previous')}</Button>
					<span class="text-sm tabular-nums text-ink-muted">{$t('Page {page} of {total}', { page, total: lastPage })}</span>
					<Button size="small" variant="secondary" disabled={page === lastPage} onclick={() => void load(page + 1)}>{$t('Next')}</Button>
				</div>
			{/if}
		{/if}
	</div>
</section>

<Modal bind:open={editorOpen} title={$t(editing ? 'Edit rule' : 'New rule')}>
	{#if editorOpen}
		<AutomationForm rule={editing} onSaved={saved} onCancel={() => { editorOpen = false; }} />
	{/if}
</Modal>
<ConfirmModal bind:open={confirmOpen} title={$t('Delete rule')} message={$t('Delete this rule and its run history?')} busy={busyRule !== null} onConfirm={remove} />
<Modal bind:open={historyOpen} title={$t('Run history')} description={historyRule?.name}>
	{#if historyLoading}
		<Skeleton variant="list" label={$t('Loading run history')} />
	{:else if historyError}
		<ErrorState message={$t('Could not load run history.')} retry={() => { if (historyRule) void openHistory(historyRule); }} />
	{:else if runs.length === 0}
		<EmptyState title={$t('This rule has no runs yet')} />
	{:else}
		<ul class="divide-y divide-line">
			{#each runs as run (run.id)}
				<li class="space-y-1 py-3">
					<div class="flex flex-wrap items-baseline justify-between gap-2">
						<span class="font-medium">{$t(resultLabels[run.result])}</span>
						<time class="text-sm text-ink-muted" datetime={run.ran_at}>{formatDateTime(run.ran_at)}</time>
					</div>
					{#if run.error}<p class="text-sm text-ink-secondary">{$t(runErrorLabels[run.error])}</p>{/if}
				</li>
			{/each}
		</ul>
	{/if}
</Modal>
