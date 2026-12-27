<script lang="ts">
	import { control } from "#lib/ui/styles.js";
	import { cn, type WithElementRef, type WithoutChildren } from "#lib/utils.js";
	import type { HTMLTextareaAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		value = $bindable(),
		variant = "soft",
		class: className,
		"data-slot": dataSlot = "textarea",
		...restProps
	}: WithoutChildren<WithElementRef<HTMLTextareaAttributes>> & { variant?: "soft" } = $props();
</script>

<textarea
	bind:this={ref}
	data-slot={dataSlot}
	class={cn(
		variant === "soft" && [control, "field-sizing-content min-h-16 resize-y"],
		className
	)}
	bind:value
	{...restProps}></textarea>
