<script lang="ts">
	import type { Snippet } from 'svelte';
	import { t } from '#lib/i18n';
	import * as Empty from '#lib/components/ui/empty/index.js';
	import { cn } from '#lib/utils.js';
	import Button from './Button.svelte';
	import IconTile from './IconTile.svelte';
	import type { AreaKey } from '#lib/navigation';

	let {
		title,
		variant = 'default',
		description,
		class: className = '',
		actions,
		icon,
		area = 'data',
		actionLabel,
		actionHref,
		onAction
	}: {
		title: string;
		variant?: 'default' | 'compact';
		description?: string;
		class?: string;
		actions?: Snippet;
		icon?: Snippet;
		area?: AreaKey;
		actionLabel?: string;
		actionHref?: string;
		onAction?: () => void;
	} = $props();
</script>

<Empty.Root class={cn('flex-initial text-wrap', variant === 'compact'
	? 'items-start gap-2 rounded-lg border-0 p-0 text-left'
	: 'surface-card items-center gap-4 px-5 py-6', className)}>
	<Empty.Header class={cn("w-full max-w-none gap-1.5", variant === "compact" && "items-start")}>
		{#if icon}<IconTile {area} size="md">{@render icon()}</IconTile>{/if}
		<Empty.Title class={cn("tracking-normal", variant === "compact" ? "text-sm font-normal text-ink-muted" : "text-[0.9375rem] font-semibold text-ink")}>{$t(title)}</Empty.Title>
		{#if description}
			<Empty.Description class="max-w-xl text-sm leading-6 text-ink-muted">{$t(description)}</Empty.Description>
		{/if}
	</Empty.Header>
	{#if actions}
		<Empty.Content class={cn('max-w-none flex-row flex-wrap gap-3 text-wrap', variant === 'compact' ? 'justify-start' : 'justify-center')}>{@render actions()}</Empty.Content>
	{:else if actionLabel && (actionHref || onAction)}
		<Empty.Content class={cn('max-w-none flex-row flex-wrap gap-3 text-wrap', variant === 'compact' ? 'justify-start' : 'justify-center')}>
			<Button href={actionHref} onclick={onAction}>{$t(actionLabel)}</Button>
		</Empty.Content>
	{/if}
</Empty.Root>
