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
	let viewport = $state<HTMLElement | null>(null);

	// A listbox without options violates aria-required-children, so it only keeps the role while options exist.
	$effect(() => {
		const element = viewport;
		if (!element) return;
		const sync = () => element.setAttribute('role', element.querySelector('[role="option"]') ? 'listbox' : 'group');
		sync();
		const observer = new MutationObserver(sync);
		observer.observe(element, { childList: true, subtree: true });
		return () => observer.disconnect();
	});
</script>

<CommandPrimitive.List
	bind:ref
	data-slot="command-list"
	class={cn("min-w-0", className)}
	{...restProps}
>
	{#snippet child({ props })}
		<div {...props} role={undefined} aria-label={undefined}>
			<CommandPrimitive.Viewport bind:ref={viewport} role="listbox" aria-label={label} tabindex={0}>
				{@render children?.()}
			</CommandPrimitive.Viewport>
		</div>
	{/snippet}
</CommandPrimitive.List>
