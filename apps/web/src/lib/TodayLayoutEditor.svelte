<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ArrowDown from '@lucide/svelte/icons/arrow-down';
	import ArrowUp from '@lucide/svelte/icons/arrow-up';
	import GripVertical from '@lucide/svelte/icons/grip-vertical';
	import { tick } from 'svelte';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as Checkbox from '#lib/components/ui/checkbox/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { t } from '#lib/i18n';
	import Button from '#lib/ui/Button.svelte';
	import {
		moveTodayWidget, setTodayWidgetSize, todayWidgets,
		type TodayLayoutEntry, type TodayWidgetKey
	} from '#lib/today-layout';

	let {
		layout = $bindable(),
		busy,
		onSave,
		onCancel,
		onReset
	}: {
		layout: TodayLayoutEntry[];
		busy: boolean;
		onSave: () => void;
		onCancel: () => void;
		onReset: () => void;
	} = $props();

	let dragging = $state<TodayWidgetKey | null>(null);
	let over = $state<TodayWidgetKey | null>(null);
	let announcement = $state('');

	async function move(key: TodayWidgetKey, index: number, restoreFocus = false): Promise<void> {
		if (busy) return;

		const from = layout.findIndex((entry) => entry.key === key);
		const next = moveTodayWidget(layout, key, index);
		if (next === layout) return;

		layout = next;
		announcement = $t('{widget} moved to position {position} of {total}.', {
			widget: $t(todayWidgets[key].label),
			position: index + 1,
			total: next.length
		});
		if (restoreFocus) {
			await tick();
			const direction = index === 0 ? 'down' : index === next.length - 1 ? 'up' : index < from ? 'up' : 'down';
			document.getElementById(`today-move-${key}-${direction}`)?.focus();
		}
	}

	function clearDrag(): void {
		dragging = null;
		over = null;
	}

	function widgetLabel(key: TodayWidgetKey): string {
		return $t(todayWidgets[key].label);
	}

	function startDrag(event: DragEvent, key: TodayWidgetKey): void {
		if (busy || !event.dataTransfer) {
			event.preventDefault();
			return;
		}
		dragging = key;
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData('text/plain', key);
	}

	function dragOver(event: DragEvent, key: TodayWidgetKey): void {
		if (busy || !dragging) return;

		event.preventDefault();
		if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
		over = key === dragging ? null : key;
	}

	function drop(event: DragEvent, index: number): void {
		if (busy || !dragging) return;

		event.preventDefault();
		void move(dragging, index);
		clearDrag();
	}
</script>

<Card as="section" variant="surface" class="mt-6 p-4 sm:p-5" aria-labelledby="today-layout-heading" aria-busy={busy}>
	<header class="flex flex-wrap items-start justify-between gap-3">
		<div class="min-w-0">
			<h2 id="today-layout-heading" tabindex="-1" class="text-lg font-semibold text-ink">{$t('Customize Today')}</h2>
			<p class="mt-1 text-sm text-ink-muted">{$t('Choose which cards appear and how they are arranged.')}</p>
		</div>
	</header>
	{#if layout.length === 0}
		<EmptyState variant="compact" title={$t('No widgets are available.')} class="mt-4" />
	{:else}
		<ol class="mt-4 divide-y divide-line border-y border-line">
			{#each layout as entry, index (entry.key)}
				<li
					class="grid gap-3 border-l-2 px-2 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center {over === entry.key ? 'border-l-accent bg-surface-subtle' : 'border-l-transparent'}"
					ondragover={(event) => dragOver(event, entry.key)}
					ondrop={(event) => drop(event, index)}
				>
					<div class="flex min-w-0 items-center gap-2">
						<span
							aria-hidden="true"
							draggable={!busy}
							class="grid size-8 shrink-0 cursor-grab place-items-center text-ink-muted active:cursor-grabbing"
							ondragstart={(event) => startDrag(event, entry.key)}
							ondragend={clearDrag}
						>
							<GripVertical class="size-4" />
						</span>
						<span class="min-w-0 text-sm font-medium text-ink">{widgetLabel(entry.key)}</span>
					</div>
					<div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
						<label class="flex min-h-11 items-center gap-2 text-sm text-ink">
							<Checkbox.Root
								checked={!entry.hidden}
								disabled={busy}
								aria-label={$t('Show {widget}', { widget: widgetLabel(entry.key) })}
								onCheckedChange={(checked) => {
									layout = layout.map((row) => row.key === entry.key ? { ...row, hidden: checked !== true } : row);
								}}
							/>
							{$t('Show')}
						</label>
						<NativeSelect.Root
							value={entry.size}
							variant="soft"
							disabled={busy}
							aria-label={$t('Size for {widget}', { widget: widgetLabel(entry.key) })}
							class="min-h-11"
							onchange={(event) => {
								const size = event.currentTarget.value;
								if (size === 'small' || size === 'large') layout = setTodayWidgetSize(layout, entry.key, size);
							}}
						>
							<NativeSelect.Option value="small">{$t('Small')}</NativeSelect.Option>
							<NativeSelect.Option value="large">{$t('Large')}</NativeSelect.Option>
						</NativeSelect.Root>
						<div class="flex gap-1">
							<Button
								type="button" variant="ghost"
								aria-label={$t('Move {widget} up', { widget: widgetLabel(entry.key) })}
								id={`today-move-${entry.key}-up`}
								title={$t('Move up')}
								disabled={busy || index === 0}
								class="size-11 min-h-11 min-w-11 p-0"
								onclick={() => void move(entry.key, index - 1, true)}
							><ArrowUp aria-hidden="true" class="size-4" /></Button>
							<Button
								type="button" variant="ghost"
								aria-label={$t('Move {widget} down', { widget: widgetLabel(entry.key) })}
								id={`today-move-${entry.key}-down`}
								title={$t('Move down')}
								disabled={busy || index === layout.length - 1}
								class="size-11 min-h-11 min-w-11 p-0"
								onclick={() => void move(entry.key, index + 1, true)}
							><ArrowDown aria-hidden="true" class="size-4" /></Button>
						</div>
					</div>
				</li>
			{/each}
		</ol>
	{/if}
	<p class="sr-only" role="status">{announcement}</p>
	<div class="mt-4 flex flex-wrap items-center gap-2">
		<Button type="button" disabled={busy || layout.length === 0} onclick={onSave}>{$t('Save changes')}</Button>
		<Button type="button" variant="secondary" disabled={busy} onclick={onCancel}>{$t('Cancel')}</Button>
		<Button type="button" variant="ghost" disabled={busy} onclick={onReset}>{$t('Reset to defaults')}</Button>
	</div>
</Card>
