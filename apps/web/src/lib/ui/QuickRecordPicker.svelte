<script lang="ts">
	import { Alert } from '#lib/components/ui/alert/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from './Button.svelte';
	import Modal from './Modal.svelte';
import { t } from '#lib/i18n';

	let {
		open = $bindable(false),
		title,
		description,
		emptyMessage,
		busy = false,
		records,
		onSelect
	}: {
		open?: boolean;
		title: string;
		description: string;
		emptyMessage: string;
		busy?: boolean;
		records: Array<{ id: number; label: string }>;
		onSelect: (id: number) => void;
	} = $props();

	let selectedId = $state('');

	$effect(() => {
		if (open) selectedId = '';
	});
</script>

<Modal bind:open {title} {description}>
	{#if busy}
		<p role="status" class="text-sm text-ink-muted">{$t('Loading records…')}</p>
	{:else if records.length === 0}
		<Alert variant="plain" role="status" class="text-sm leading-6 text-ink-muted">{emptyMessage}</Alert>
	{:else}
		<label for="quick-record-picker" class="block text-sm font-medium text-ink-secondary">{$t('Record')}</label>
		<NativeSelect.Root id="quick-record-picker" variant="glass" bind:value={selectedId} required class="mt-2">
			<NativeSelect.Option value="">{$t('Choose a record')}</NativeSelect.Option>
			{#each records as record (record.id)}
				<NativeSelect.Option value={String(record.id)}>{record.label}</NativeSelect.Option>
			{/each}
		</NativeSelect.Root>
		{#snippet footer()}
			<Button variant="secondary" type="button" onclick={() => (open = false)}>{$t('Cancel')}</Button>
			<Button type="button" disabled={!selectedId} onclick={() => { const id = Number(selectedId); open = false; onSelect(id); }}>{$t('Continue')}</Button>
		{/snippet}
	{/if}
</Modal>
