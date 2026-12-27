<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import { recentSearchRecords, rememberSearchRecord } from '#lib/search';
	type HouseholdSearchResult = { type: string; title: string; url: string };

	import { iconButton } from '#lib/ui/styles';
	import { page } from '$app/state';
	import { afterNavigate, goto } from '$app/navigation';
	import { onDestroy, onMount, setContext } from 'svelte';
	import ChevronUp from '@lucide/svelte/icons/chevron-up';
	import Search from '@lucide/svelte/icons/search';
	import LogOut from '@lucide/svelte/icons/log-out';
	import Sun from '@lucide/svelte/icons/sun';
	import X from '@lucide/svelte/icons/x';
	import Plus from '@lucide/svelte/icons/plus';
	import type { LayoutProps } from './$types';
	import { csrfToken, type ApiResponse, type AuthUser } from '#lib/auth';
	import { apiRequest } from '#lib/api-client';
	import {
		clearForAccount,
		clearOffline,
		discardConflict,
		isNetworkFailure,
		listConflicts,
		offlineOwner,
		readSnapshot,
		retryConflict,
		saveSnapshot,
		syncOffline,
		type OfflineChange
	} from '#lib/offline';
	import * as Command from '#lib/components/ui/command/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import * as Dialog from '#lib/components/ui/dialog/index.js';
	import * as Sheet from '#lib/components/ui/sheet/index.js';
	import Button from '#lib/ui/Button.svelte';
	import MobileTabBar from '#lib/ui/MobileTabBar.svelte';
	import QuickAddPreview from '#lib/ui/QuickAddPreview.svelte';
	import NotificationBell from '#lib/ui/NotificationBell.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import UndoToast from '#lib/ui/UndoToast.svelte';
	import BrandMark from '#lib/ui/BrandMark.svelte';
	import IconTile from '#lib/ui/IconTile.svelte';
	import { numberLocale, setUserPreferences, t } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { MEASUREMENT_UNITS } from '#lib/measurement-units';
	import {
		APP_SHELL_CONTEXT,
		type AppShellContext,
		type AvailableModule
	} from '#lib/app-shell';
	import { quickAddModuleHref } from '#lib/quick-add-actions';
	import {
		areaKeyForModule,
		buildMobileTabLinks,
		buildNavigationGroups,
		buildQuickCreateGroups,
		isCommandShortcut,
		quickCreateHref,
		shouldOpenQuickCreate,
		type AreaKey,
		type NavigationLink
	} from '#lib/navigation';

	let { children }: LayoutProps = $props();

	let currentUser = $state<AuthUser | null>(null);
	let online = $state(true);
	let offlineConflicts = $state<OfflineChange[]>([]);
	let conflictBusy = $state('');
	const conflictReasons: Record<string, string> = {
		version: 'Someone else changed this item first.',
		permission: 'You can no longer change this item.',
		missing: 'This item no longer exists.',
		invalid: 'The server rejected this change.'
	};
	let measurementUnits = $state<string[]>([...MEASUREMENT_UNITS]);
	let modules = $state<AvailableModule[]>([]);
	let loading = $state(true);
	let shellError = $state('');
	let signOutError = $state('');
	let drawerOpen = $state(false);
	let headerElement = $state<HTMLElement | null>(null);
	// A header that wraps to a large share of the viewport (text resize, 400% zoom) must scroll away instead of covering content.
	let headerTall = $state(false);
	$effect(() => {
		if (!headerElement) return;
		const update = () => { headerTall = (headerElement?.offsetHeight ?? 0) > window.innerHeight * 0.3; };
		const observer = new ResizeObserver(update);
		observer.observe(headerElement);
		window.addEventListener('resize', update);
		update();
		return () => { observer.disconnect(); window.removeEventListener('resize', update); };
	});
	let searchOpen = $state(false);
	let drawerOpener: HTMLElement | null = null;
	let searchOpener: HTMLElement | null = null;
	let createOpener: HTMLElement | null = null;
	let searchQuery = $state('');
	let commandValue = $state('');
	let searchResults = $state<HouseholdSearchResult[]>([]);
	let recentResults = $state<HouseholdSearchResult[]>([]);
	let searchModule = $state('');
	let searchBusy = $state(false);
	let searchError = $state('');
	let searchTimer: ReturnType<typeof setTimeout> | undefined;
	let searchRequest = 0;
	let assistantAvailable = $state(false);
	let createMenuOpen = $state(false);
	const accountItemClass = 'min-h-11 cursor-pointer rounded-xl px-3 text-ink-secondary focus:bg-surface-subtle focus:text-ink';
	const searchTypeLabels: Record<string, string> = { tasks: 'Tasks', notes: 'Notes', recipes: 'Recipes', vehicles: 'Vehicles', utilities: 'Utilities', tracking: 'Tracking', shopping: 'Shopping', pantry: 'Pantry' };

	const shellContext: AppShellContext = {
		get currentUser() {
			return currentUser;
		},
		get measurementUnits() {
			return measurementUnits;
		},
		get modules() {
			return modules;
		},
		get loading() {
			return loading;
		},
		refresh: loadShell
	};
	setContext(APP_SHELL_CONTEXT, shellContext);

	const pathname = $derived(page.url.pathname);
	const navigationGroups = $derived(buildNavigationGroups(modules, currentUser?.is_admin === true, assistantAvailable));
	const mobileTabLinks = $derived(buildMobileTabLinks(modules));
	const quickCreateGroups = $derived(buildQuickCreateGroups(modules, currentUser?.is_admin === true, pathname));
	const mainNavigationGroups = $derived(navigationGroups.filter((group) => group.region === 'main'));

	onMount(() => {
		online = navigator.onLine;
		const updateNetworkState = () => online = navigator.onLine;
		const sync = async () => {
			if (!currentUser) return;
			await syncOffline(currentUser.id);
			offlineConflicts = await listConflicts(currentUser.id);
		};
		window.addEventListener('online', updateNetworkState);
		window.addEventListener('online', sync);
		window.addEventListener('offline', updateNetworkState);
		void loadShell().then(sync);
		const desktop = window.matchMedia('(min-width: 64rem)');
		function closeDrawerOnDesktop(event: MediaQueryListEvent): void {
			if (event.matches) drawerOpen = false;
		}
		desktop.addEventListener('change', closeDrawerOnDesktop);
		return () => {
			desktop.removeEventListener('change', closeDrawerOnDesktop);
			window.removeEventListener('online', updateNetworkState);
			window.removeEventListener('online', sync);
			window.removeEventListener('offline', updateNetworkState);
		};
	});
	onDestroy(() => {
		if (searchTimer) clearTimeout(searchTimer);
	});
	afterNavigate(() => {
		drawerOpen = false;
		createMenuOpen = false;
	});

	function isActive(path: string): boolean {
		if (path === '/') return pathname === '/';
		if (path === '/admin/settings') return pathname.startsWith('/admin/');
		if (path === '/admin/members') return pathname.startsWith('/admin/members');
		return pathname === path || pathname.startsWith(`${path}/`);
	}

	function areaForLink(link: NavigationLink): AreaKey {
		const moduleKey = link.moduleKey ?? link.anyModuleKeys?.[0];
		return moduleKey ? areaKeyForModule(moduleKey) ?? 'today' : 'today';
	}

	function openMobileNavigation(event: MouseEvent): void {
		drawerOpener = event.currentTarget instanceof HTMLElement ? event.currentTarget : null;
		drawerOpen = true;
	}

	function openQuickCreate(event?: MouseEvent): void {
		if (quickCreateGroups.length === 0) return;
		const trigger = event?.currentTarget ?? document.activeElement;
		createOpener = trigger instanceof HTMLElement && trigger !== document.body ? trigger : null;
		searchOpen = false;
		createMenuOpen = true;
	}

	function returnOverlayFocus(event: Event, opener: HTMLElement | null): void {
		if (!opener?.isConnected || !opener.getClientRects().length) return;
		event.preventDefault();
		opener.focus({ preventScroll: true });
	}

	/** Offline start: show the last shell this account saw on this device so queued work stays usable. */
	async function restoreOfflineShell(): Promise<boolean> {
		const owner = await offlineOwner();
		if (owner === null) return false;
		const saved = await readSnapshot<{ user: AuthUser; units: string[]; modules: AvailableModule[] }>(owner, 'shell');
		if (!saved) return false;
		currentUser = saved.user;
		measurementUnits = saved.units;
		modules = saved.modules;
		setUserPreferences(saved.user);
		online = false;
		return true;
	}

	async function resolveConflict(change: OfflineChange, action: 'retry' | 'discard'): Promise<void> {
		if (!currentUser) return;
		conflictBusy = change.id;
		try {
			if (action === 'discard') await discardConflict(change.id);
			else if (!(await retryConflict(change))) await discardConflict(change.id);
			await syncOffline(currentUser.id);
			offlineConflicts = await listConflicts(currentUser.id);
		} finally {
			conflictBusy = '';
		}
	}

	async function loadShell(): Promise<void> {
		loading = true;
		shellError = '';

		try {
			const setupResponse = await fetch('/api/setup/status', {
				headers: { Accept: 'application/json' }
			});
			if (setupResponse.status === 403) throw new Error('This network is not allowed to access this installation.');
			if (setupResponse.ok) {
				const setup = (await setupResponse.json()) as { setup_required?: boolean };
				if (setup.setup_required) {
					await goto('/setup');
					return;
				}
			}

			const sessionResponse = await fetch('/api/auth/session', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (sessionResponse.status === 403) throw new Error('This network is not allowed to access this installation.');
			if (sessionResponse.status === 401) {
				await goto('/login');
				return;
			}
			if (!sessionResponse.ok) throw new Error('Your session is unavailable. Try again.');

			const session = (await sessionResponse.json()) as ApiResponse;
			if (!session.user) {
				await goto('/login');
				return;
			}
			await clearForAccount(session.user.id);
			currentUser = session.user;
			measurementUnits = session.household?.measurement_units ?? [...MEASUREMENT_UNITS];
			setUserPreferences(session.user);
			online = true;

			const assistantStatusRequest = fetch('/api/ai/assistant', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			}).then(async (response) => {
				if (!response.ok) return false;
				const status = (await response.json()) as { available?: boolean };
				return status.available === true;
			}).catch(() => false);

			const modulesResponse = await fetch('/api/modules', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (modulesResponse.status === 401) {
				await goto('/login');
				return;
			}
			if (!modulesResponse.ok) throw new Error('Module navigation is unavailable. Try again.');

			const result = (await modulesResponse.json()) as { available_modules?: AvailableModule[] };
			modules = result.available_modules ?? [];
			assistantAvailable = await assistantStatusRequest;
			await saveSnapshot(session.user.id, 'shell', { user: session.user, units: measurementUnits, modules });
		} catch (cause) {
			if (isNetworkFailure(cause) && await restoreOfflineShell()) return;
			shellError = cause instanceof Error
				? cause.message
				: 'Metricove is unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	function updateSearch(query: string): void {
		searchQuery = query;
		searchError = '';
		if (searchTimer) clearTimeout(searchTimer);
		const request = ++searchRequest;
		if (query.trim().length < 2) {
			searchResults = [];
			searchBusy = false;
			return;
		}
		searchBusy = true;
		searchTimer = setTimeout(() => {
			void apiRequest<{ results: HouseholdSearchResult[] }>(`/api/search?q=${encodeURIComponent(query.trim())}`)
				.then((response) => {
					if (request === searchRequest) searchResults = response.results;
				})
				.catch(() => {
					if (request === searchRequest) searchError = 'Search is unavailable. Try again.';
				})
				.finally(() => {
					if (request === searchRequest) searchBusy = false;
				});
		}, 180);
	}

	function openSearchResult(url: string): void {
		const result = [...recentResults, ...searchResults].find((item) => item.url === url);
		if (result) void rememberSearchRecord(result).catch(() => undefined);
		if (searchTimer) clearTimeout(searchTimer);
		searchRequest++;
		searchBusy = false;
		searchOpen = false;
		searchQuery = '';
		searchResults = [];
		searchError = '';
		drawerOpen = false;
		void goto(url);
	}

	function openCommandPalette(event?: MouseEvent): void {
		if (searchOpen) return;
		const trigger = event?.currentTarget ?? document.activeElement;
		searchOpener = trigger instanceof HTMLElement && trigger !== document.body ? trigger : null;
		drawerOpen = false;
		createMenuOpen = false;
		searchModule = '';
		searchOpen = true;
		void recentSearchRecords().then((results) => { recentResults = results; }).catch(() => { recentResults = []; });
	}

	function selectSearchModule(module: string): void {
		searchModule = module;
		if (searchQuery.trim().length >= 2) updateSearch(searchQuery);
	}

	let searchGroups = $derived.by(() => {
		const groups = new Map<string, HouseholdSearchResult[]>();
		for (const result of searchResults) groups.set(result.type, [...(groups.get(result.type) ?? []), result]);
		return [...groups.entries()];
	});
	let visibleSearchGroups = $derived(searchGroups.filter(([module]) => !searchModule || module === searchModule));

	function askAssistant(): void {
		const question = searchQuery.trim();
		if (!question) return;
		if (searchTimer) clearTimeout(searchTimer);
		searchRequest++;
		searchBusy = false;
		searchOpen = false;
		searchQuery = '';
		searchResults = [];
		searchError = '';
		drawerOpen = false;
		void goto('/assistant', {
			state: { assistantQuestion: question, assistantSearchRequestId: crypto.randomUUID() }
		});
	}

	function handleWindowKeydown(event: KeyboardEvent): void {
		const target = event.target;
		const isEditing = target instanceof HTMLElement && Boolean(target.closest('input, textarea, select, [contenteditable], [role="textbox"]'));
		if (shouldOpenQuickCreate(event, isEditing, createMenuOpen, quickCreateGroups.length > 0)) {
			event.preventDefault();
			openQuickCreate();
			return;
		}
		if (isCommandShortcut(event)) {
			event.preventDefault();
			openCommandPalette();
		}
	}

	async function signOut(): Promise<void> {
		signOutError = '';
		const token = csrfToken();
		if (!token) {
			signOutError = 'Reload this page and try again.';
			return;
		}

		try {
			const response = await fetch('/api/auth/logout', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }
			});
			if (!response.ok) {
				signOutError = 'Sign-out is unavailable. Try again.';
				return;
			}

			currentUser = null;
			await clearOffline();
			drawerOpen = false;
			await goto('/login');
		} catch {
			signOutError = 'Sign-out is unavailable. Check your connection and try again.';
		}
	}
</script>

<svelte:head>
	<meta name="color-scheme" content="light dark" />
</svelte:head>

<svelte:window onkeydown={handleWindowKeydown} />

{#snippet brand()}
	<a href="/" class="flex items-center gap-3 px-2 text-lg font-semibold tracking-tight text-ink">
		<span class="grid size-9 place-items-center rounded-xl bg-accent text-on-accent"><BrandMark class="size-6" /></span>
		<span>Metricove</span>
	</a>
{/snippet}

{#snippet navLinks(links: NavigationLink[], large = false)}
	<div class="space-y-0.5">
		{#each links as link (link.href)}
			<a href={link.href} aria-current={isActive(link.href) ? 'page' : undefined} class="app-nav-link flex min-h-9 min-w-0 items-center gap-2.5 rounded-lg px-2 text-sm font-medium transition-colors {large ? 'min-h-12 rounded-xl px-3' : ''} {isActive(link.href) ? 'bg-surface-subtle font-semibold text-ink' : 'text-ink-secondary hover:bg-surface-subtle hover:text-ink'}">
				<IconTile area={areaForLink(link)} icon={link.icon} size="sm" class={large ? '' : 'size-7 rounded-lg'} />
				<span class="min-w-0 truncate">{$t(link.label)}</span>
			</a>
		{/each}
	</div>
{/snippet}

{#snippet navigation(label: string, large = false)}
	<nav aria-label={$t(label)} class="no-scrollbar min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain [scrollbar-width:thin]">
		{#each mainNavigationGroups as group (group.id)}
			<div role="group" aria-labelledby={`navigation-${group.id}`}>
				<span id={`navigation-${group.id}`} class="mb-1 block px-2 text-xs font-medium leading-4 text-ink-muted">{$t(group.label)}</span>
				{@render navLinks(group.links, large)}
			</div>
		{/each}
	</nav>
{/snippet}

{#snippet account()}
	<div class="shrink-0 border-t border-line pt-3">
		{#if signOutError}<Notice tone="error" message={signOutError} class="mb-3" />{/if}
		<DropdownMenu.Root>
			<DropdownMenu.Trigger class="flex min-h-12 w-full min-w-0 cursor-pointer items-center gap-2.5 rounded-xl px-2 text-left transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
				<span class="grid size-9 shrink-0 place-items-center rounded-full bg-surface-subtle text-sm font-semibold text-accent-ink" aria-hidden="true">{currentUser?.name.slice(0, 1).toUpperCase() ?? '…'}</span>
				<span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-ink">{currentUser?.name ?? $t('Loading account')}</span><span class="mt-0.5 block text-xs text-ink-muted">{$t('Profile & account')}</span></span>
				<ChevronUp class="size-4 shrink-0 text-ink-muted" aria-hidden="true" />
			</DropdownMenu.Trigger>
			<DropdownMenu.Content variant="chrome" side="top" sideOffset={8} loop>
				<DropdownMenu.Group>
					<DropdownMenu.Item class={accountItemClass}>
						{#snippet child({ props })}
							<a {...props} href="/profile" aria-current={isActive('/profile') ? 'page' : undefined}>{$t('Profile')}</a>
						{/snippet}
					</DropdownMenu.Item>
					{#if currentUser?.is_admin}
						<DropdownMenu.Item class={accountItemClass}>
							{#snippet child({ props })}
								<a {...props} href="/admin/settings" aria-current={isActive('/admin/settings') ? 'page' : undefined}>{$t('Settings')}</a>
							{/snippet}
						</DropdownMenu.Item>
					{/if}
					<DropdownMenu.Item class={accountItemClass}>
						{#snippet child({ props })}
							<a {...props} href="/settings/automations" aria-current={isActive('/settings/automations') ? 'page' : undefined}>{$t('Automations')}</a>
						{/snippet}
					</DropdownMenu.Item>
					<DropdownMenu.Item class={accountItemClass}>
						{#snippet child({ props })}
							<a {...props} href="/profile?tab=region">{$t('Appearance & region')}</a>
						{/snippet}
					</DropdownMenu.Item>
					<DropdownMenu.Separator class="my-1" />
					<DropdownMenu.Item class={accountItemClass} onSelect={() => void signOut()}>{$t('Sign out')}</DropdownMenu.Item>
				</DropdownMenu.Group>
			</DropdownMenu.Content>
		</DropdownMenu.Root>
	</div>
{/snippet}

<div class="app-shell bg-page min-h-screen text-ink lg:flex">
	<a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-40 focus:inline-flex focus:min-h-11 focus:items-center focus:rounded-lg focus:bg-accent focus:px-3 focus:py-2 focus:text-sm focus:font-semibold focus:text-on-accent">{$t('Skip to content')}</a>
	<aside class="surface-chrome sticky top-0 hidden h-screen w-[15.5rem] shrink-0 border-r px-3 py-4 lg:flex lg:flex-col">
		<div class="mb-4 shrink-0">{@render brand()}</div>
		{@render navigation('Main navigation')}
		{@render account()}
	</aside>

	<div class="min-w-0 flex-1">
		<header bind:this={headerElement} class="{headerTall ? 'relative' : 'sticky top-0'} z-20 border-b surface-chrome px-4 sm:px-7 lg:px-10">
			<div class="flex min-h-14 items-center gap-[4px] py-2 sm:gap-3">
				<a href="/" aria-label={$t('Metricove home')} class="grid size-9 shrink-0 place-items-center rounded-xl bg-accent text-on-accent lg:hidden">
					<BrandMark class="size-6" />
				</a>
				<button type="button" onclick={openCommandPalette} aria-keyshortcuts="Meta+K Control+K" class="hidden min-h-11 w-full max-w-[34rem] min-w-0 flex-1 items-center gap-2 rounded-xl border border-control-line bg-control px-3 text-left text-sm text-ink-subtle transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink lg:flex">
					<Search aria-hidden="true" class="size-5 shrink-0 text-ink-muted" strokeWidth={1.7} />
					<span class="min-w-0 flex-1 truncate">{$t('Search pages, records and actions')}</span>
					<kbd aria-hidden="true" class="hidden shrink-0 rounded-md border border-line px-1.5 py-0.5 text-[0.6875rem] text-ink-muted md:inline">⌘ K / Ctrl K</kbd>
				</button>
				<div class="min-w-0 flex-1 lg:min-w-4"></div>
				<button type="button" onclick={openCommandPalette} aria-label={$t('Search')} aria-keyshortcuts="Meta+K Control+K" class="grid size-11 shrink-0 place-items-center rounded-xl text-ink-muted transition-colors hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink lg:hidden">
					<Search aria-hidden="true" class="size-5" strokeWidth={1.7} />
				</button>
						{#if !loading && quickCreateGroups.length > 0}
				<button type="button" onclick={openQuickCreate} aria-keyshortcuts="N" class="hidden min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-accent px-4 text-sm font-semibold text-on-accent transition-[filter] hover:brightness-95 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink lg:inline-flex">
					<Plus aria-hidden="true" class="size-4" strokeWidth={2} /><span>{$t('New')}</span>
				</button>
			{/if}
			<NotificationBell />
			</div>
		</header>

		<Sheet.Root bind:open={drawerOpen}>
			<Sheet.Content variant="chrome" side="bottom" showCloseButton={false} onCloseAutoFocus={(event) => returnOverlayFocus(event, drawerOpener)} class="gap-0 px-4 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))] data-[side=bottom]:max-h-[85dvh] data-[side=bottom]:rounded-t-[var(--radius-panel)]">
				<div class="mb-3 flex items-center justify-between">
					<Sheet.Title class="text-lg font-semibold text-ink">{$t('More')}</Sheet.Title>
					<Sheet.Close aria-label={$t('Close menu')} class={iconButton}><X aria-hidden="true" class="size-5" strokeWidth={1.7} /></Sheet.Close>
				</div>
				<div class="no-scrollbar min-h-0 space-y-5 overflow-y-auto overscroll-contain">
					{#each navigationGroups as group (group.id)}
						<section aria-labelledby={`more-${group.id}`}>
							<h2 id={`more-${group.id}`} class="mb-2 px-1 text-xs font-medium leading-4 text-ink-muted">{$t(group.label)}</h2>
							{@render navLinks(group.links, true)}
							{#if group.id === 'footer'}
								<a href="/settings/automations" aria-current={isActive('/settings/automations') ? 'page' : undefined} class="app-nav-link flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink">
									<IconTile area="household" icon="settings" size="sm" /><span>{$t('Automations')}</span>
								</a>
								<a href="/profile?tab=region" class="app-nav-link flex min-h-12 items-center gap-3 rounded-xl px-3 text-sm font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink">
									<IconTile area="today" size="sm"><Sun aria-hidden="true" class="size-4" strokeWidth={1.7} /></IconTile><span>{$t('Appearance & region')}</span>
								</a>
								{#if signOutError}<Notice tone="error" message={signOutError} class="my-2" />{/if}
								<button type="button" onclick={() => void signOut()} class="app-nav-link flex min-h-12 w-full items-center gap-3 rounded-xl px-3 text-left text-sm font-medium text-ink-secondary hover:bg-surface-subtle hover:text-ink">
									<IconTile area="today" size="sm"><LogOut aria-hidden="true" class="size-4" strokeWidth={1.7} /></IconTile><span>{$t('Sign out')}</span>
								</button>
							{/if}
						</section>
					{/each}
				</div>
			</Sheet.Content>
		</Sheet.Root>

		<Dialog.Root bind:open={createMenuOpen}>
			<Dialog.Content variant="surface" onCloseAutoFocus={(event) => returnOverlayFocus(event, createOpener)} class="w-[min(42rem,calc(100vw-2rem))] gap-4 border border-line bg-surface p-5 text-ink shadow-xl sm:max-w-[42rem] sm:p-6">
				<Dialog.Title class="pr-10 text-xl font-semibold">{$t('New')}</Dialog.Title>
				<div class="no-scrollbar max-h-[min(70dvh,34rem)] space-y-4 overflow-y-auto">
					{#each quickCreateGroups as group (group.id)}
						<section aria-labelledby={`create-${group.id}`}>
							<h2 id={`create-${group.id}`} class="mb-2 text-xs font-medium text-ink-muted">{$t(group.label)}</h2>
							<div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
								{#each group.actions as action (action.id)}
									<a href={quickCreateHref(action, pathname)} onclick={() => createMenuOpen = false} class="flex min-h-16 min-w-0 items-center gap-3 rounded-xl border border-line bg-surface px-3 py-2 text-left text-sm font-medium text-ink-secondary transition-colors hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
										<IconTile area={group.id as AreaKey} icon={action.icon} size="md" />
										<span class="min-w-0 truncate">{$t(action.label)}</span>
									</a>
								{/each}
							</div>
						</section>
					{/each}
				</div>
			</Dialog.Content>
		</Dialog.Root>

		<main id="main-content" tabindex="-1" class="mx-auto w-full max-w-screen-2xl px-4 pt-6 pb-[calc(5rem+env(safe-area-inset-bottom))] sm:px-7 sm:pt-8 lg:px-10 lg:py-10">
			{#if !online}<p role="status" class="mb-4 rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm">{$t('Offline')}</p>{/if}
			{#if offlineConflicts.length}
				<section role="alert" class="mb-4 rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm">
					<p class="font-semibold">{$t('Some offline changes need your attention.')}</p>
					<ul class="mt-2 grid gap-2">
						{#each offlineConflicts as conflict (conflict.id)}
							<li class="flex flex-wrap items-center justify-between gap-2">
								<span>{conflict.label}: {$t(conflictReasons[conflict.reason ?? 'invalid'])}</span>
								<span class="flex gap-2">
									<Button type="button" variant="secondary" disabled={conflictBusy === conflict.id} onclick={() => resolveConflict(conflict, 'retry')}>{$t('Apply again')}</Button>
									<Button type="button" variant="ghost" disabled={conflictBusy === conflict.id} onclick={() => resolveConflict(conflict, 'discard')}>{$t('Discard')}</Button>
								</span>
							</li>
						{/each}
					</ul>
				</section>
			{/if}
			{#if shellError}
				<ErrorState message={shellError} retry={() => void loadShell()} retryLabel={$t("Try again")} class="mb-6" />
			{/if}
			<Command.Dialog
				bind:open={searchOpen}
				bind:value={commandValue}
				onCloseAutoFocus={(event) => returnOverlayFocus(event, searchOpener)}
				title={$t('Search your household')}
				description={$t('Find pages, actions and records you can access.')}
				class="w-[min(42rem,calc(100vw-1rem))] border border-line bg-surface text-ink shadow-xl sm:max-w-[42rem]"
			>
				<Command.Input bind:value={searchQuery} oninput={(event) => updateSearch(event.currentTarget.value)} aria-label={$t('Search pages, records and actions')} placeholder={$t('Search pages, records and actions')} class="h-12 px-3 text-base" />
				<div class="min-h-0 max-h-[min(62dvh,36rem)] overflow-y-auto p-2">
					<QuickAddPreview
						query={searchQuery}
						{modules}
						isAdmin={currentUser?.is_admin === true}
						onOpenForm={openSearchResult}
						onSaved={(target) => openSearchResult(quickAddModuleHref(target))}
					/>
					{#if searchQuery.trim().length >= 2 && searchResults.length > 0}
						<div class="flex flex-wrap gap-2 px-2 py-2" role="group" aria-label={$t('Filter results by module')}>
							<button type="button" class="rounded-full border border-line px-3 py-1 text-xs text-ink-secondary hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-accent" aria-pressed={!searchModule} onclick={() => selectSearchModule('')}>{$t('All modules')}</button>
							{#each searchGroups as [module, results] (module)}
								<button type="button" class="rounded-full border border-line px-3 py-1 text-xs text-ink-secondary hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-accent" aria-pressed={searchModule === module} onclick={() => selectSearchModule(module)}>{$t(searchTypeLabels[module] ?? 'Records')} <span class="tabular-nums">{formatNumber(results.length, { locale: $numberLocale })}</span></button>
							{/each}
						</div>
					{/if}
					{#if searchBusy}<Command.Loading class="px-3 py-2"><Skeleton variant="line" label={$t("Searching")} /></Command.Loading>{/if}
					{#if searchError}<ErrorState class="mx-3 my-2" message={searchError} retry={() => updateSearch(searchQuery)} />{/if}
					<Command.List aria-label={$t('Search results')}>
						{#if !searchBusy && !searchError}<Command.Empty class="px-3 py-4"><EmptyState variant="compact" title={$t('No results found')} /></Command.Empty>{/if}
						<Command.Group heading={$t('Pages')}>
							{#each navigationGroups as group (group.id)}
								{#each group.links as link (link.href)}
									<Command.Item value={$t(link.label)} onSelect={() => openSearchResult(link.href)} class="min-h-12 text-ink-secondary data-selected:bg-surface-subtle data-selected:text-ink">
										<IconTile area={group.id === 'footer' ? 'today' : group.id as AreaKey} icon={link.icon} size="sm" /><span class="min-w-0 flex-1 truncate">{$t(link.label)}</span><span class="text-xs text-ink-muted max-[359px]:hidden">{$t(group.label)}</span>
									</Command.Item>
								{/each}
							{/each}
						</Command.Group>
						{#if (searchQuery.trim().length < 2 && recentResults.length > 0) || visibleSearchGroups.length > 0}
							<Command.Group heading={$t('Records')}>
								{#if searchQuery.trim().length < 2}
									{#each recentResults as result (`recent-${result.type}-${result.url}`)}
										<Command.Item value={`${$t(searchTypeLabels[result.type] ?? 'Records')} ${result.title}`} onSelect={() => openSearchResult(result.url)} class="min-h-12 text-ink-secondary data-selected:bg-surface-subtle data-selected:text-ink">
											<IconTile area={areaKeyForModule(result.type) ?? 'today'} icon={result.type} size="sm" /><span class="min-w-0 flex-1 truncate">{result.title}</span><span class="text-xs text-ink-muted">{$t(searchTypeLabels[result.type] ?? 'Records')}</span>
										</Command.Item>
									{/each}
								{:else}
									{#each visibleSearchGroups as [module, results] (module)}
										{#each results as result (`${result.type}-${result.title}-${result.url}`)}
											<Command.Item value={`${$t(searchTypeLabels[result.type] ?? 'Records')} ${result.title}`} onSelect={() => openSearchResult(result.url)} class="min-h-12 text-ink-secondary data-selected:bg-surface-subtle data-selected:text-ink">
												<IconTile area={areaKeyForModule(result.type) ?? 'today'} icon={result.type} size="sm" /><span class="min-w-0 flex-1 truncate">{result.title}</span><span class="text-xs text-ink-muted">{$t(searchTypeLabels[module] ?? 'Records')}</span>
											</Command.Item>
										{/each}
									{/each}
								{/if}
							</Command.Group>
						{/if}
						{#if quickCreateGroups.length > 0 || assistantAvailable}
							<Command.Group heading={$t('Actions')}>
								{#each quickCreateGroups as group (group.id)}
									{#each group.actions as action (action.id)}
										<Command.Item value={$t(action.label)} onSelect={() => openSearchResult(quickCreateHref(action, pathname))} class="min-h-12 text-ink-secondary data-selected:bg-surface-subtle data-selected:text-ink">
											<IconTile area={group.id as AreaKey} icon={action.icon} size="sm" /><span class="min-w-0 flex-1 truncate">{$t(action.label)}</span><span class="text-xs text-ink-muted max-[359px]:hidden">{$t(group.label)}</span>
										</Command.Item>
									{/each}
								{/each}
								{#if assistantAvailable && searchQuery.trim().length > 0}
									<Command.Item value={`${$t('Ask assistant')} ${searchQuery}`} onSelect={askAssistant} class="min-h-12 text-ink-secondary data-selected:bg-surface-subtle data-selected:text-ink">
										<IconTile area="data" icon="assistant" size="sm" /><span class="min-w-0 flex-1">{$t('Ask assistant')}</span><Command.Shortcut>↵</Command.Shortcut>
									</Command.Item>
								{/if}
							</Command.Group>
						{/if}
					</Command.List>
				</div>
				<div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line px-3 py-2 text-xs text-ink-muted">
					<span><kbd class="rounded border border-line px-1">↑</kbd> <kbd class="rounded border border-line px-1">↓</kbd> {$t('Navigate')}</span>
					<span><kbd class="rounded border border-line px-1">↵</kbd> {$t('Open result')}</span>
					<span><kbd class="rounded border border-line px-1">Esc</kbd> {$t('Close palette')}</span>
				</div>
			</Command.Dialog>
			{#if loading}
				<Skeleton variant="list" label={$t("Loading account")} />
			{:else if !shellError && currentUser}
				{@render children()}
				<UndoToast />
			{/if}
			{#if !loading && !shellError && currentUser}
				<MobileTabBar links={mobileTabLinks} {isActive} canCreate={quickCreateGroups.length > 0} onCreate={openQuickCreate} onMore={openMobileNavigation} />
			{/if}
		</main>
	</div>
</div>
