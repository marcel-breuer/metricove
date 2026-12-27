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
	<div class="surface-card fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-lg items-center justify-between gap-4 p-4" role="status" aria-live="polite" onmouseenter={pauseUndo} onmouseleave={resumeUndo} onfocusin={pauseUndo} onfocusout={resumeUndo}>
		<span>{$t(action.message)}</span>
		{#if action.undo}
			<Button size="small" variant="secondary" type="button" onclick={() => void runUndo()}>{$t('Undo')}</Button>
		{/if}
	</div>
{/if}
