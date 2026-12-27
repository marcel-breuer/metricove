<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import IconActionRow from '#lib/ui/IconActionRow.svelte';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import { Card } from '#lib/components/ui/card/index.js';
	import { formatDateTime, t } from '#lib/i18n';
	import { areaKeyForModule, type AreaKey } from '#lib/navigation';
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

	function itemIcon(item: NotificationItem): string {
		if (item.source === 'automation') return 'settings';
		if (item.source === 'mcp_approval') return 'mcp';
		return item.module || 'reminders';
	}

	function itemArea(item: NotificationItem): AreaKey {
		return areaKeyForModule(item.module ?? '') ?? (item.source === 'mcp_approval' ? 'data' : 'household');
	}

	function itemModuleLabel(item: NotificationItem): string {
		if (item.source === 'automation') return 'Automations';
		if (item.source === 'mcp_approval') return 'Approvals';
		const labels: Record<string, string> = {
			tasks: 'Tasks', notes: 'Notes', vehicles: 'Vehicles', utilities: 'Utilities', pantry: 'Pantry',
			shopping: 'Shopping', meal_planning: 'Meal planning', finance: 'Finance', analytics: 'Analytics', tracking: 'Tracking'
		};
		return labels[item.module ?? ''] ?? 'Notifications';
	}

	async function read(item: NotificationItem): Promise<void> {
		try {
			await markNotificationRead(item.id);
			await goto(href(item));
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('Could not update notification.');
		}
	}

	async function markRead(item: NotificationItem): Promise<void> {
		try {
			await markNotificationRead(item.id);
			await load(page);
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
	<Card variant="surface" class="mt-7 p-5 sm:p-6">
		<div class="flex flex-wrap items-center justify-between gap-3">
			<h2 class="text-xl font-semibold text-ink">{$t('Your notifications')}</h2>
			<div class="flex flex-wrap items-center gap-2">
				<a class="inline-flex items-center rounded-xl bg-surface-subtle px-3 text-sm text-ink-secondary" href="/approvals">{$t('Approvals')}</a>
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
			<ul class="mt-4 divide-y divide-line border-y border-line">
				{#each items as item (item.id)}
					<li>
						<IconActionRow area={itemArea(item)} icon={itemIcon(item)} title={$t(item.title_key) + (item.source === 'automation' && item.title_params.title ? ` · ${item.title_params.title}` : '')} meta={`${$t(itemModuleLabel(item))} · ${formatDateTime(item.created_at)}`} muted={Boolean(item.read_at)}>
							{#snippet children()}
								<Button variant="secondary" size="small" onclick={() => void read(item)}>{$t('Open record')}</Button>
								{#if !item.read_at}
									<DropdownMenu.Root>
										<DropdownMenu.Trigger>
											{#snippet child({ props })}<button {...props} type="button" class="grid size-11 place-items-center rounded-full text-ink-muted hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label={$t('Notification actions')}><MoreHorizontal aria-hidden="true" class="size-5" /></button>{/snippet}
										</DropdownMenu.Trigger>
										<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
											<DropdownMenu.Item onSelect={() => void markRead(item)}>{$t('Mark read')}</DropdownMenu.Item>
										</DropdownMenu.Content>
									</DropdownMenu.Root>
								{/if}
							{/snippet}
						</IconActionRow>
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
