<script lang="ts">
	import { ACTION_LABELS } from '#lib/action-labels';
	import { AlertDialogCancel } from '#lib/components/ui/alert-dialog/index.js';
	import Modal from './Modal.svelte';
	import { t } from '#lib/i18n';
	import Button from './Button.svelte';

	let {
		open = $bindable(false),
		title,
		message,
		confirmLabel = ACTION_LABELS.delete,
		busy = false,
		onConfirm
	}: {
		open?: boolean;
		title: string;
		message: string;
		confirmLabel?: string;
		busy?: boolean;
		onConfirm: () => void | Promise<void>;
	} = $props();
</script>

<Modal bind:open {title} confirmation={message}>
	{#snippet footer()}
		<AlertDialogCancel variant="ghost" type="button" disabled={busy}>{$t(ACTION_LABELS.cancel)}</AlertDialogCancel>
		<Button variant="destructive" size="small" type="button" disabled={busy} onclick={() => void onConfirm()}>{busy ? $t('Working…') : $t(confirmLabel)}</Button>
	{/snippet}
</Modal>
