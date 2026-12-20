<script lang="ts">
	import { t } from '#lib/i18n';
	import Button from './Button.svelte';
	import { cn } from '#lib/utils.js';
	let { message, retry, retryLabel = 'Retry', class: className = '' }: { message: string; retry: () => void; retryLabel?: string; class?: string } = $props();
</script>

<div role="alert" class={cn('flex flex-wrap items-center justify-between gap-4 rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-ink', className)}>
	<p>{$t(message)}</p><Button type="button" variant="secondary" onclick={retry}>{$t(retryLabel)}</Button>
</div>
