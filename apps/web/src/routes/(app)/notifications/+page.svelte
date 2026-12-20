<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { Card } from '#lib/components/ui/card/index.js';
	import { t } from '#lib/i18n';
	import {
		fetchNotifications,
		markAllNotificationsRead,
		markNotificationRead,
		refreshUnreadCount,
		type NotificationItem
	} from '#lib/notifications';

	let items = $state<NotificationItem[]>([]);
	let busy = $state(true);
	let page = $state(1);
	let hasMore = $state(false);
	let loadError = $state('');
	let requestedPage = 1;
	let error = $state('');
	const hasUnread = $derived(items.some((item) => !item.read_at));

	onMount(() => {
		void load();
	});

	async function load(nextPage = 1): Promise<void> {
		busy = true;
		loadError = '';
		requestedPage = nextPage;
		try {
			const result = await fetchNotifications(nextPage);
			items = nextPage === 1 ? result.notifications : [...items, ...result.notifications];
			page = nextPage;
			hasMore = result.hasMore;
			await refreshUnreadCount();
		} catch {
			loadError = $t('Notifications are unavailable.');
		} finally {
			busy = false;
		}
	}

	function href(item: NotificationItem): string {
		if (item.source === 'automation') return '/settings/automations';
		if (item.source === 'mcp_approval') return '/approvals';
		if (item.module === 'tasks' && item.subject_id) return `/modules/tasks?task=${item.subject_id}`;
		if (item.module && item.subject_id) return `/modules/${item.module}/${item.subject_id}`;
		return '/';
	}

	async function read(item: NotificationItem): Promise<void> {
		try {
			await markNotificationRead(item.id);
			await goto(href(item));
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('Could not update notification.');
		}
	}

	async function readAll(): Promise<void> {
		try {
			await markAllNotificationsRead();
			await load();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('Could not update notifications.');
		}
	}
</script>

<svelte:head>
	<title>{$t('Notifications')} {$t('· Metricove')}</title>
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading eyebrow="Household" title="Notifications" description="Review reminders, task updates and pending approvals." />
	{#if loadError && items.length > 0}
		<ErrorState message={loadError} retry={() => void load(requestedPage)} class="mt-5" />
	{/if}
	{#if error}
		<Notice tone="error" message={error} class="mt-5" />
	{/if}
	<Card variant="glass" class="mt-7 rounded-[20px] p-5 sm:p-6">
		<div class="flex items-center justify-between">
			<h2 class="text-xl font-semibold text-ink">{$t('Your notifications')}</h2>
			<div class="flex gap-2">
				<a class="inline-flex items-center rounded-lg border border-line-strong px-3 text-sm text-ink-secondary" href="/approvals">{$t('Approvals')}</a>
				<Button variant="secondary" size="small" onclick={() => void readAll()} disabled={!hasUnread}>{$t('Mark all read')}</Button>
			</div>
		</div>
		{#if busy && items.length === 0}
			<Skeleton variant="list" label={$t('Loading notifications…')} class="py-6" />
		{:else if loadError && items.length === 0}
			<ErrorState message={loadError} retry={() => void load(requestedPage)} class="my-6" />
		{:else if items.length === 0}
			<EmptyState title={$t('No notifications yet.')} class="my-6" />
		{:else}
			<ul class="mt-4 divide-y divide-line">
				{#each items as item (item.id)}
					<li class="flex items-center justify-between gap-4 py-4">
						<div>
							<p class={item.read_at ? 'text-ink-muted' : 'font-medium text-ink'}>{$t(item.title_key)}{#if item.source === 'automation' && item.title_params.title} · {item.title_params.title}{/if}</p>
							<p class="text-xs text-ink-muted">{item.created_at}</p>
						</div>
						<div class="flex gap-2">
							{#if !item.read_at}
								<Button variant="secondary" size="small" onclick={() => void read(item)}>{$t('Mark read')}</Button>
							{/if}
							<a class="inline-flex items-center rounded-lg border border-line-strong px-3 text-sm text-ink-secondary" href={href(item)}>{$t('Open record')}</a>
						</div>
					</li>
				{/each}
			</ul>
			{#if hasMore}
				<div class="mt-4 flex justify-center">
					<Button variant="secondary" size="small" onclick={() => void load(page + 1)} disabled={busy}>{$t('Load more')}</Button>
				</div>
			{/if}
		{/if}
	</Card>
</section>
