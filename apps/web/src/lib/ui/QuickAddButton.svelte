<script lang="ts">
	import Plus from '@lucide/svelte/icons/plus';
	import { t } from '#lib/i18n';

	type Props = { onclick: () => void };

	let { onclick }: Props = $props();
</script>

<button
	type="button"
	{onclick}
	aria-label={$t('Quick add')}
	class="fixed right-4 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-30 inline-flex size-14 items-center justify-center rounded-full bg-accent text-on-accent shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent lg:hidden"
>
	<Plus aria-hidden="true" class="size-6" />
</button>
