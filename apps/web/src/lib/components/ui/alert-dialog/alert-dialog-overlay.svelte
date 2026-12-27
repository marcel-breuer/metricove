<script lang="ts">
	import { dialogOverlay } from "#lib/ui/styles.js";
	import { AlertDialog as AlertDialogPrimitive } from "bits-ui";
	import { cn } from "#lib/utils.js";

	let {
		ref = $bindable(null),
		class: className,
		variant = "default",
		...restProps
	}: AlertDialogPrimitive.OverlayProps & { variant?: "default" | "surface" } = $props();
</script>

<AlertDialogPrimitive.Overlay
	bind:ref
	data-slot="alert-dialog-overlay"
	data-variant={variant}
	class={cn(dialogOverlay, className)}
	{...restProps}
/>
