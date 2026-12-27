<script lang="ts">
	import { Command as CommandPrimitive } from "bits-ui";
	import SearchIcon from '@lucide/svelte/icons/search';
	import { cn } from "#lib/utils.js";

	let {
		ref = $bindable(null),
		class: className,
		value = $bindable(""),
		...restProps
	}: CommandPrimitive.InputProps = $props();
</script>

<div data-slot="command-input-wrapper" class="flex shrink-0 items-center gap-3 border-b border-control-line px-4 py-1 focus-within:border-accent-ink">
	<SearchIcon aria-hidden="true" class="size-4 shrink-0 text-ink-muted" />
	<CommandPrimitive.Input
		bind:ref
		{value}
		data-slot="command-input"
		class={cn("min-h-12 min-w-0 flex-1 rounded-md bg-transparent text-sm outline-none! placeholder:text-ink-subtle disabled:cursor-not-allowed disabled:opacity-50", className)}
		{...restProps}
	>
		{#snippet child({ props })}
			<input {...props} bind:value />
		{/snippet}
	</CommandPrimitive.Input>
</div>
