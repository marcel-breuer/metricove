<script lang="ts">
	import Button from '#lib/ui/Button.svelte';
	import { t } from '#lib/i18n';
	import { cn } from '#lib/utils.js';

	type Option = { value: string; label: string; disabled?: boolean };

	let {
		options,
		value,
		label,
		onSelect,
		compact = false,
		class: className = ''
	}: {
		options: Option[];
		value: string;
		label: string;
		onSelect: (value: string) => void;
		compact?: boolean;
		class?: string;
	} = $props();
</script>

<div role="group" aria-label={label} class={cn('flex min-w-0 flex-nowrap gap-2 overflow-x-auto py-1', className)}>
	{#each options as option (option.value)}
		{@const selected = value === option.value}
		<Button
			variant="ghost"
			size="small"
			type="button"
			aria-pressed={selected}
			disabled={option.disabled}
			onclick={() => onSelect(option.value)}
			class={cn(
				`min-h-11 min-w-11 shrink-0 justify-center rounded-full border border-transparent ${compact ? 'px-1' : 'px-3'} text-xs font-medium`,
				selected
					? 'bg-accent text-on-accent hover:not-disabled:bg-accent'
					: 'bg-surface-subtle text-ink-muted hover:bg-line/50 hover:text-ink'
			)}
		>
			{$t(option.label)}
		</Button>
	{/each}
</div>
