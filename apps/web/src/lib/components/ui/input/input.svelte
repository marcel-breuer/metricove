<script lang="ts">
	import { control, fileInput } from "#lib/ui/styles.js";
	import { cn, type WithElementRef } from "#lib/utils.js";
	import type { HTMLInputAttributes } from "svelte/elements";

	type Props = WithElementRef<HTMLInputAttributes, HTMLInputElement> & {
		files?: FileList | null;
		variant?: "soft" | "file";
	};

	let {
		ref = $bindable(null),
		variant = "soft",
		value = $bindable(),
		type,
		files = $bindable(),
		class: className,
		"data-slot": dataSlot = "input",
		...restProps
	}: Props = $props();
</script>

{#if type === "file"}
	<input
		bind:this={ref}
		data-slot={dataSlot}
		class={cn(
			variant === "file" ? fileInput : control,
			className
		)}
		type="file"
		bind:files
		bind:value
		{...restProps}
	/>
{:else}
	<input
		bind:this={ref}
		data-slot={dataSlot}
		class={cn(
			control,
			className
		)}
		{type}
		bind:value
		{...restProps}
	/>
{/if}
