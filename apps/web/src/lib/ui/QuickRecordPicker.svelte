<script lang="ts">
	import EmptyState from './EmptyState.svelte';
	import ErrorState from './ErrorState.svelte';
	import Skeleton from './Skeleton.svelte';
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
		loadError,
		onRetry,
		records,
		onSelect
	}: {
		open?: boolean;
		title: string;
		description: string;
		emptyMessage: string;
		busy?: boolean;
		loadError?: string;
		onRetry?: () => void;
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
		<Skeleton variant="line" label={$t('Loading records…')} />
	{:else if loadError && onRetry}
		<ErrorState message={loadError} retry={onRetry} />
	{:else if records.length === 0}
		<EmptyState variant="compact" title={emptyMessage} />
	{:else}
		<label for="quick-record-picker" class="block text-sm font-medium text-ink-secondary">{$t('Record')}</label>
		<NativeSelect.Root id="quick-record-picker" variant="soft" bind:value={selectedId} required class="mt-2">
			<NativeSelect.Option value="">{$t('Choose a record')}</NativeSelect.Option>
			{#each records as record (record.id)}
				<NativeSelect.Option value={String(record.id)}>{record.label}</NativeSelect.Option>
			{/each}
		</NativeSelect.Root>
		{#snippet footer()}
			<Button variant="secondary" type="button" onclick={() => (open = false)}>{$t('Cancel')}</Button>
			<Button type="button" data-primary disabled={!selectedId} onclick={() => { const id = Number(selectedId); open = false; onSelect(id); }}>{$t('Continue')}</Button>
		{/snippet}
	{/if}
</Modal>
