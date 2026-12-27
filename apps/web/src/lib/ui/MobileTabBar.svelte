<script lang="ts">
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import Search from '@lucide/svelte/icons/search';
	import Bell from '@lucide/svelte/icons/bell';
	import { unreadCount } from '#lib/notifications';
	import { Button as PrimitiveButton } from '#lib/components/ui/button/index.js';
	import { t } from '#lib/i18n';
	import type { NavigationLink } from '#lib/navigation';
	import ModuleIcon from './ModuleIcon.svelte';

	type Props = {
		links: NavigationLink[];
		isActive: (href: string) => boolean;
		onSearch: (event: MouseEvent) => void;
		onMore: (event: MouseEvent) => void;
	};

	let { links, isActive, onSearch, onMore }: Props = $props();
</script>

<nav aria-label={$t('Main navigation')} class="fixed inset-x-0 bottom-0 z-30 border-t border-line surface-chrome px-2 pt-1 pb-[max(0.5rem,env(safe-area-inset-bottom))] lg:hidden">
	<div class="mx-auto grid max-w-xl auto-cols-fr grid-flow-col gap-1 text-center [overflow-wrap:anywhere]">
		{#each links as link (link.href)}
			<PrimitiveButton variant="ghost" href={link.href} aria-current={isActive(link.href) ? 'page' : undefined} class="h-auto min-h-12 min-w-0 flex-col gap-0.5 px-1 py-1 text-[0.6875rem] leading-4 text-ink-muted aria-[current=page]:text-accent-ink">
				<ModuleIcon name={link.icon} class="size-5" />
				<span class="w-full truncate text-[0.625rem] leading-4 whitespace-nowrap">{$t(link.label)}</span>
			</PrimitiveButton>
		{/each}
		<PrimitiveButton variant="ghost" href="/notifications" aria-label={`${$t('Notifications')}${$unreadCount ? `, ${$unreadCount} ${$t('unread')}` : ''}`} class="relative h-auto min-h-12 min-w-0 flex-col gap-0.5 px-1 py-1 text-[0.6875rem] leading-4 text-ink-muted aria-[current=page]:text-accent-ink" aria-current={isActive('/notifications') ? 'page' : undefined}>
			<Bell aria-hidden="true" class="size-5" />{#if $unreadCount > 0}<span class="absolute right-2 top-0 rounded-full bg-accent px-1 text-[10px] leading-4 text-on-accent">{$unreadCount > 99 ? '99+' : $unreadCount}</span>{/if}<span class="w-full truncate text-[0.625rem] leading-4 whitespace-nowrap">{$t('Inbox')}</span>
		</PrimitiveButton>
		<PrimitiveButton variant="ghost" type="button" onclick={onSearch} aria-keyshortcuts="Meta+K Control+K" class="h-auto min-h-12 min-w-0 flex-col gap-0.5 px-1 py-1 text-[0.6875rem] leading-4 text-ink-muted">
			<Search aria-hidden="true" class="size-5" />
			<span class="w-full truncate text-[0.625rem] leading-4 whitespace-nowrap">{$t('Search')}</span>
		</PrimitiveButton>
		<PrimitiveButton variant="ghost" type="button" onclick={onMore} class="h-auto min-h-12 min-w-0 flex-col gap-0.5 px-1 py-1 text-[0.6875rem] leading-4 text-ink-muted">
			<MoreHorizontal aria-hidden="true" class="size-5" />
			<span class="w-full truncate text-[0.625rem] leading-4 whitespace-nowrap">{$t('More')}</span>
		</PrimitiveButton>
	</div>
</nav>
