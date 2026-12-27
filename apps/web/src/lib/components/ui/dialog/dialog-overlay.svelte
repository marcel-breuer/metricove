<script lang="ts">
	import { dialogOverlay } from "#lib/ui/styles.js";
	import { Dialog as DialogPrimitive } from "bits-ui";
	import { cn } from "#lib/utils.js";

	let {
		ref = $bindable(null),
		class: className,
		variant = "default",
		...restProps
	}: DialogPrimitive.OverlayProps & { variant?: "default" | "surface" } = $props();
</script>

<DialogPrimitive.Overlay
	bind:ref
	data-slot="dialog-overlay"
	data-variant={variant}
	class={cn(dialogOverlay, className)}
	{...restProps}
/>
