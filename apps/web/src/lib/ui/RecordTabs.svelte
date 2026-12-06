<script lang="ts">
	import type { Snippet } from 'svelte';
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import * as Tabs from '#lib/components/ui/tabs/index.js';
	import { t } from '#lib/i18n';
	import { recordTabUrl, selectedRecordTab, type RecordTab } from './record-tabs';

	let {
		tabs,
		fallback = 'overview',
		children,
		class: className = ''
	}: {
		tabs: RecordTab[];
		fallback?: string;
		children: Snippet;
		class?: string;
	} = $props();

	const activeTab = $derived(selectedRecordTab(page.url, tabs, fallback));

	function selectTab(value: string): void {
		if (tabs.some((tab) => tab.value === value) && value !== activeTab) {
			void goto(recordTabUrl(page.url, value), { replaceState: true });
		}
	}
</script>

<Tabs.Root value={activeTab} onValueChange={selectTab} class={className}>
	<Tabs.List variant="line" class="no-scrollbar h-auto w-full justify-start gap-1 overflow-x-auto border-b border-line pb-1 text-ink-muted sm:gap-2">
		{#each tabs as tab (tab.value)}
			<Tabs.Trigger
				value={tab.value}
				class="min-h-11 flex-none rounded-lg px-3 text-sm text-ink-muted data-active:text-ink after:bg-accent-ink focus-visible:ring-accent-ink/50 sm:px-4"
			>
				{$t(tab.label)}
			</Tabs.Trigger>
		{/each}
	</Tabs.List>
	{@render children()}
</Tabs.Root>
