<script lang="ts">
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import { Button as PrimitiveButton } from '#lib/components/ui/button/index.js';
	import { t } from '#lib/i18n';
	import type { NavigationLink } from '#lib/navigation';
	import ModuleIcon from './ModuleIcon.svelte';
	import QuickAddButton from './QuickAddButton.svelte';

	type Props = {
		links: NavigationLink[];
		isActive: (href: string) => boolean;
		canCreate: boolean;
		onCreate: (event: MouseEvent) => void;
		onMore: (event: MouseEvent) => void;
	};

	let { links, isActive, canCreate, onCreate, onMore }: Props = $props();
	const tabCount = $derived(links.length + (canCreate ? 1 : 0) + 1);
</script>

<nav aria-label={$t('Main navigation')} class="fixed inset-x-0 bottom-0 z-30 border-t border-line surface-chrome px-2 pt-1 pb-[max(0.5rem,env(safe-area-inset-bottom))] lg:hidden">
	<div class="mx-auto grid max-w-xl gap-1 text-center" style={`grid-template-columns: repeat(${tabCount}, minmax(0, 1fr))`}>
		{#each links as link (link.href)}
			<PrimitiveButton variant="ghost" href={link.href} aria-label={$t(link.label)} aria-current={isActive(link.href) ? 'page' : undefined} class="h-auto min-h-12 min-w-0 flex-col gap-0.5 rounded-xl px-0.5 py-1 text-ink-muted aria-[current=page]:text-accent-ink">
				<ModuleIcon name={link.icon} class="size-5" />
				<span class="w-full truncate whitespace-nowrap text-[0.6875rem] leading-4">{$t(link.label)}</span>
			</PrimitiveButton>
		{/each}
		{#if canCreate}
			<QuickAddButton onclick={onCreate} class="h-auto min-h-12 min-w-0 flex-col gap-0.5 rounded-xl px-0.5 py-1 text-accent-ink hover:bg-surface-subtle" />
		{/if}
		<PrimitiveButton variant="ghost" type="button" onclick={onMore} class="h-auto min-h-12 min-w-0 flex-col gap-0.5 rounded-xl px-0.5 py-1 text-ink-muted">
			<MoreHorizontal aria-hidden="true" class="size-5" />
			<span class="w-full truncate whitespace-nowrap text-[0.6875rem] leading-4">{$t('More')}</span>
		</PrimitiveButton>
	</div>
</nav>
