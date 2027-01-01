<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import IngredientCombobox from '#lib/ui/IngredientCombobox.svelte';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import { quickStockDelta } from './stock-step';
	import { Ellipsis, Minus, Plus } from '@lucide/svelte';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import { control, field, fieldLabel } from '#lib/ui/styles';
	import Notice from '#lib/ui/Notice.svelte';
	import Button from '#lib/ui/Button.svelte';
	import { swipeActions } from '#lib/list-interactions';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { numberLocale, t, uiLanguage, formatDate as formatLocaleDate, formatDateTime } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Modal from '#lib/ui/Modal.svelte';
	import { defaultVisibility } from '#lib/visibility-default';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { canonicalizeDecimalInput, formatMeasurement, formatNumber, formatQuantityInput } from '#lib/number-format';
	import { groupedMeasurementUnitOptions, unitLabel } from '#lib/measurement-units';
	import { isPantryLowStock, pantryMissingQuantity, pantryStatTone, type PantryExpiryStatus, type PantryItem, type PantryMovement, type PantryResponse } from '#lib/pantry';
	import type { ShoppingList } from '#lib/shopping';

	type ExpiryFilter = 'all' | 'expired' | 'soon' | 'none';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'pantry'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canManageShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const canAdd = $derived(canCreate || canManageShared);
	const canAddShoppingItems = $derived(shell.modules.find((module) => module.key === 'shopping')?.capabilities.create ?? false);
	const canViewShoppingLists = $derived(shell.modules.find((module) => module.key === 'shopping')?.capabilities.view ?? false);
	const createRequested = $derived(page.url.searchParams.get('new') === 'item');
	const unitOptions = $derived(shell.measurementUnits);
	function displayUnit(unit: string): string { return unitLabel(unit, $uiLanguage); }
	const expiryFilters: { key: ExpiryFilter; label: string }[] = [
		{ key: 'all', label: 'All stock' },
		{ key: 'soon', label: 'Expiring soon' },
		{ key: 'expired', label: 'Expired' },
		{ key: 'none', label: 'No date' }
	];

	let items = $state<PantryItem[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let loadError = $state('');
	let historyError = $state('');
	let error = $state('');
	let message = $state('');
	let filter = $state<ExpiryFilter>('all');
	let editorOpen = $state(false);
	let editingItem = $state<PantryItem | null>(null);
	let name = $state('');
	let ingredientId = $state<number | null>(null);
	let quantity = $state('');
	let minQuantity = $state('');
	let unit = $state('g');
	let location = $state('');
	let bestBefore = $state('');
	let visibility = $state<'private' | 'household'>('private');
	let visibilityChosen = $state(false);
	$effect(() => {
		if (editorOpen && !editingItem && !visibilityChosen) visibility = defaultVisibility(canManageShared);
	});
	let adjustmentItem = $state<PantryItem | null>(null);
	let adjustmentOpen = $state(false);
	let adjustment = $state('');
	let adjustmentNote = $state('');
	let itemToDelete = $state<PantryItem | null>(null);
	let deleteOpen = $state(false);
	let historyItemId = $state<number | null>(null);
	let history = $state<PantryMovement[]>([]);
	let historyLoading = $state(false);
	let suggestionItem = $state<PantryItem | null>(null);
	let suggestionOpen = $state(false);
	let shoppingLists = $state<ShoppingList[]>([]);
	let shoppingListId = $state('');
	let loadingShoppingLists = $state(false);

	$effect(() => {
		if (!createRequested || !canAdd) return;
		openNewItem();
		void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
	});

	const expiringSoon = $derived(items.filter((item) => item.expiry_status === 'today' || item.expiry_status === 'soon').length);
	const expired = $derived(items.filter((item) => item.expiry_status === 'expired').length);
	const totalStockLines = $derived(items.length);
	const expiringTone = $derived(pantryStatTone(expiringSoon, 'warning'));
	const expiredTone = $derived(pantryStatTone(expired, 'danger'));

	$effect(() => {
		if (!shell.loading && canView) void loadItems();
	});

	async function api<T extends PantryResponse>(path: string, method = 'GET', body?: object): Promise<T> {
		const headers: Record<string, string> = { Accept: 'application/json' };
		if (method !== 'GET') {
			const token = csrfToken();
			if (!token) throw new Error('Reload this page and try again.');
			headers['X-XSRF-TOKEN'] = token;
			if (body) headers['Content-Type'] = 'application/json';
		}
		const response = await fetch(path, {
			method,
			credentials: 'same-origin',
			headers,
			...(body ? { body: JSON.stringify(body) } : {})
		});
		if (response.status === 401) {
			await goto('/login');
			throw new Error('Your session has expired.');
		}
		const result = (await response.json()) as T & ApiResponse;
		if (!response.ok) throw new Error(firstError(result) || result.message || 'The pantry could not complete that request.');
		return result as T;
	}

	async function loadItems(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const query = filter === 'all' ? '' : `?expiry=${filter}`;
			const result = await api(`/api/pantry${query}`);
			items = result.items ?? [];
			if (historyItemId !== null && !items.some((item) => item.id === historyItemId)) {
				historyItemId = null;
				history = [];
			}
		} catch {
			loadError = 'The pantry could not be loaded.';
		} finally {
			loading = false;
		}
	}

	function openNewItem(): void {
		editingItem = null;
		name = '';
		ingredientId = null;
		quantity = '';
		minQuantity = '';
		unit = 'g';
		location = '';
		bestBefore = '';
		visibility = defaultVisibility(canManageShared);
		visibilityChosen = false;
		error = '';
		message = '';
		editorOpen = true;
	}

	function openEdit(item: PantryItem): void {
		editingItem = item;
		name = item.name;
		ingredientId = item.ingredient_id ?? null;
		location = item.location ?? '';
		bestBefore = item.best_before_on ?? '';
		minQuantity = formatQuantityInput(item.min_quantity, $numberLocale);
		error = '';
		message = '';
		editorOpen = true;
	}

	function closeEditor(): void {
		editorOpen = false;
		editingItem = null;
	}

	async function saveItem(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		error = '';
		message = '';
		const body = editingItem
			? {
				expected_version: editingItem.version,
				name,
				ingredient_id: ingredientId,
				min_quantity: minQuantity === '' ? null : canonicalizeDecimalInput(minQuantity, $numberLocale),
				location: location || null,
				best_before_on: bestBefore || null
			}
			: {
				name,
				ingredient_id: ingredientId,
				quantity: canonicalizeDecimalInput(quantity, $numberLocale),
				unit,
				min_quantity: minQuantity === '' ? null : canonicalizeDecimalInput(minQuantity, $numberLocale),
				location: location || null,
				best_before_on: bestBefore || null,
				visibility
			};
		saving = true;
		try {
			await api(editingItem ? `/api/pantry/${editingItem.id}` : '/api/pantry', editingItem ? 'PATCH' : 'POST', body);
			message = editingItem ? 'Pantry details updated.' : 'Pantry item added.';
			closeEditor();
			await loadItems();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The pantry item could not be saved.';
			if (error.includes('changed since it was loaded')) await loadItems();
		} finally {
			saving = false;
		}
	}

	async function openShoppingSuggestion(item: PantryItem): Promise<void> {
		error = '';
		loadingShoppingLists = true;
		suggestionItem = item;
		try {
			const result = await api('/api/shopping/lists');
			shoppingLists = (result.lists ?? []).filter((list) => list.can_add_items);
			shoppingListId = shoppingLists[0] ? String(shoppingLists[0].id) : '';
			suggestionOpen = true;
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('Shopping lists could not be loaded.');
		} finally {
			loadingShoppingLists = false;
		}
	}

	async function addMissingAmount(): Promise<void> {
		if (!suggestionItem || !shoppingListId) return;
		error = '';
		saving = true;
		try {
			const result = await api(`/api/pantry/${suggestionItem.id}/shopping-suggestion`, 'POST', { list_id: Number(shoppingListId) });
			message = $t(result.added ? 'Added to shopping list.' : 'Already on this shopping list.');
			suggestionOpen = false;
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('The shopping suggestion could not be added.');
		} finally {
			saving = false;
		}
	}

	function openAdjustment(item: PantryItem): void {
		adjustmentItem = item;
		adjustmentOpen = true;
		adjustment = '';
		adjustmentNote = '';
		error = '';
		message = '';
	}

	async function recordAdjustment(item: PantryItem, amount: string, note: string | null): Promise<boolean> {
		error = '';
		message = '';
		saving = true;
		try {
			await api(`/api/pantry/${item.id}/adjustments`, 'POST', {
				expected_version: item.version,
				quantity_delta: amount,
				note
			});
			message = 'Stock adjustment recorded.';
			await loadItems();
			if (historyItemId !== null) await loadHistory(historyItemId);
			return true;
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The stock adjustment could not be saved.';
			if (error.includes('changed since it was loaded')) await loadItems();
			return false;
		} finally {
			saving = false;
		}
	}

	async function quickAdjust(item: PantryItem, direction: 1 | -1): Promise<void> {
		if (direction < 0 && Number(item.quantity) <= 0) return;
		await recordAdjustment(item, quickStockDelta(item.quantity, item.unit, direction), null);
	}

	function stepLabel(item: PantryItem, direction: 1 | -1): string {
		const amount = quickStockDelta(item.quantity, item.unit, direction).replace('-', '');
		return $t(direction > 0 ? 'Increase {item} by {amount}' : 'Decrease {item} by {amount}', { item: item.name, amount: `${formatMeasurement(amount, item.unit)} ${displayUnit(item.unit)}` });
	}

	async function saveAdjustment(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!adjustmentItem) return;
		if (await recordAdjustment(adjustmentItem, canonicalizeDecimalInput(adjustment, $numberLocale), adjustmentNote || null)) {
			adjustmentItem = null;
			adjustmentOpen = false;
		}
	}

	async function deleteItem(item: PantryItem): Promise<void> {
		error = '';
		message = '';
		saving = true;
		try {
			await api(`/api/pantry/${item.id}`, 'DELETE', { expected_version: item.version });
			itemToDelete = null;
			deleteOpen = false;
			if (historyItemId === item.id) {
				historyItemId = null;
				history = [];
			}
			message = 'Pantry item deleted.';
			await loadItems();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The pantry item could not be deleted.';
			if (error.includes('changed since it was loaded')) await loadItems();
		} finally {
			saving = false;
		}
	}

	async function toggleHistory(item: PantryItem): Promise<void> {
		if (historyItemId === item.id) {
			historyItemId = null;
			history = [];
			return;
		}
		await loadHistory(item.id);
	}

	async function loadHistory(itemId: number): Promise<void> {
		historyError = '';
		historyItemId = itemId;
		historyLoading = true;
		try {
			const result = await api(`/api/pantry/${itemId}/movements`);
			history = result.movements ?? [];
		} catch {
			historyError = 'Movement history could not be loaded.';
		} finally {
			historyLoading = false;
		}
	}

	function setFilter(value: ExpiryFilter): void {
		filter = value;
		void loadItems();
	}

	function expiryLabel(status: PantryExpiryStatus, date: string | null): string {
		if (!date || status === 'none') return $t('No best-before date');
		if (status === 'expired') return `${$t('Expired')} · ${formatDate(date)}`;
		if (status === 'today') return `${$t('Best before today')} · ${formatDate(date)}`;
		return $t('Best before {date}', { date: formatDate(date) });
	}

	function expiryTone(status: PantryExpiryStatus): string {
		if (status === 'expired') return 'border-danger/25 bg-danger/10 text-danger';
		if (status === 'today' || status === 'soon') return 'border-warning/25 bg-warning/10 text-warning';
		return 'border-line bg-surface/[0.04] text-ink-secondary';
	}

	function formatDate(value: string): string {
		return formatLocaleDate(`${value}T00:00:00`, { dateStyle: 'medium' });
	}

	function formatTimestamp(value: string | null): string {
		if (!value) return 'Just now';
		return formatDateTime(value);
	}
</script>

<svelte:head>
	<title>{$t("Pantry")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Track food stock, storage, quantities and best-before dates.")} />
</svelte:head>

<div class="mx-auto max-w-6xl space-y-8">
	<PageHeading area="Kitchen" title="Pantry" description="Keep quantities and best-before dates together. Each stock change is recorded with its own unit and history.">
		{#snippet actions()}
			{#if canAdd}<Button size="medium" variant="primary" onclick={openNewItem}>{$t(ACTION_LABELS.create)}</Button>{/if}
		{/snippet}
	</PageHeading>

	{#if message}
		<Notice tone="success" message={message} />
	{/if}
	{#if error}
		<Notice tone="error" message={error} />
	{/if}

	{#if !shell.loading && !canView}
		<Card as="section" variant="surface" class="p-6 text-sm text-ink-secondary">{$t("Pantry access is not enabled for your account.")}</Card>
	{:else}
		<section class="grid grid-cols-3 gap-2 sm:gap-3" aria-label={$t("Pantry summary")}>
			<Card variant="surface" class="min-w-0 p-3 sm:p-5">
				<p class="line-clamp-2 text-xs leading-tight text-ink-muted sm:text-sm">{$t("Stock lines")}</p>
				<p class="mt-1 text-xl font-semibold text-ink sm:mt-2 sm:text-3xl">{loading ? '—' : formatNumber(totalStockLines)}</p>
			</Card>
			<Card variant={expiringTone === 'neutral' ? 'surface' : expiringTone} class="min-w-0 p-3 sm:p-5">
				<p class="line-clamp-2 text-xs leading-tight sm:text-sm {expiringTone === 'neutral' ? 'text-ink-muted' : 'text-warning/70'}">{$t("Expiring in 7 days")}</p>
				<p class="mt-1 text-xl font-semibold sm:mt-2 sm:text-3xl {expiringTone === 'neutral' ? 'text-ink' : 'text-warning'}">{loading ? '—' : formatNumber(expiringSoon)}</p>
			</Card>
			<Card variant={expiredTone === 'neutral' ? 'surface' : expiredTone} class="min-w-0 p-3 sm:p-5">
				<p class="line-clamp-2 text-xs leading-tight sm:text-sm {expiredTone === 'neutral' ? 'text-ink-muted' : 'text-danger/70'}">{$t("Past best-before")}</p>
				<p class="mt-1 text-xl font-semibold sm:mt-2 sm:text-3xl {expiredTone === 'neutral' ? 'text-ink' : 'text-danger'}">{loading ? '—' : formatNumber(expired)}</p>
			</Card>
		</section>

		<Modal bind:open={editorOpen} size="wide" title={$t(editingItem ? 'Edit pantry item' : 'Add to pantry')} description={editingItem ? editingItem.name : $t('New stock line')}>
			{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
			<form id="pantry-item-form" onsubmit={saveItem} class="grid gap-x-6 gap-y-5 sm:grid-cols-2 lg:grid-cols-4">
				<label class="{field} sm:col-span-2">
					<span class="{fieldLabel}">{$t("Food or item name")}</span>
					<IngredientCombobox bind:value={name} bind:ingredientId label={$t('Food or item name')} required maxlength={180} placeholder={$t('Oat milk')} />
				</label>
				{#if !editingItem}
					<label class="{field}">
						<span class="{fieldLabel}">{$t("Starting quantity")}</span>
						<Input variant="soft" bind:value={quantity} type="text" inputmode="decimal" required class={control} placeholder={$t('e.g. 1')} />
					</label>
					<label class="{field}">
						<span class="{fieldLabel}">{$t("Unit")}</span>
						<NativeSelect.Root variant="soft" bind:value={unit} required>
							{@const unitGroups = groupedMeasurementUnitOptions(unit, unitOptions, $uiLanguage)}
							{#each unitGroups.common as option (option)}<NativeSelect.Option value={option}>{unitLabel(option, $uiLanguage)}</NativeSelect.Option>{/each}
							{#if unitGroups.other.length > 0}<NativeSelect.OptGroup label={$t('Other units')}>{#each unitGroups.other as option (option)}<NativeSelect.Option value={option}>{unitLabel(option, $uiLanguage)}</NativeSelect.Option>{/each}</NativeSelect.OptGroup>{/if}
						</NativeSelect.Root>
					</label>
				{:else}
					<p class="self-end pb-3 text-sm text-ink-muted sm:col-span-2">{$t("Quantity and unit:")} <span class="ml-1 text-ink">{formatMeasurement(editingItem.quantity, editingItem.unit)} {displayUnit(editingItem.unit)}</span></p>
				{/if}
				<label class="{field} sm:col-span-2">
					<span class="{fieldLabel}">{$t("Storage location")} <span class="font-normal text-ink-muted">{$t("(optional)")}</span></span>
					<Input variant="soft" bind:value={location} maxlength={120} class={control} placeholder={$t("Fridge, pantry shelf")} />
				</label>
				<label class="{field}">
					<span class="{fieldLabel}">{$t("Best-before date")} <span class="font-normal text-ink-muted">{$t("(optional)")}</span></span>
					<Input variant="soft" bind:value={bestBefore} type="date" class={control} />
				</label>
				<label class="{field}">
					<span class="{fieldLabel}">{$t("Minimum quantity")} <span class="font-normal text-ink-muted">{$t("(optional)")}</span></span>
					<Input variant="soft" bind:value={minQuantity} type="text" inputmode="decimal" class={control} placeholder={$t('e.g. 1')} />
				</label>
				{#if !editingItem && canManageShared}
					<label class="{field}">
						<span class="{fieldLabel}">{$t("Visibility")}</span>
				<NativeSelect.Root variant="soft" bind:value={visibility} onchange={() => (visibilityChosen = true)}>
							<NativeSelect.Option value="private">{$t("Private to me")}</NativeSelect.Option>
							<NativeSelect.Option value="household">{$t("Shared with household")}</NativeSelect.Option>
						</NativeSelect.Root>
					</label>
				{/if}
			</form>
			<p class="mt-6 text-xs leading-5 text-ink-muted">{$t("Units stay explicit and are never converted automatically.")}</p>
			{#snippet footer()}
				<Button size="medium" variant="ghost" type="button" disabled={saving} onclick={closeEditor}>{$t(ACTION_LABELS.cancel)}</Button>
				<Button size="medium" variant="primary" type="submit" form="pantry-item-form" disabled={saving}>{$t(saving ? 'Saving…' : editingItem ? ACTION_LABELS.save : ACTION_LABELS.add)}</Button>
			{/snippet}
		</Modal>

		<Modal bind:open={suggestionOpen} title={$t('Add to shopping list')} description={suggestionItem && pantryMissingQuantity(suggestionItem.quantity, suggestionItem.min_quantity) ? `${$t('Missing amount')}: ${formatMeasurement(pantryMissingQuantity(suggestionItem.quantity, suggestionItem.min_quantity)!, suggestionItem.unit)} ${suggestionItem ? displayUnit(suggestionItem.unit) : ''}` : ''}>
			{#if loadingShoppingLists}
				<Skeleton variant="line" label={$t("Loading your shopping lists…")} />
			{:else if shoppingLists.length === 0}
				<EmptyState variant="compact" title={$t('No shopping lists allow you to add items.')} />
			{:else}
				<label class={field}>
					<span class={fieldLabel}>{$t('Shopping list')}</span>
					<NativeSelect.Root variant="soft" bind:value={shoppingListId}>
						{#each shoppingLists as list (list.id)}<NativeSelect.Option value={String(list.id)}>{list.name}</NativeSelect.Option>{/each}
					</NativeSelect.Root>
				</label>
			{/if}
			{#snippet footer()}
				<Button size="medium" variant="ghost" type="button" disabled={saving} onclick={() => (suggestionOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
				<Button size="medium" variant="primary" type="button" disabled={saving || loadingShoppingLists || !shoppingListId} onclick={() => void addMissingAmount()}>{$t('Add to shopping list')}</Button>
			{/snippet}
		</Modal>

		<section class="space-y-4" aria-labelledby="stock-list-title">
			<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
				<div>
					<p class="text-xs font-semibold text-ink-subtle">{$t("Inventory")}</p>
					<h2 id="stock-list-title" class="mt-1 text-xl font-semibold text-ink">{$t("Your stock")}</h2>
				</div>
				<div class="flex flex-wrap gap-2" role="group" aria-label={$t("Filter pantry items by best-before date")}>
					{#each expiryFilters as option}
						<Button variant="ghost" type="button" aria-pressed={filter === option.key} onclick={() => setFilter(option.key)} class="rounded-full border px-3 py-2 text-xs font-medium transition {filter === option.key ? 'border-positive/40 bg-positive/10 text-positive' : 'border-line bg-surface/[0.03] text-ink-muted hover:text-ink'}">{$t(option.label)}</Button>
					{/each}
				</div>
			</div>

			{#if loading}
				<Skeleton variant="list" label={$t("Loading pantry…")} />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadItems()} />
			{:else if items.length === 0}
				<EmptyState
				title={filter === 'all' ? 'Nothing in the pantry yet' : 'No items match this date filter'}
				description={filter === 'all' ? 'Add a food item to keep its quantity, location and best-before date in one place.' : 'Try another best-before filter to see more of your stock.'}
				>
					{#snippet actions()}
						{#if filter === 'all' && canAdd}<Button size="medium" variant="secondary" type="button" onclick={openNewItem}>{$t(ACTION_LABELS.create)}</Button>{/if}
					{/snippet}
				</EmptyState>
			{:else}
				<div class="grid gap-3 lg:grid-cols-2">
					{#each items as item (item.id)}
						<Card as="article" variant="surface" class="overflow-hidden ">
							<div use:swipeActions={{ delete: item.can_edit ? () => { itemToDelete = item; deleteOpen = true; } : undefined }} class="p-5">
								<div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-3">
									<div class="min-w-32 flex-1">
										<div class="flex flex-wrap items-center gap-2">
											<h3 class="truncate text-lg font-semibold text-ink">{item.name}</h3>
											<Badge class="px-2.5 py-1 text-[11px] font-medium {item.visibility === 'household' ? 'border-accent-ink/20 bg-accent/10 text-accent-ink' : 'border-line bg-surface/[0.04] text-ink-muted'} leading-[1.5] whitespace-normal">{$t(item.visibility === 'household' ? 'Household' : 'Private')}</Badge>
													{#if isPantryLowStock(item.quantity, item.min_quantity)}<Badge class="border-warning/25 bg-warning/10 px-2.5 py-1 text-[11px] font-medium leading-[1.5] text-warning">{$t('Low stock')}</Badge>{/if}
										</div>
										<p class="mt-2 text-2xl font-semibold tracking-tight text-positive">{formatMeasurement(item.quantity, item.unit)} <span class="text-base font-medium text-positive/70">{displayUnit(item.unit)}</span></p>
										<div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-ink-muted">
											{#if item.location}<span>{$t("Stored in")} {item.location}</span>{/if}
											<Badge class="px-2 py-1 {expiryTone(item.expiry_status)} font-normal leading-4 whitespace-normal">{expiryLabel(item.expiry_status, item.best_before_on)}</Badge>
										</div>
									</div>
									<div class="flex items-center gap-2 sm:justify-end">
										{#if item.can_edit}
										<Button variant="ghost" type="button" disabled={saving || Number(item.quantity) <= 0} aria-label={stepLabel(item, -1)} title={stepLabel(item, -1)} onclick={() => void quickAdjust(item, -1)} class="size-11 min-w-11 rounded-full border border-line-strong bg-page p-0 text-ink-secondary hover:border-accent-ink/40 hover:text-accent-ink disabled:opacity-40"><Minus aria-hidden="true" class="size-4" /></Button>
											<Button variant="ghost" type="button" disabled={saving} aria-label={stepLabel(item, 1)} title={stepLabel(item, 1)} onclick={() => void quickAdjust(item, 1)} class="size-11 min-w-11 rounded-full border border-line-strong bg-page p-0 text-ink-secondary hover:border-accent-ink/40 hover:text-accent-ink disabled:opacity-40"><Plus aria-hidden="true" class="size-4" /></Button>
										{/if}
										<DropdownMenu.Root>
											<DropdownMenu.Trigger class="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-line bg-page text-ink-secondary hover:bg-surface-subtle focus-visible:ring-2 focus-visible:ring-accent-ink/40 focus-visible:outline-none" aria-label={$t('Actions for {item}', { item: item.name })}>
												<Ellipsis aria-hidden="true" class="size-4" />
											</DropdownMenu.Trigger>
											<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
												{#if canViewShoppingLists && isPantryLowStock(item.quantity, item.min_quantity)}<DropdownMenu.Item onSelect={() => void openShoppingSuggestion(item)}>{$t('Add to shopping list')}</DropdownMenu.Item>{:else if canAddShoppingItems}<DropdownMenu.Item onSelect={() => void goto('/modules/shopping?new=item', { state: { pantryShoppingDraft: { name: item.name, ingredientId: item.ingredient_id ?? null, quantity: Number(item.quantity) > 0 ? item.quantity : '', unit: item.unit } } })}>{$t('Add to shopping list')}</DropdownMenu.Item>{/if}
												{#if item.can_edit}
													<DropdownMenu.Item onSelect={() => openAdjustment(item)}>{$t('Adjust stock')}</DropdownMenu.Item>
													<DropdownMenu.Item onSelect={() => openEdit(item)}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>
												{/if}
												<DropdownMenu.Item onSelect={() => void toggleHistory(item)}>{$t(historyItemId === item.id ? 'Hide history' : 'History')}</DropdownMenu.Item>
												{#if item.can_edit}<DropdownMenu.Separator /><DropdownMenu.Item variant="destructive" onSelect={() => { itemToDelete = item; deleteOpen = true; }}>{$t(ACTION_LABELS.delete)}</DropdownMenu.Item>{/if}
											</DropdownMenu.Content>
										</DropdownMenu.Root>
									</div>
								</div>
				{#if adjustmentItem?.id === item.id}
					<Modal bind:open={adjustmentOpen} title={$t('Adjust stock')} description={item.name}>
									<Card as="form" variant="inset" onsubmit={saveAdjustment} class="mt-5 grid gap-3  border-positive/15 bg-positive/[0.04] p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
						<label class="space-y-2 text-xs text-ink-secondary"><span>{$t("Change in")} {displayUnit(item.unit)} <span class="text-ink-subtle">{$t("(use minus to remove)")}</span></span><Input variant="soft" bind:value={adjustment} type="text" inputmode="decimal" required class="w-full rounded-xl border border-line bg-page px-3 py-2.5 text-sm text-ink outline-none focus:border-positive/50 max-sm:text-base" placeholder={$t("e.g. 0.5 or -1")} /></label>
										<label class="space-y-2 text-xs text-ink-secondary"><span>{$t("Note")} <span class="text-ink-subtle">{$t("(optional)")}</span></span><Input variant="soft" bind:value={adjustmentNote} maxlength={500} class="w-full rounded-xl border border-line bg-page px-3 py-2.5 text-sm text-ink outline-none focus:border-positive/50 max-sm:text-base" placeholder={$t("Used for dinner")} /></label>
						<div class="flex gap-2"><Button size="medium" variant="primary" disabled={saving} class="disabled:opacity-50">{$t(ACTION_LABELS.save)}</Button><Button size="medium" variant="ghost" type="button" onclick={() => { adjustmentItem = null; adjustmentOpen = false; }}>{$t(ACTION_LABELS.cancel)}</Button></div>
					</Card>
					</Modal>
								{/if}
								{#if historyItemId === item.id}
									<div class="mt-5 border-t border-line pt-4">
										<h4 class="text-sm font-semibold text-ink">{$t("Stock history")}</h4>
										{#if historyLoading}
											<Skeleton variant="list" label={$t("Loading movements…")} class="mt-3" />
										{:else if historyError}
											<ErrorState message={historyError} retry={() => void loadHistory(item.id)} class="mt-3" />
										{:else if history.length === 0}
											<EmptyState variant="compact" title={$t('No stock movements recorded.')} class="mt-3" />
										{:else}
											<ol class="mt-3 space-y-3">
												{#each history as movement (movement.id)}
													<li class="flex items-start justify-between gap-4 text-xs">
										<div><p class="font-medium text-ink-secondary">{$t(movement.type === 'initial' ? 'Initial stock' : 'Manual adjustment')} · {formatMeasurement(movement.quantity_delta, movement.unit)} {displayUnit(movement.unit)}</p>{#if movement.note}<p class="mt-1 text-ink-subtle">{movement.note}</p>{/if}<p class="mt-1 text-ink-subtle">{formatMeasurement(movement.quantity_before, movement.unit)} → {formatMeasurement(movement.quantity_after, movement.unit)} {displayUnit(movement.unit)}</p></div>
														<time class="shrink-0 text-right text-ink-subtle">{formatTimestamp(movement.created_at)}</time>
													</li>
												{/each}
											</ol>
										{/if}
									</div>
								{/if}
							</div>
						</Card>
					{/each}
				</div>
			{/if}
		</section>
	{/if}
</div>
{#if itemToDelete}<ConfirmModal bind:open={deleteOpen} title={$t('Delete pantry item?')} message={$t('Delete this pantry item and its stock history?')} confirmLabel={$t(ACTION_LABELS.delete)} busy={saving} onConfirm={() => void deleteItem(itemToDelete!)} />{/if}
