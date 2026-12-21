<script lang="ts">
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';

	let { value = $bindable(''), categories, label }: {
		value?: string;
		categories: string[];
		label: string;
	} = $props();

	const id = $props.id();
	const suggestionsId = id + '-suggestions';
</script>

<div class="min-w-0">
	<Label for={id} class="text-xs font-medium text-ink-muted">{label}</Label>
	<Input {id} variant="glass" bind:value list={suggestionsId} maxlength={40} class="mt-1 min-h-11 w-full max-sm:text-base" />
	<datalist id={suggestionsId}>
		{#each categories as category (category)}
			<option value={category}></option>
		{/each}
	</datalist>
</div>
