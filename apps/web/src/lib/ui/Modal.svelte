<script lang="ts">
	import type { Snippet } from 'svelte';
	import * as AlertDialog from '#lib/components/ui/alert-dialog/index.js';
	import * as Dialog from '#lib/components/ui/dialog/index.js';
	import { t } from '#lib/i18n';
	import { cn } from '#lib/utils.js';
	import ActionGroup from './ActionGroup.svelte';
	import { iconButton } from './styles';

	type Props = {
		open?: boolean;
		title: string;
		description?: string;
		/** Fullscreen fills the viewport on phones and leaves a small inset on desktop. */
		size?: 'default' | 'wide' | 'fullscreen';
		children?: Snippet;
		/** Actions below the scrolling body. Submit buttons can target a form by ID. */
		footer?: Snippet;
		class?: string;
		/** Announce the message as an alert dialog for confirmation flows. */
		confirmation?: string;
	};

	let {
		open = $bindable(false),
		title,
		description,
		size = 'default',
		children,
		footer,
		class: className = '',
		confirmation
	}: Props = $props();

	const sizes = {
		default: 'w-[min(100%-2rem,48rem)] sm:max-w-none max-h-[min(90dvh,52rem)]',
		wide: 'w-[min(100%-2rem,56rem)] sm:max-w-none max-h-[min(90dvh,52rem)]',
		fullscreen: 'h-[calc(100dvh-3rem)] w-[calc(100%-3rem)] max-w-none sm:max-w-[96rem] max-sm:h-dvh max-sm:w-full max-sm:rounded-none! max-sm:border-0'
	};
	const fullscreen = $derived(size === 'fullscreen');
	const classes = $derived(cn('flex min-h-0 flex-col overflow-hidden', sizes[size], className));

	function primaryAction(dialog: HTMLElement): HTMLButtonElement | undefined {
		return dialog.querySelector<HTMLButtonElement>('[data-primary]:not(:disabled)')
			?? dialog.querySelector<HTMLButtonElement>('button[type="submit"]:not(:disabled)')
			?? undefined;
	}

	let content = $state<HTMLElement | null>(null);

	function focusDialog(event: Event) {
		event.preventDefault();
		// The event is not dispatched on the element and the footer may not be mounted yet.
		requestAnimationFrame(() => {
			if (!content) return;
			if (content !== document.activeElement && content.contains(document.activeElement)) return;

			const field = content.querySelector<HTMLElement>(
				':scope > div.overflow-y-auto :is(input:not([type="hidden"]):not([type="file"]), select, textarea):not(:disabled)'
			);
			const target = confirmation !== undefined
				? primaryAction(content)
				: window.matchMedia('(pointer: fine)').matches ? field ?? primaryAction(content) : undefined;
			(target ?? content).focus();
		});
	}

	function handleKeydown(event: KeyboardEvent) {
		if (event.key !== 'Enter') return;
		if (event.repeat) {
			event.preventDefault();
			return;
		}
		if (event.defaultPrevented || event.isComposing || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;

		const target = event.target;
		if (!(target instanceof HTMLElement)) return;
		if (target.closest('textarea, [contenteditable=""], [contenteditable="true"], button, a, select, [role="combobox"], [role="listbox"], [role="option"], [role="menu"], [role="menuitem"], [aria-expanded="true"]')) return;
		if (target instanceof HTMLInputElement && target.form) return;
		if (target.closest('form')) return;

		const action = primaryAction(event.currentTarget as HTMLElement);
		if (action) {
			event.preventDefault();
			action.click();
		}
	}
</script>

{#snippet frame(header: Snippet, content?: Snippet)}
	<header class="flex shrink-0 items-start justify-between gap-4 border-b border-line px-6 py-4 max-sm:px-4">
		<div class="min-w-0 [overflow-wrap:anywhere]">
			{@render header()}
		</div>
		{#if confirmation === undefined}
			<Dialog.Close aria-label={$t('Close dialog')} class={iconButton}>
				{@render closeIcon()}
			</Dialog.Close>
		{:else}
			<AlertDialog.Cancel type="button" variant="ghost" size="icon" aria-label={$t('Close dialog')} class={iconButton}>
				{@render closeIcon()}
			</AlertDialog.Cancel>
		{/if}
	</header>
	<div class="min-h-0 flex-auto overflow-y-auto overscroll-contain p-6 max-sm:p-4">
		{@render content?.()}
	</div>
	{#if footer}
		<footer class="shrink-0 border-t border-line bg-surface px-6 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] max-sm:px-4">
			<ActionGroup class="justify-end">{@render footer()}</ActionGroup>
		</footer>
	{/if}
{/snippet}

{#snippet closeIcon()}
	<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="size-5"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" /></svg>
{/snippet}

{#snippet alertHeading()}
	<AlertDialog.Title level={2} class="text-xl leading-7 font-semibold text-ink">{title}</AlertDialog.Title>
{/snippet}

{#snippet alertMessage()}
	<AlertDialog.Description class="text-sm leading-6 text-ink-secondary">{confirmation}</AlertDialog.Description>
{/snippet}

{#snippet dialogHeading()}
	<Dialog.Title level={2} class="text-xl leading-7 font-semibold text-ink">{title}</Dialog.Title>
	{#if description}<Dialog.Description class="mt-1 text-sm leading-6 text-ink-muted">{description}</Dialog.Description>{/if}
{/snippet}

{#if confirmation !== undefined}
	<AlertDialog.Root bind:open>
		<AlertDialog.Content bind:ref={content} variant="surface" class={classes} tabindex={-1} interactOutsideBehavior="close" onOpenAutoFocus={focusDialog}>
			{@render frame(alertHeading, alertMessage)}
		</AlertDialog.Content>
	</AlertDialog.Root>
{:else}
	<Dialog.Root bind:open>
		<Dialog.Content
			bind:ref={content}
			variant="surface"
			showCloseButton={false}
			data-size={size}
			class={classes}
			tabindex={-1}
			onOpenAutoFocus={focusDialog}
			onkeydown={handleKeydown}
			onInteractOutside={(event) => { if (fullscreen) event.preventDefault(); }}
		>
			{@render frame(dialogHeading, children)}
		</Dialog.Content>
	</Dialog.Root>
{/if}
