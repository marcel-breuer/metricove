<script lang="ts">
	import Button from '#lib/ui/Button.svelte';
	import { t } from '#lib/i18n';
	import { parseQuickAdd } from '#lib/quick-add';
	import {
		allowedQuickAddTargets,
		quickAddFormHref,
		quickAddPreview,
		quickAddSavesDirectly,
		quickAddTargetLabels,
		saveQuickAdd,
		type QuickAddParsed
	} from '#lib/quick-add-actions';
	import type { AvailableModule } from '#lib/app-shell';

	type Props = {
		query: string;
		modules: AvailableModule[];
		isAdmin: boolean;
		onOpenForm: (href: string) => void;
		onSaved: (target: QuickAddParsed['target']) => void;
	};

	let { query, modules, isAdmin, onOpenForm, onSaved }: Props = $props();

	let saving = $state(false);
	let failure = $state('');

	const parsed = $derived(parseQuickAdd(query));
	const allowed = $derived(allowedQuickAddTargets(modules, isAdmin));
	const match = $derived<QuickAddParsed | null>(parsed && 'target' in parsed && allowed.has(parsed.target) ? parsed : null);
	// Ambiguous input still offers the prefilled form for the first target the member may create.
	const ambiguousTarget = $derived(parsed && 'candidates' in parsed ? parsed.candidates.find((target) => allowed.has(target)) ?? null : null);

	async function confirm(current: QuickAddParsed): Promise<void> {
		failure = '';
		saving = true;
		try {
			await saveQuickAdd(current);
			onSaved(current.target);
		} catch (cause) {
			failure = cause instanceof Error ? cause.message : 'The quick add could not be saved.';
		} finally {
			saving = false;
		}
	}
</script>

{#if match}
	<section class="mx-2 mb-2 rounded-lg border border-line bg-surface-subtle p-3" aria-label={$t('Quick add')}>
		<p class="text-xs font-semibold uppercase tracking-wide text-ink-muted">{$t('Quick add')} · {$t(quickAddTargetLabels[match.target])}</p>
		<dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
			{#each quickAddPreview(match) as row (row.label)}
				<dt class="text-ink-muted">{$t(row.label)}</dt>
				<dd class="min-w-0 truncate text-ink">{row.value}</dd>
			{/each}
		</dl>
		{#if failure}
			<p role="alert" class="mt-2 text-sm text-danger">{$t(failure)}</p>
		{/if}
		<div class="mt-3 flex flex-wrap gap-2">
			{#if quickAddSavesDirectly(match.target)}
				<Button type="button" size="small" disabled={saving} onclick={() => void confirm(match)}>{$t('Save')}</Button>
			{/if}
			<Button type="button" size="small" variant="secondary" onclick={() => onOpenForm(quickAddFormHref(match.target))}>{$t('Open form')}</Button>
		</div>
	</section>
{:else if ambiguousTarget}
	<section class="mx-2 mb-2 rounded-lg border border-line bg-surface-subtle p-3" aria-label={$t('Quick add')}>
		<p class="text-sm text-ink-secondary">{$t('Not sure what to add. Open the form to fill in the details.')}</p>
		<div class="mt-3">
			<Button type="button" size="small" variant="secondary" onclick={() => onOpenForm(quickAddFormHref(ambiguousTarget))}>{$t('Open form')}</Button>
		</div>
	</section>
{/if}
