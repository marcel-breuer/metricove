<script lang="ts" module>
	import { type VariantProps, tv } from "tailwind-variants";

	export const alertVariants = tv({
		base: "grid gap-0.5 rounded-xl border px-4 py-3 text-left text-sm leading-normal has-data-[slot=alert-action]:relative has-data-[slot=alert-action]:pr-18 has-[>svg]:grid-cols-[auto_1fr] has-[>svg]:gap-x-2.5 *:[svg]:row-span-2 *:[svg]:translate-y-0.5 *:[svg]:text-current *:[svg:not([class*='size-'])]:size-4 group/alert relative w-full",
		variants: {
			variant: {
		default: "border-line bg-surface text-ink",
		info: "border-line bg-surface-subtle text-ink-secondary",
				success: "border-positive/30 bg-positive/9 text-positive",
		warning: "border-warning/30 bg-warning/10 text-warning",
		error: "border-destructive/30 bg-destructive/10 text-destructive",
				destructive: "text-destructive bg-card *:data-[slot=alert-description]:text-destructive/90 *:[svg]:text-current",
			},
		},
		defaultVariants: {
			variant: "default",
		},
	});

	export type AlertVariant = VariantProps<typeof alertVariants>["variant"];
</script>

<script lang="ts">
	import { panel } from "#lib/ui/styles.js";
	import { cn, type WithElementRef } from "#lib/utils.js";
	import type { HTMLAttributes } from "svelte/elements";

	let {
		ref = $bindable(null),
		class: className,
		variant = "default",
		children,
		...restProps
	}: WithElementRef<HTMLAttributes<HTMLDivElement>> & {
		variant?: AlertVariant | "plain" | "surface";
	} = $props();
</script>

<div
	bind:this={ref}
	data-slot="alert"
	role="alert"
	class={cn(
		variant === "plain" ? undefined : variant === "surface" ? panel : alertVariants({ variant }),
		className
	)}
	{...restProps}
>
	{@render children?.()}
</div>
