<script lang="ts">
	import { getContext } from 'svelte';
	import { THEME_CONTEXT, type ThemeContext, type ThemePreference } from '#lib/theme';
	import { t } from '#lib/i18n';
	import * as ToggleGroup from '#lib/components/ui/toggle-group/index.js';
	import Monitor from '@lucide/svelte/icons/monitor';
	import Sun from '@lucide/svelte/icons/sun';
	import Moon from '@lucide/svelte/icons/moon';

	let { class: className = '' }: { class?: string } = $props();
	const theme = getContext<ThemeContext>(THEME_CONTEXT);
	const options: { value: ThemePreference; label: string; accessibleLabel: string }[] = [
		{ value: 'system', label: 'System', accessibleLabel: 'System, use device setting' },
		{ value: 'light', label: 'Light', accessibleLabel: 'Light' },
		{ value: 'dark', label: 'Dark', accessibleLabel: 'Dark' }
	];

	function setSelection(values: string[]) {
		// Keep the current preference if its pressed button is activated again.
		const selection = options.find((option) => option.value === values.at(-1));
		if (selection) theme.setPreference(selection.value);
	}
</script>

<fieldset class="m-0 min-w-0 border-0 p-0 {className}">
	<legend class="mb-[0.35rem] p-0 text-xs font-[650] text-ink-secondary">{$t('Appearance')}</legend>
	<ToggleGroup.Root
		type="multiple"
		bind:value={() => [theme.preference], setSelection}
		rovingFocus={false}
		spacing={1}
		variant="theme-choice"
		class="grid w-full grid-cols-3 gap-1 rounded-xl bg-surface-subtle p-1"
	>
		{#each options as option (option.value)}
			<ToggleGroup.Item
				value={option.value}
				class="h-auto min-h-11 min-w-0 gap-[0.45rem] px-2.5 py-2 max-[360px]:gap-[0.3rem] max-[360px]:px-[0.35rem] max-[360px]:text-[0.6875rem]"
				aria-label={$t(option.accessibleLabel)}
			>
				{#if option.value === 'system'}<Monitor aria-hidden="true" class="size-[1.125rem]" strokeWidth={1.7} />
				{:else if option.value === 'light'}<Sun aria-hidden="true" class="size-[1.125rem]" strokeWidth={1.7} />
				{:else}<Moon aria-hidden="true" class="size-[1.125rem]" strokeWidth={1.7} />{/if}
				<span>{$t(option.label)}</span>
			</ToggleGroup.Item>
		{/each}
	</ToggleGroup.Root>
</fieldset>
