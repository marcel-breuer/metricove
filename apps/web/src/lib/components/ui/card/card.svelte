<script lang="ts">
	import { panel } from "#lib/ui/styles.js";
	import { cn, type WithElementRef } from "#lib/utils.js";
	import type { HTMLAnchorAttributes, HTMLAttributes } from "svelte/elements";

	const variants = {
		default: `${panel} text-card-foreground gap-(--card-spacing) overflow-hidden py-(--card-spacing) text-sm [--card-spacing:--spacing(6)] has-[>img:first-child]:pt-0 data-[size=sm]:[--card-spacing:--spacing(4)] *:[img:first-child]:rounded-t-[19px] *:[img:last-child]:rounded-b-[19px] group/card flex flex-col`,
		surface: panel,
		inset: "rounded-2xl border border-line bg-page",
		warning: "rounded-2xl border border-warning/20 bg-warning/5",
		danger: "rounded-2xl border border-danger/20 bg-danger/5",
	};

	let {
		ref = $bindable(null),
		as = "div",
		variant = "default",
		class: className,
		children,
		size = "default",
		...restProps
	}: WithElementRef<HTMLAttributes<HTMLElement>> & Pick<HTMLAnchorAttributes, "href"> & {
		as?: "a" | "article" | "div" | "footer" | "form" | "li" | "p" | "section" | "ul";
		size?: "default" | "sm";
		variant?: keyof typeof variants;
	} = $props();
</script>

<svelte:element
	this={as}
	bind:this={ref}
	data-slot="card"
	data-size={size}
	class={cn(variants[variant], className)}
	{...restProps}
>
	{@render children?.()}
</svelte:element>
