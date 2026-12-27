<script lang="ts">
	import Bell from '@lucide/svelte/icons/bell';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { formatDateTime, t } from '#lib/i18n';
	import { areaKeyForModule, type AreaKey } from '#lib/navigation';
	import { fetchNotifications, markAllNotificationsRead, markNotificationRead, refreshUnreadCount, unreadCount, type NotificationItem } from '#lib/notifications';
	import * as Popover from '#lib/components/ui/popover/index.js';
	import EmptyState from './EmptyState.svelte';
	import ErrorState from './ErrorState.svelte';
	import IconTile from './IconTile.svelte';
	import Skeleton from './Skeleton.svelte';

	const REFRESH_INTERVAL_MS = 60_000;

	let open = $state(false);
	let items = $state<NotificationItem[]>([]);
	let loading = $state(false);
	let busy = $state(false);
	let error = $state('');
	let requestId = 0;

	async function load(): Promise<void> {
		const request = ++requestId;
		loading = true;
		error = '';
		try {
			const result = await fetchNotifications(1);
			if (request === requestId) items = result.notifications.slice(0, 6);
		} catch {
			if (request === requestId) error = $t('Notifications are unavailable.');
		} finally {
			if (request === requestId) loading = false;
		}
	}

	$effect(() => {
		if (!open) return;
		void load();
		return () => { requestId++; };
	});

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

	function areaFor(item: NotificationItem): AreaKey {
		if (item.module) return areaKeyForModule(item.module) ?? 'today';
		return item.source === 'mcp_approval' ? 'data' : 'today';
	}

	function iconFor(item: NotificationItem): string {
		if (item.source === 'mcp_approval') return 'assistant';
		if (item.source === 'reminder') return 'reminders';
		return item.module || 'tasks';
	}

	function notificationHref(item: NotificationItem): string {
		if (item.source === 'automation') return '/settings/automations';
		if (item.source === 'mcp_approval') return '/approvals';
		if (item.module === 'tasks' && item.subject_id) return `/modules/tasks?task=${item.subject_id}`;
		if (item.module && item.subject_id) return `/modules/${item.module}/${item.subject_id}`;
		return '/';
	}

	async function openNotification(item: NotificationItem): Promise<void> {
		if (!item.read_at) {
			try {
				await markNotificationRead(item.id);
				items = items.map((candidate) => candidate.id === item.id ? { ...candidate, read_at: new Date().toISOString() } : candidate);
			} catch {
				error = $t('Could not update notification.');
				return;
			}
		}
		open = false;
		await goto(notificationHref(item));
	}

	async function markAllRead(): Promise<void> {
		busy = true;
		error = '';
		try {
			await markAllNotificationsRead();
			items = items.map((item) => ({ ...item, read_at: item.read_at ?? new Date().toISOString() }));
		} catch {
			error = $t('Could not update notifications.');
		} finally {
			busy = false;
		}
	}
</script>

<Popover.Root bind:open>
	<Popover.Trigger aria-label={`${$t('Notifications')}${$unreadCount ? `, ${$unreadCount} ${$t('unread')}` : ''}`} class="relative inline-flex size-11 shrink-0 items-center justify-center rounded-xl text-ink-muted transition-colors hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
		<Bell aria-hidden="true" class="size-5" strokeWidth={1.7} />
		{#if $unreadCount > 0}
			<span aria-hidden="true" class="absolute right-0 top-0 min-w-5 rounded-full bg-accent px-1 text-center text-xs font-semibold leading-5 text-on-accent">{$unreadCount > 99 ? '99+' : $unreadCount}</span>
		{/if}
	</Popover.Trigger>
	<Popover.Content align="end" sideOffset={8} class="w-[min(26rem,calc(100vw-2rem))] gap-0 border border-line p-0 shadow-xl">
		<div class="flex items-center justify-between gap-3 border-b border-line px-4 py-3">
			<h2 class="text-base font-semibold text-ink">{$t('Notifications')}</h2>
			<div class="flex items-center gap-3">
				{#if $unreadCount > 0}
					<button type="button" class="text-xs font-medium text-accent-ink underline decoration-accent-ink/40 underline-offset-4 disabled:opacity-60" disabled={busy} onclick={() => void markAllRead()}>{$t('Mark all read')}</button>
				{/if}
				<a href="/notifications" class="text-xs font-medium text-accent-ink underline decoration-accent-ink/40 underline-offset-4" onclick={() => open = false}>{$t('See all')}</a>
			</div>
		</div>
		{#if error}
			<ErrorState
				message={error}
				retry={() => void load()}
				class="mx-3 my-3"
			/>
		{:else if loading}
			<Skeleton variant="list" label={$t('Loading notifications…')} class="px-4 py-3" />
		{:else if items.length === 0}
			<EmptyState variant="compact" title={$t('No notifications yet.')} class="px-4 py-6" />
		{:else}
			<ul class="max-h-[min(60dvh,28rem)] overflow-y-auto divide-y divide-line">
				{#each items as item (item.id)}
					<li>
						<button type="button" onclick={() => void openNotification(item)} class="flex min-h-16 w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-accent-ink">
							<IconTile area={areaFor(item)} icon={iconFor(item)} size="sm" />
							<span class="min-w-0 flex-1">
									<span class="block truncate text-sm {item.read_at ? 'text-ink-secondary' : 'font-semibold text-ink'}">{$t(item.title_key, item.title_params)}{#if item.source === 'automation' && item.title_params.title} · {item.title_params.title}{/if}</span>
								<time class="mt-1 block text-xs text-ink-muted" datetime={item.created_at}>{formatDateTime(item.created_at)}</time>
							</span>
							{#if !item.read_at}<span class="size-2 shrink-0 rounded-full bg-accent" aria-label={$t('unread')}></span>{/if}
						</button>
					</li>
				{/each}
			</ul>
		{/if}
	</Popover.Content>
</Popover.Root>
