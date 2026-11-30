<script lang="ts">
	import type { Snippet } from 'svelte';
	import { Label } from '#lib/components/ui/label/index.js';
	import { t } from '#lib/i18n';
	import { cn } from '#lib/utils.js';

	type Props = {
		children: Snippet;
		label: string;
		for?: string;
		required?: boolean;
		optional?: boolean;
		class?: string;
	};

	let {
		children,
		label,
		for: fieldId,
		required = false,
		optional = false,
		class: className = ''
	}: Props = $props();
</script>

<div class={cn('min-w-0 text-sm font-medium text-ink-secondary', className)}>
	<Label variant="field" for={fieldId} class="block whitespace-nowrap">
		{label}
		{#if required}<span class="ml-1 text-danger" aria-hidden="true">*</span><span class="sr-only">{$t('Required')}</span>{/if}
		{#if optional}<span class="ml-1 font-normal text-ink-subtle">{$t('Optional')}</span>{/if}
	</Label>
	{@render children()}
</div>
