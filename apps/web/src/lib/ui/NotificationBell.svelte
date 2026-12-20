<script lang="ts">
	import Bell from '@lucide/svelte/icons/bell';
	import { onMount } from 'svelte';
	import { unreadCount, refreshUnreadCount } from '#lib/notifications';
	import { t } from '#lib/i18n';

	const REFRESH_INTERVAL_MS = 60_000;

	function refreshWhenVisible(): void {
		if (document.visibilityState === 'visible') void refreshUnreadCount();
	}

	onMount(() => {
		void refreshUnreadCount();
		const timer = window.setInterval(refreshWhenVisible, REFRESH_INTERVAL_MS);
		document.addEventListener('visibilitychange', refreshWhenVisible);
		return () => {
			window.clearInterval(timer);
			document.removeEventListener('visibilitychange', refreshWhenVisible);
		};
	});
</script>

<a
	href="/notifications"
	aria-label={`${$t('Notifications')}${$unreadCount ? `, ${$unreadCount} ${$t('unread')}` : ''}`}
	class="relative inline-flex size-11 items-center justify-center rounded-xl text-ink-muted hover:bg-surface-subtle hover:text-ink"
>
	<Bell aria-hidden="true" class="size-5" />
	{#if $unreadCount > 0}
		<span class="absolute right-0 top-0 min-w-5 rounded-full bg-accent px-1 text-center text-xs font-semibold leading-5 text-on-accent">{$unreadCount > 99 ? '99+' : $unreadCount}</span>
	{/if}
</a>
