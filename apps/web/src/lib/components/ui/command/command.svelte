<script lang="ts">
	import { Command as CommandPrimitive } from "bits-ui";
	import { cn } from "#lib/utils.js";

	export type CommandRootApi = CommandPrimitive.Root;

	let {
		api = $bindable(null),
		ref = $bindable(null),
		value = $bindable(""),
		class: className,
		children,
		...restProps
	}: CommandPrimitive.RootProps & {
		api?: CommandRootApi | null;
	} = $props();
</script>

<CommandPrimitive.Root
	bind:this={api}
	bind:value
	bind:ref
	data-slot="command"
	class={cn("bg-surface text-ink rounded-xl! p-1 flex size-full flex-col overflow-hidden", className)}
	{...restProps}
>
	{#snippet child({ props })}
		<div
			{...props}
			onkeydown={(event) => {
				// Enter on a filter or Quick add action should activate that control.
				if (event.key === "Enter" && event.target instanceof Element && event.target.closest("button, a[href]")) return;
				if (typeof props.onkeydown === "function") props.onkeydown(event);
			}}
		>
			{@render children?.()}
		</div>
	{/snippet}
</CommandPrimitive.Root>
