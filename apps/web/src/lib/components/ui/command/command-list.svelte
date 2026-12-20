<script lang="ts">
	import { Command as CommandPrimitive } from "bits-ui";
	import { cn } from "#lib/utils.js";

	let {
		ref = $bindable(null),
		class: className,
		children,
		"aria-label": label,
		...restProps
	}: CommandPrimitive.ListProps = $props();
</script>

<CommandPrimitive.List
	bind:ref
	data-slot="command-list"
	class={cn("min-w-0", className)}
	{...restProps}
>
	{#snippet child({ props })}
		<div {...props} role={undefined} aria-label={undefined}>
			<CommandPrimitive.Viewport role="listbox" aria-label={label} tabindex={0}>
				{@render children?.()}
			</CommandPrimitive.Viewport>
		</div>
	{/snippet}
</CommandPrimitive.List>
