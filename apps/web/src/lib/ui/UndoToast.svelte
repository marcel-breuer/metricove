<script lang="ts">
	import Button from '#lib/ui/Button.svelte';
	import { onMount } from 'svelte';
	import { pauseUndo, resumeUndo, runUndo, subscribeUndo, type UndoAction } from '#lib/undo';
	import { t } from '#lib/i18n';

	let action = $state<UndoAction | null>(null);
	let unsubscribe = () => {};
	onMount(() => {
		unsubscribe = subscribeUndo((next) => (action = next));
		return () => unsubscribe();
	});
</script>

{#if action}
	<div class="fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-lg items-center justify-between gap-4 rounded-lg border border-line bg-surface p-4 shadow-lg" role="status" aria-live="polite" onmouseenter={pauseUndo} onmouseleave={resumeUndo} onfocusin={pauseUndo} onfocusout={resumeUndo}>
		<span>{$t(action.message)}</span>
		{#if action.undo}
			<Button size="small" variant="secondary" type="button" onclick={() => void runUndo()}>{$t('Undo')}</Button>
		{/if}
	</div>
{/if}
