<script lang="ts">
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import * as Table from '#lib/components/ui/table/index.js';
	import Button from './Button.svelte';
	import Notice from './Notice.svelte';
	import { MCP_MODULES, MCP_MODULE_LABELS, cellState, columnApplies, bulkTogglePermissions, permissionColumnState, togglePermission, type McpModulePermission, type McpPermissionColumn } from '#lib/mcp-permissions';
	import { t } from '#lib/i18n';

	let { permissions, savedPermissions, busy = false, message = '', error = '', onChange, onSave, onDiscard }: {
		permissions: Record<string, McpModulePermission>;
		savedPermissions: Record<string, McpModulePermission>;
		busy?: boolean; message?: string; error?: string;
		onChange: (permissions: Record<string, McpModulePermission>) => void;
		onSave: (event: SubmitEvent) => void;
		onDiscard: () => void;
	} = $props();
	const columns: { id: McpPermissionColumn; label: string }[] = [
		{ id: 'read', label: 'Read' }, { id: 'write', label: 'Write' }, { id: 'approveChanges', label: 'Approval for changes' }, { id: 'approveDeletes', label: 'Approval for deletes' }
	];
	const dirty = $derived(JSON.stringify(permissions) !== JSON.stringify(savedPermissions));
	function toggle(module: string, column: McpPermissionColumn, checked: boolean): void {
		onChange({ ...permissions, [module]: togglePermission(permissions[module], column, checked) });
	}
	function toggleAll(column: McpPermissionColumn): void {
		const state = permissionColumnState(permissions, column);
		onChange(bulkTogglePermissions(permissions, column, !state.checked));
	}
</script>

<form class="mt-5" onsubmit={onSave}>
	<p class="mb-3 text-sm text-ink-muted">{$t('Choose what each token can read, change, or approve. Empty boxes keep that capability unavailable.')}</p>
	<div class="mb-3 grid grid-cols-2 gap-2 sm:hidden">
		{#each columns as column}
			{@const state = permissionColumnState(permissions, column.id)}
			<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-line px-3 text-xs text-ink-secondary"><Checkbox checked={state.checked} indeterminate={state.indeterminate} disabled={state.applicable === 0} aria-label={$t('Toggle all {column}', { column: $t(column.label) })} onCheckedChange={() => toggleAll(column.id)} class="size-5" />{$t('All')}: {$t(column.label)}</label>
		{/each}
	</div>
	<div class="hidden overflow-hidden rounded-xl border border-line sm:block">
		<Table.Root class="w-full text-sm max-sm:block" role="table">
			<Table.Header class="max-sm:hidden">
				<Table.Row class="border-line">
					<Table.Head class="w-[30%]">{$t('Module')}</Table.Head>
					{#each columns as column}
						{@const state = permissionColumnState(permissions, column.id)}
						<Table.Head class="text-center"><label class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 px-2"><Checkbox checked={state.checked} indeterminate={state.indeterminate} disabled={state.applicable === 0} aria-label={`${$t('All')} ${$t(column.label)}`} onCheckedChange={() => toggleAll(column.id)} class="size-5" /><span>{$t(column.label)}</span></label></Table.Head>
					{/each}
				</Table.Row>
			</Table.Header>
			<Table.Body>
				{#each MCP_MODULES as module (module)}
					{@const permission = permissions[module]}
					<Table.Row class="border-line">
						<Table.Cell class="font-medium text-ink">{$t(MCP_MODULE_LABELS[module])}</Table.Cell>
						{#each columns as column}
							{@const state = cellState(permission, column.id)}
							<Table.Cell class="p-0 text-center">
								<label class="flex min-h-11 w-full min-w-0 cursor-pointer items-center justify-center gap-2 rounded-md px-2 text-sm text-ink-secondary hover:bg-surface-subtle focus-within:ring-2 focus-within:ring-ring"><Checkbox checked={state === true} indeterminate={state === 'indeterminate'} disabled={!columnApplies(permission, column.id)} aria-label={`${$t(MCP_MODULE_LABELS[module])}: ${$t(column.label)}`} onCheckedChange={(value) => toggle(module, column.id, value === true)} class="size-5" /><span class="sr-only">{$t(column.label)}</span></label>
							</Table.Cell>
						{/each}
					</Table.Row>
				{/each}
			</Table.Body>
		</Table.Root>
	</div>
	<div class="space-y-3 sm:hidden">
		{#each MCP_MODULES as module (module)}
			{@const permission = permissions[module]}
			<div class="rounded-xl border border-line bg-page p-3">
				<h3 class="font-medium text-ink">{$t(MCP_MODULE_LABELS[module])}</h3>
				<div class="mt-2 grid grid-cols-2 gap-1">
					{#each columns as column}
						{@const state = cellState(permission, column.id)}
						<label class="flex min-h-11 min-w-0 cursor-pointer items-center gap-2 rounded-lg px-2 text-sm text-ink-secondary hover:bg-surface-subtle focus-within:ring-2 focus-within:ring-ring">
							<Checkbox checked={state === true} indeterminate={state === 'indeterminate'} disabled={!columnApplies(permission, column.id)} aria-label={`${$t(MCP_MODULE_LABELS[module])}: ${$t(column.label)}`} onCheckedChange={(value) => toggle(module, column.id, value === true)} class="size-5" />
							<span class="min-w-0 leading-tight">{$t(column.label)}</span>
						</label>
					{/each}
				</div>
			</div>
		{/each}
	</div>
	<div class="mt-4 flex flex-wrap items-center gap-3">
		<Button type="submit" disabled={busy || !dirty}>{busy ? $t('Saving…') : $t('Save permissions')}</Button>
		{#if dirty}<span class="text-sm text-ink-muted">{$t('Unsaved changes')}</span><Button type="button" variant="secondary" onclick={onDiscard}>{$t('Discard')}</Button>{/if}
	</div>
	{#if message}<Notice class="mt-4" tone="success" message={message} />{/if}
	{#if error}<Notice class="mt-4" tone="error" message={error} />{/if}
</form>
