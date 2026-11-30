<script lang="ts">
	import { t } from '#lib/i18n';
	import { ACTION_LABELS } from '#lib/action-labels';
	import Button from './Button.svelte';
	import ActionGroup from './ActionGroup.svelte';

	let {
		onEdit,
		onDelete,
		onRemove,
		class: className = ''
	}: {
		onEdit?: () => void;
		onDelete?: () => void;
		onRemove?: () => void;
		class?: string;
	} = $props();
</script>

<ActionGroup class={className}>
	{#if onEdit}
		<Button type="button" variant="secondary" size="small" onclick={onEdit}>{$t(ACTION_LABELS.edit)}</Button>
	{/if}
	{#if onDelete}
		<Button type="button" variant="ghost" size="small" class="text-destructive" onclick={onDelete}>{$t(ACTION_LABELS.delete)}</Button>
	{:else if onRemove}
		<Button type="button" variant="ghost" size="small" onclick={onRemove}>{$t(ACTION_LABELS.remove)}</Button>
	{/if}
</ActionGroup>
