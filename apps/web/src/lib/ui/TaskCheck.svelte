<script lang="ts">
	import { t } from '#lib/i18n';

	let {
		title,
		completed = false,
		repeating = false,
		disabled = false,
		onclick
	}: {
		title: string;
		completed?: boolean;
		repeating?: boolean;
		disabled?: boolean;
		onclick?: () => void;
	} = $props();
</script>

<button
	type="button"
	class="grid size-11 shrink-0 place-items-center rounded-full text-ink-muted transition-colors hover:bg-surface-subtle hover:text-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-default disabled:opacity-70"
	aria-label={$t(completed ? 'Completed {title}' : repeating ? 'Complete this occurrence of {title}' : 'Complete {title}', { title })}
	disabled={disabled || completed}
	{onclick}
>
	<span class="grid size-6 place-items-center rounded-full border-2 border-current">
		{#if completed}
			<svg aria-hidden="true" viewBox="0 0 16 16" class="size-4"><path d="m3.5 8.2 3 3 6-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
		{/if}
	</span>
</button>
