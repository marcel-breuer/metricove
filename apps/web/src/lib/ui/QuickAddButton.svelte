<script lang="ts">
	import Plus from '@lucide/svelte/icons/plus';
	import { t } from '#lib/i18n';

	type Props = { onclick: (event: MouseEvent) => void; class?: string };
	let { onclick, class: className = '' }: Props = $props();
</script>

<button type="button" {onclick} aria-label={$t('New')} aria-keyshortcuts="N" class="inline-flex min-h-11 items-center justify-center gap-1.5 font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink {className}">
	<Plus aria-hidden="true" class="size-5" strokeWidth={1.8} />
	<span class="truncate whitespace-nowrap text-[0.6875rem] leading-4">{$t('New')}</span>
</button>
