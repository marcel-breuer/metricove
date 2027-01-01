<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import RowActions from '#lib/ui/RowActions.svelte';
	import IngredientCombobox from '#lib/ui/IngredientCombobox.svelte';
	import ItemCategoryField from './ItemCategoryField.svelte';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { showUndo } from '#lib/undo';
	import { groupShoppingItems, shoppingGroupEdges, swipeActions } from '#lib/list-interactions';
	import Badge from '#lib/ui/Badge.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { t, uiLanguage, visibilityLabel } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import { OFFLINE_SYNCED_EVENT, isNetworkFailure, pendingChanges, queueChange, readSnapshot, saveSnapshot } from '#lib/offline';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import { canonicalizeDecimalInput, formatMeasurement, formatNumber, formatQuantityInput } from '#lib/number-format';
	import { formatDate as formatLocaleDate, numberLocale } from '#lib/i18n';
	import { tick, untrack } from 'svelte';
	import Ellipsis from '@lucide/svelte/icons/ellipsis';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import { groupedMeasurementUnitOptions, measurementPairError, unitLabel } from '#lib/measurement-units';
	import { recipeShoppingUnitOptions, scaleRecipeShoppingQuantity } from '#lib/recipe-shopping-quantity';
	import { parseShoppingQuickEntry } from './quick-entry';
	import { selectShoppingList } from './list-selection';
	import { defaultVisibility } from '#lib/visibility-default';
	import type {
		MealSuggestionPreview,
		MealSuggestionsResponse,
		ShoppingActivity,
		ShoppingItem,
		ShoppingList,
		ShoppingListsResponse
	} from '#lib/shopping';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'shopping'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const pantryAccess = $derived(shell.modules.find((module) => module.key === 'pantry'));
	const canAddToPantry = $derived(pantryAccess?.capabilities.create ?? false);
	const canManageShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const canCreateList = $derived(canCreate || canManageShared);
	const addItemRequested = $derived(page.url.searchParams.get('new') === 'item');
	const unitOptions = $derived(shell.measurementUnits);

	let lists = $state<ShoppingList[]>([]);
	let activeListId = $state<number | null>(null);
	let activeList = $state<ShoppingList | null>(null);
	let items = $state<ShoppingItem[]>([]);
	let activity = $state<ShoppingActivity[]>([]);
	let loading = $state(true);
	let listLoading = $state(false);
	let saving = $state(false);
	let loadError = $state('');
	let failedListId = $state<number | null>(null);
	let historyError = $state('');
	let suggestionLoadError = $state('');
	let error = $state('');
	let message = $state('');
	let listName = $state('');
	let visibility = $state<'private' | 'household'>('private');
	let visibilityChosen = $state(false);
	$effect(() => {
		if (listModalOpen && !visibilityChosen) visibility = defaultVisibility(canManageShared);
	});
	let quickName = $state('');
	let quickEntry = $state('');
	let quickIngredientId = $state<number | null>(null);
	let quickQuantity = $state('');
	let quickUnit = $state('');
	let quickCategory = $state('');
	let quickNameInput = $state<HTMLInputElement | null>(null);
	let quickPairSubmitted = $state(false);
	let filter = $state<'open' | 'checked'>('open');
	let shoppingMode = $state(false);
	let checkedExpanded = $state(false);
	let wakeLock: WakeLockSentinel | null = null;
	let sortMode = $state<'manual' | 'name'>('manual');
	let historyOpen = $state(false);
	let historyLoading = $state(false);
	let editingItemId = $state<number | null>(null);
	let itemToRemove = $state<ShoppingItem | null>(null);
	let removeModalOpen = $state(false);
	let listModalOpen = $state(false);
	let addItemModalOpen = $state(false);
	let mealSuggestionsOpen = $state(false);
	let renameModalOpen = $state(false);
	let editItemModalOpen = $state(false);
	let editName = $state('');
	let editIngredientId = $state<number | null>(null);
	let editQuantity = $state('');
	let editUnit = $state('');
	let editCategory = $state('');
	let editPairSubmitted = $state(false);
	const requestedWeekStart = page.url.searchParams.get('week_start');
	let suggestionWeekStart = $state(requestedWeekStart && /^\d{4}-\d{2}-\d{2}$/.test(requestedWeekStart) ? requestedWeekStart : mondayDate());
	let suggestionPreview = $state<MealSuggestionPreview | null>(null);
	let selectedSuggestionIds = $state<string[]>([]);
	let suggestionQuantities = $state<Record<string, string>>({});
	let suggestionLoading = $state(false);
	let suggestionImporting = $state(false);
	let pendingQuickAddItem = false;
	let pantryTransferItems = $state<ShoppingItem[]>([]);
	let pantryTransferOpen = $state(false);
	let pendingShoppingDraft = $state<App.PageState['pantryShoppingDraft']>();
	let pendingRecipeDraft = $state<App.PageState['recipeShoppingDraft']>();
	let recipeTargetServings = $state('');
	let recipeTargetUnits = $state<Record<number, string>>({});
	let recipeReviewOpen = $state(false);

	$effect(() => {
		if (!addItemRequested || !canCreateList || shell.loading || loading || listLoading) return;
		const draft = page.state.pantryShoppingDraft;
		const recipeDraft = page.state.recipeShoppingDraft;
		pendingShoppingDraft = draft;
		pendingRecipeDraft = recipeDraft;
		if (recipeDraft) {
			recipeTargetServings = recipeDraft.servings === null ? '' : String(recipeDraft.servings);
			recipeTargetUnits = Object.fromEntries(recipeDraft.items.map((item, index) => [index, item.unit]));
		}
		void goto(clearQuickCreateFromUrl(page.url), { replaceState: true, state: {} });
		if (recipeDraft && activeList?.can_add_items) {
			recipeReviewOpen = true;
		} else if (activeList?.can_add_items) {
			openAddItem(draft);
			pendingShoppingDraft = undefined;
		}
		else if (canCreateList) {
			pendingQuickAddItem = true;
			visibilityChosen = false;
			visibility = defaultVisibility(canManageShared);
			listModalOpen = true;
		}
	});

	$effect(() => {
		if (page.url.hash !== '#meal-suggestions-title' || !activeList?.can_add_items || listLoading) return;
		mealSuggestionsOpen = true;
		void goto(page.url.pathname + page.url.search, { replaceState: true });
	});

	$effect(() => {
		if (!listModalOpen && pendingQuickAddItem) pendingQuickAddItem = false;
	});

	const openItems = $derived(items.filter((item) => !item.is_checked));
	const checkedItems = $derived(items.filter((item) => item.is_checked));
	const groupEdges = $derived(shoppingGroupEdges(items));
	const visibleGroups = $derived.by(() => groupShoppingItems(
		filter === 'checked' ? checkedItems : openItems,
		shoppingMode || sortMode === 'name',
		$uiLanguage
	));
	const checkedGroups = $derived.by(() => groupShoppingItems(checkedItems, shoppingMode || sortMode === 'name', $uiLanguage));

	$effect(() => {
		if (!shoppingMode) {
			void wakeLock?.release().catch(() => undefined);
			wakeLock = null;
			return;
		}
		let disposed = false;
		const request = async () => {
			if (document.visibilityState !== 'visible' || !('wakeLock' in navigator)) return;
			try {
				wakeLock = await navigator.wakeLock.request('screen');
				if (disposed) { await wakeLock.release(); wakeLock = null; }
			} catch { /* Wake Lock is an optional browser capability. */ }
		};
		const onVisibility = () => { if (document.visibilityState === 'visible' && !wakeLock) void request(); };
		document.addEventListener('visibilitychange', onVisibility);
		void request();
		return () => {
			disposed = true;
			document.removeEventListener('visibilitychange', onVisibility);
			void wakeLock?.release().catch(() => undefined);
			wakeLock = null;
		};
	});
	const quickPairError = $derived(quickPairSubmitted ? measurementPairError(quickQuantity, quickUnit) : null);
	const editPairError = $derived(editPairSubmitted ? measurementPairError(editQuantity, editUnit) : null);
	const recipeSourceServingsAvailable = $derived((pendingRecipeDraft?.servings ?? 0) >= 1);
	const validRecipeTargetServings = $derived(/^[1-9]\d*$/.test(recipeTargetServings) && Number(recipeTargetServings) <= 1000);
	const recipeShoppingPreview = $derived.by(() => {
		const draft = pendingRecipeDraft;
		return draft?.items.map((item, index) => scaleRecipeShoppingQuantity(
			item.quantity,
			item.unit,
			recipeTargetUnits[index] ?? item.unit,
			draft.servings,
			Number(recipeTargetServings)
		)) ?? [];
	});
	const selectedSuggestionCount = $derived(selectedSuggestionIds.length);
	const suggestionCount = $derived(suggestionPreview?.suggestions.length ?? 0);
	const allSuggestionsSelected = $derived(suggestionCount > 0 && selectedSuggestionCount === suggestionCount);
	const someSuggestionsSelected = $derived(selectedSuggestionCount > 0 && !allSuggestionsSelected);

	$effect(() => {
		// untrack: loadLists reads activeListId, which it also sets, so tracking it would load everything twice.
		if (!shell.loading && canView) void untrack(() => loadLists());
		else if (!shell.loading) loading = false;
	});

	$effect(() => {
		const reload = () => void refresh();
		window.addEventListener(OFFLINE_SYNCED_EVENT, reload);
		return () => window.removeEventListener(OFFLINE_SYNCED_EVENT, reload);
	});

	/** Shows the last lists this device saw, with changes still waiting to sync applied on top. */
	async function showSavedList(id: number): Promise<boolean> {
		if (!shell.currentUser) return false;
		const saved = await readSnapshot<{ list: ShoppingList | null; items: ShoppingItem[] }>(shell.currentUser.id, `shopping:list:${id}`);
		if (!saved) return false;
		const queued = new Map((await pendingChanges(shell.currentUser.id))
			.filter((change) => change.kind === 'shopping-check')
			.map((change) => [change.entityId, change.body.checked === true]));
		activeList = saved.list;
		items = saved.items.map((item) => queued.has(item.id) ? { ...item, is_checked: queued.get(item.id) === true } : item);
		activeListId = id;
		message = 'Offline: showing saved data. Changes sync when you are back online.';
		return true;
	}

	async function showSavedLists(preferredId: number | null): Promise<boolean> {
		if (!shell.currentUser) return false;
		const saved = await readSnapshot<ShoppingList[]>(shell.currentUser.id, 'shopping:lists');
		if (!saved) return false;
		lists = saved;
		const requestedId = Number(page.url.searchParams.get('list'));
		const next = selectShoppingList(lists, requestedId > 0 ? requestedId : null, preferredId);
		activeListId = next?.id ?? null;
		return next ? showSavedList(next.id) : true;
	}

	async function api<T>(path: string, method = 'GET', body?: object): Promise<T> {
		const headers: Record<string, string> = { Accept: 'application/json' };
		if (method !== 'GET') {
			const token = csrfToken();
			if (!token) throw new Error('Reload this page and try again.');
			headers['X-XSRF-TOKEN'] = token;
			headers['Content-Type'] = 'application/json';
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
		if (!response.ok) throw new Error(firstError(result) || result.message || 'Shopping could not complete that request.');
		return result as T;
	}

	async function loadLists(preferredId: number | null = activeListId): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const result = await api<ShoppingListsResponse>('/api/shopping/lists');
			lists = result.lists ?? [];
			if (shell.currentUser) await saveSnapshot(shell.currentUser.id, 'shopping:lists', lists);
			const previousId = activeListId;
			const requestedId = Number(page.url.searchParams.get('list'));
			const next = selectShoppingList(lists, requestedId > 0 ? requestedId : null, preferredId);
			activeListId = next?.id ?? null;
			if (next?.id !== previousId) {
				historyOpen = false;
				activity = [];
				suggestionPreview = null;
				selectedSuggestionIds = [];
				suggestionQuantities = {};
			}
			if (next) await loadList(next.id);
			else {
				activeList = null;
				items = [];
				activity = [];
			}
		} catch (cause) {
			if (!(isNetworkFailure(cause) && await showSavedLists(preferredId))) loadError = 'Shopping lists could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function loadList(id: number): Promise<void> {
		listLoading = true;
		failedListId = null;
		try {
			const result = await api<ShoppingListsResponse>('/api/shopping/lists/' + id);
			activeList = result.list ?? null;
			items = result.items ?? [];
			activeListId = id;
			if (shell.currentUser) await saveSnapshot(shell.currentUser.id, `shopping:list:${id}`, { list: activeList, items });
			editingItemId = null;
		} catch (cause) {
			if (!(isNetworkFailure(cause) && await showSavedList(id))) failedListId = id;
		} finally {
			listLoading = false;
		}
	}

	async function refresh(): Promise<void> {
		const reloadActivity = historyOpen;
		activity = [];
		await loadLists(activeListId);
		if (reloadActivity && activeList) await loadActivity();
	}

	async function createList(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		error = '';
		message = '';
		saving = true;
		try {
			const result = await api<ShoppingListsResponse>('/api/shopping/lists', 'POST', {
				name: listName,
				visibility: canManageShared ? visibility : 'private'
			});
			listName = '';
			visibility = defaultVisibility(canManageShared);
			visibilityChosen = false;
			message = 'Shopping list created.';
			const addItemAfterCreate = pendingQuickAddItem;
			pendingQuickAddItem = false;
			listModalOpen = false;
			await loadLists(result.list?.id ?? null);
			if (addItemAfterCreate && activeList?.can_add_items && pendingRecipeDraft) {
				recipeReviewOpen = true;
			} else if (addItemAfterCreate && activeList?.can_add_items) {
				openAddItem(pendingShoppingDraft);
				pendingShoppingDraft = undefined;
			}
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The shopping list could not be created.';
		} finally {
			saving = false;
		}
	}

	async function addQuickItem(event: SubmitEvent): Promise<void> {
		const parsed = parseShoppingQuickEntry(quickEntry, $uiLanguage);
		if (!parsed) {
			event.preventDefault();
			return;
		}
		quickName = parsed.name;
		quickIngredientId = null;
		quickQuantity = parsed.quantity;
		quickUnit = parsed.unit;
		quickCategory = '';
		quickPairSubmitted = false;
		if (await addItem(event, false)) quickEntry = '';
	}

	async function addItem(event: SubmitEvent, focusAfterSave = true): Promise<boolean> {
		event.preventDefault();
		if (!activeListId) return false;
		quickPairSubmitted = true;
		if (measurementPairError(quickQuantity, quickUnit)) return false;
		error = '';
		message = '';
		saving = true;
		try {
			await api<ShoppingListsResponse>('/api/shopping/lists/' + activeListId + '/items', 'POST', {
				name: quickName,
				ingredient_id: quickIngredientId,
				quantity: quickQuantity.trim() ? canonicalizeDecimalInput(quickQuantity, $numberLocale) : null,
				unit: quickUnit.trim() || null,
				category: quickCategory.trim() || null
			});
			quickName = '';
			quickIngredientId = null;
			quickQuantity = '';
			quickUnit = '';
			quickCategory = '';
			quickPairSubmitted = false;
			message = 'Item added to the list.';
			await refresh();
			if (focusAfterSave) {
				await tick();
				quickNameInput?.focus();
			}
			return true;
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The item could not be added.';
			return false;
		} finally {
			saving = false;
		}
	}

	async function previewMealSuggestions(event?: SubmitEvent): Promise<void> {
		event?.preventDefault();
		if (!activeListId) return;
		suggestionLoadError = '';
		message = '';
		suggestionLoading = true;
		suggestionPreview = null;
		selectedSuggestionIds = [];
		suggestionQuantities = {};
		try {
			const result = await api<MealSuggestionsResponse>(
				'/api/shopping/lists/' + activeListId + '/meal-suggestions',
				'POST',
				{ week_start: suggestionWeekStart }
			);
			suggestionPreview = result.preview ?? null;
			selectedSuggestionIds = [];
			suggestionQuantities = Object.fromEntries(
				(suggestionPreview?.suggestions ?? []).map((suggestion) => [
					suggestion.id,
					formatQuantityInput(suggestion.quantity, $numberLocale)
				])
			);
		} catch {
			suggestionLoadError = 'Meal suggestions could not be prepared.';
		} finally {
			suggestionLoading = false;
		}
	}

	async function importMealSuggestions(): Promise<void> {
		if (!activeListId || !suggestionPreview || selectedSuggestionIds.length === 0) return;
		error = '';
		message = '';
		suggestionImporting = true;
		try {
			const quantities = Object.fromEntries(
				selectedSuggestionIds.map((id) => [
					id,
					canonicalizeDecimalInput(suggestionQuantities[id] ?? '', $numberLocale)
				])
			);
			const result = await api<MealSuggestionsResponse>(
				'/api/shopping/lists/' + activeListId + '/meal-suggestions/import',
				'POST',
				{
					week_start: suggestionPreview.week_start,
					expected_list_version: suggestionPreview.list_version,
					preview_expires_at: suggestionPreview.preview_expires_at,
					preview_token: suggestionPreview.preview_token,
					confirmed: true,
					suggestion_ids: selectedSuggestionIds,
					quantities
				}
			);
			const added = result.items?.length ?? 0;
			suggestionPreview = null;
			selectedSuggestionIds = [];
			suggestionQuantities = {};
			message = `${formatNumber(added)} meal suggestion${added === 1 ? '' : 's'} added to the list.`;
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'Meal suggestions could not be added.';
			if (error.toLowerCase().includes('changed') || error.toLowerCase().includes('expired')) {
				suggestionPreview = null;
				selectedSuggestionIds = [];
				suggestionQuantities = {};
			}
		} finally {
			suggestionImporting = false;
		}
	}

	async function setChecked(item: ShoppingItem, checked: boolean): Promise<void> {
		error = '';
		message = '';
		try {
			const result = await api<ShoppingListsResponse>('/api/shopping/items/' + item.id + '/checked', 'PATCH', {
				expected_version: item.version,
				checked
			});
			message = '';
			await refresh();
			if (checked && result.item) {
				const checkedVersion = result.item.version;
				showUndo({
					message: 'Item checked off.',
					undo: async () => {
						await api<ShoppingListsResponse>('/api/shopping/items/' + item.id + '/checked', 'PATCH', {
							expected_version: checkedVersion,
							checked: false
						});
						await refresh();
					}
				});
			}
		} catch (cause) {
			if (isNetworkFailure(cause) && shell.currentUser && activeListId !== null) {
				await queueChange({
					accountId: shell.currentUser.id,
					kind: 'shopping-check',
					entityId: item.id,
					parentId: activeListId,
					label: item.name,
					path: '/api/shopping/items/' + item.id + '/checked',
					method: 'PATCH',
					body: { expected_version: item.version, checked }
				});
				items = items.map((row) => row.id === item.id ? { ...row, is_checked: checked } : row);
				message = 'Saved on this device. It syncs when you are back online.';
			} else error = cause instanceof Error ? cause.message : 'The item status could not be changed.';
		}
	}

	function askToAddToPantry(itemsToTransfer: ShoppingItem[]): void {
		pantryTransferItems = itemsToTransfer.filter((item) => item.is_checked && !item.pantry_received);
		if (pantryTransferItems.length) pantryTransferOpen = true;
	}

	async function addCheckedItemsToPantry(): Promise<void> {
		if (!canAddToPantry || !pantryTransferItems.length) return;
		error = '';
		message = '';
		try {
			for (const item of pantryTransferItems) {
				await api<ShoppingListsResponse>(`/api/shopping/items/${item.id}/pantry-receipt`, 'POST', { expected_version: item.version });
			}
			message = pantryTransferItems.length === 1 ? 'Item added to your private pantry.' : 'Checked items added to your private pantry.';
			pantryTransferOpen = false;
			pantryTransferItems = [];
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The items could not be added to your pantry.';
		}
	}

	async function addRecipeItemsToShopping(): Promise<void> {
		if (!canCreate || !activeListId || !pendingRecipeDraft || !activeList?.can_add_items) return;
		if (!recipeSourceServingsAvailable || !validRecipeTargetServings || recipeShoppingPreview.some((item) => item.quantity && !item.supported)) return;
		error = '';
		message = '';
		saving = true;
		try {
			for (const [index, item] of pendingRecipeDraft.items.entries()) {
				const converted = recipeShoppingPreview[index];
				await api('/api/shopping/lists/' + activeListId + '/items', 'POST', {
					name: item.name,
					ingredient_id: item.ingredientId,
					quantity: converted.quantity || null,
					unit: converted.quantity ? converted.unit : null
				});
			}
			message = 'Ingredients added to the shopping list.';
			recipeReviewOpen = false;
			pendingRecipeDraft = undefined;
			recipeTargetServings = '';
			recipeTargetUnits = {};
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The ingredients could not be added to the shopping list.';
		} finally {
			saving = false;
		}
	}

	function startEdit(item: ShoppingItem): void {
		editItemModalOpen = true;
		editingItemId = item.id;
		editName = item.name;
		editIngredientId = item.ingredient_id ?? null;
		editQuantity = formatQuantityInput(item.quantity, $numberLocale);
		editUnit = item.unit ?? '';
		editCategory = item.category ?? '';
		editPairSubmitted = false;
		error = '';
	}

	async function saveItem(event: SubmitEvent, item: ShoppingItem): Promise<void> {
		event.preventDefault();
		editPairSubmitted = true;
		if (measurementPairError(editQuantity, editUnit)) return;
		error = '';
		message = '';
		saving = true;
		try {
			await api<ShoppingListsResponse>('/api/shopping/items/' + item.id, 'PATCH', {
				expected_version: item.version,
				name: editName,
				ingredient_id: editIngredientId,
				quantity: editQuantity.trim() ? canonicalizeDecimalInput(editQuantity, $numberLocale) : null,
				unit: editUnit.trim() || null,
				category: editCategory.trim() || null
			});
			editingItemId = null;
			editItemModalOpen = false;
			message = 'Shopping item updated.';
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The item could not be updated.';
		} finally {
			saving = false;
		}
	}

	async function moveItem(item: ShoppingItem, direction: 'up' | 'down'): Promise<void> {
		error = '';
		try {
			await api<ShoppingListsResponse>('/api/shopping/items/' + item.id + '/move', 'POST', {
				expected_version: item.version,
				direction
			});
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The item order could not be changed.';
		}
	}

	async function removeItem(item: ShoppingItem): Promise<void> {
		error = '';
		message = '';
		try {
			const path = '/api/shopping/items/' + item.id;
			const { deleted_version } = await api<ShoppingListsResponse>(path, 'DELETE');
			itemToRemove = null;
			removeModalOpen = false;
			if (deleted_version !== undefined) {
				showUndo({
					message: 'Shopping item removed.',
					undo: async () => {
						await api<ShoppingListsResponse>(path + '/restore', 'POST', { expected_version: deleted_version });
						await refresh();
					}
				});
			}
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The item could not be removed.';
		}
	}

	async function renameList(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!activeList) return;
		error = '';
		message = '';
		try {
			await api<ShoppingListsResponse>('/api/shopping/lists/' + activeList.id, 'PATCH', {
				expected_version: activeList.version,
				name: activeList.name
			});
			message = 'Shopping list renamed.';
			renameModalOpen = false;
			await refresh();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The list name could not be changed.';
		}
	}

	async function loadActivity(): Promise<void> {
		if (!activeList) return;
		historyLoading = true;
		historyError = '';
		try {
			const result = await api<ShoppingListsResponse>('/api/shopping/lists/' + activeList.id + '/history');
			activity = result.events ?? [];
		} catch {
			historyError = 'List history could not be loaded.';
		} finally {
			historyLoading = false;
		}
	}

	async function toggleHistory(): Promise<void> {
		historyOpen = !historyOpen;
		if (!historyOpen || !activeList || activity.length > 0) return;
		await loadActivity();
	}

	function chooseList(id: number): void {
		historyOpen = false;
		activity = [];
		message = '';
		mealSuggestionsOpen = false;
		invalidateMealPreview();
		void loadList(id);
	}

	function openAddItem(draft?: App.PageState['pantryShoppingDraft']): void {
		quickName = draft?.name ?? '';
		quickIngredientId = draft?.ingredientId ?? null;
		quickQuantity = formatQuantityInput(draft?.quantity, $numberLocale);
		quickUnit = draft?.unit ?? '';
		quickCategory = '';
		quickPairSubmitted = false;
		addItemModalOpen = true;
	}

	function openQuickDetails(): void {
		const parsed = parseShoppingQuickEntry(quickEntry, $uiLanguage);
		openAddItem(parsed ? { name: parsed.name, ingredientId: null, quantity: parsed.quantity, unit: parsed.unit } : undefined);
	}

	function toggleSuggestionSelection(checked: boolean | 'indeterminate'): void {
		if (!suggestionPreview) return;
		const ids = suggestionPreview.suggestions.map((suggestion) => suggestion.id);
		selectedSuggestionIds = checked === true ? ids : [];
	}

	function setSuggestionSelected(id: string, checked: boolean | 'indeterminate'): void {
		selectedSuggestionIds = checked === true
			? [...new Set([...selectedSuggestionIds, id])]
			: selectedSuggestionIds.filter((selectedId) => selectedId !== id);
	}

	function eventLabel(entry: ShoppingActivity): string {
		const subject = String(entry.after?.name ?? entry.before?.name ?? 'List');
		const actor = entry.actor ? entry.actor + ' ' : '';
		const action: Record<string, string> = {
			list_created: 'created the list',
			list_renamed: 'renamed the list',
			item_added: 'added ' + subject,
			item_updated: 'updated ' + subject,
			item_checked: 'checked off ' + subject,
			item_unchecked: 'restored ' + subject,
			item_deleted: 'removed ' + subject,
			item_restored: $t('restored deleted item {item}', { item: subject }),
			item_reordered: 'reordered ' + subject
		};
		return actor + (action[entry.type] ?? 'changed the list');
	}

	function formatDate(value: string | null): string {
		if (!value) return $t('Just now');
		return formatLocaleDate(value, { dateStyle: 'medium', timeStyle: 'short' });
	}

	function displayUnit(unit: string): string { return unitLabel(unit, $uiLanguage); }

	function mondayDate(): string {
		const date = new Date();
		const monday = new Date(date.getFullYear(), date.getMonth(), date.getDate());
		monday.setDate(monday.getDate() - ((monday.getDay() + 6) % 7));
		return `${monday.getFullYear()}-${String(monday.getMonth() + 1).padStart(2, '0')}-${String(monday.getDate()).padStart(2, '0')}`;
	}

	function invalidateMealPreview(): void {
		suggestionPreview = null;
		selectedSuggestionIds = [];
		suggestionQuantities = {};
	}
</script>

<svelte:head>
	<title>{$t("Shopping")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Keep shared shopping lists organized, current and easy to restore.")} />
</svelte:head>

{#snippet shoppingItemRow(item: ShoppingItem)}
	<li use:swipeActions={{ complete: item.can_edit ? () => void setChecked(item, !item.is_checked) : undefined, delete: item.can_edit ? () => { itemToRemove = item; removeModalOpen = true; } : undefined }} class="flex min-h-16 min-w-0 flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 sm:gap-x-4 sm:px-5">
		<Checkbox checked={item.is_checked} disabled={!item.can_edit} aria-label={$t(item.is_checked ? 'Restore {item} to the list' : 'Check off {item}', { item: item.name })} onCheckedChange={(checked) => void setChecked(item, checked === true)} class="size-11 shrink-0 rounded-full border-line-strong bg-page text-accent-ink focus:ring-2 focus:ring-accent-ink/40 disabled:opacity-50" />
		<div class="min-w-0 flex-1 basis-24">
			<p class="break-words {shoppingMode ? 'text-lg' : 'text-base'} font-medium leading-6 {item.is_checked ? 'text-ink-subtle line-through' : 'text-ink'}">{item.name}</p>
			{#if item.is_checked && item.checked_at}<p class="mt-1 text-xs text-ink-subtle">{$t('Checked')} · {formatDate(item.checked_at)}</p>{/if}
			{#if item.pantry_received}<p class="mt-1 text-xs text-ink-subtle">{$t('Added to your private pantry')}</p>{/if}
		</div>
		<span class="ml-auto shrink-0 sm:min-w-16 text-right text-sm font-medium tabular-nums text-ink-secondary">
			{#if item.quantity}{formatMeasurement(item.quantity, item.unit)} {displayUnit(item.unit ?? '')}{:else}<span class="text-xs font-normal text-ink-subtle">{$t('Quantity not set')}</span>{/if}
		</span>
		{#if item.can_edit}
			<DropdownMenu.Root>
				<DropdownMenu.Trigger class="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted hover:bg-surface-subtle hover:text-ink focus-visible:ring-2 focus-visible:ring-accent-ink/40 focus-visible:outline-none sm:hidden" aria-label={$t('Actions for {item}', { item: item.name })}><Ellipsis aria-hidden="true" class="size-5" /></DropdownMenu.Trigger>
				<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
					{#if item.is_checked}
						<DropdownMenu.Item onSelect={() => void setChecked(item, false)}>{$t('Put back')}</DropdownMenu.Item>
						{#if canAddToPantry && !item.pantry_received}<DropdownMenu.Item onSelect={() => askToAddToPantry([item])}>{$t('Add to pantry')}</DropdownMenu.Item>{/if}
					{:else}
						<DropdownMenu.Item disabled={shoppingMode || sortMode !== 'manual' || groupEdges.first.has(item.id)} onSelect={() => void moveItem(item, 'up')}>{$t('Move up')}</DropdownMenu.Item>
						<DropdownMenu.Item disabled={shoppingMode || sortMode !== 'manual' || groupEdges.last.has(item.id)} onSelect={() => void moveItem(item, 'down')}>{$t('Move down')}</DropdownMenu.Item>
					{/if}
					<DropdownMenu.Item onSelect={() => startEdit(item)}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>
					<DropdownMenu.Separator />
					<DropdownMenu.Item variant="destructive" onSelect={() => { itemToRemove = item; removeModalOpen = true; }}>{$t(ACTION_LABELS.remove)}</DropdownMenu.Item>
				</DropdownMenu.Content>
			</DropdownMenu.Root>
			<div class="hidden items-center gap-1 sm:flex sm:justify-end">
				{#if item.is_checked}
					<Button variant="ghost" type="button" onclick={() => void setChecked(item, false)} class="min-h-10 rounded-lg border border-accent-ink/30 px-3 text-xs font-medium text-accent-ink hover:bg-accent/10">{$t('Put back')}</Button>
					{#if canAddToPantry && !item.pantry_received}<Button size="small" variant="secondary" type="button" onclick={() => askToAddToPantry([item])} class="min-h-10">{$t('Add to pantry')}</Button>{/if}
				{:else}
					<Button size="small" variant="secondary" type="button" disabled={shoppingMode || sortMode !== 'manual' || groupEdges.first.has(item.id)} onclick={() => void moveItem(item, 'up')} aria-label={$t('Move {item} up', { item: item.name })} class="min-h-10 w-10 disabled:opacity-30">↑</Button>
					<Button size="small" variant="secondary" type="button" disabled={shoppingMode || sortMode !== 'manual' || groupEdges.last.has(item.id)} onclick={() => void moveItem(item, 'down')} aria-label={$t('Move {item} down', { item: item.name })} class="min-h-10 w-10 disabled:opacity-30">↓</Button>
				{/if}
				<RowActions onEdit={() => startEdit(item)} onRemove={() => { itemToRemove = item; removeModalOpen = true; }} />
			</div>
		{/if}
	</li>
	{#if editingItemId === item.id}
		<li>
			<Modal bind:open={editItemModalOpen} title={$t('Edit shopping item')} description={item.name}>
				<form onsubmit={(event) => saveItem(event, item)} class="grid gap-3 sm:grid-cols-2">
					<label class="text-xs font-medium text-ink-muted">{$t('Item name')}
						<IngredientCombobox bind:value={editName} bind:ingredientId={editIngredientId} label={$t('Item name')} maxlength={180} required class="mt-1" />
					</label>
					<label class="text-xs font-medium text-ink-muted">{$t('Quantity')}
						<Input variant="soft" bind:value={editQuantity} type="text" inputmode="decimal" maxlength={15} aria-invalid={editPairError === 'quantity'} aria-describedby={editPairError === 'quantity' ? 'shopping-edit-quantity-error' : undefined} class="mt-1 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink max-sm:text-base" />
						{#if editPairError === 'quantity'}<span id="shopping-edit-quantity-error" class="mt-1 block text-xs text-danger">{$t('Enter both a quantity and its unit, or leave both empty.')}</span>{/if}
					</label>
					<label class="text-xs font-medium text-ink-muted">{$t('Unit')}
						<NativeSelect.Root variant="soft" bind:value={editUnit} aria-invalid={editPairError === 'unit'} aria-describedby={editPairError === 'unit' ? 'shopping-edit-unit-error' : undefined} class="mt-1">
							<NativeSelect.Option value="">{$t('No unit')}</NativeSelect.Option>
							{@const unitGroups = groupedMeasurementUnitOptions(editUnit, unitOptions, $uiLanguage)}
							{#each unitGroups.common as option (option)}<NativeSelect.Option value={option}>{unitLabel(option, $uiLanguage)}</NativeSelect.Option>{/each}
							{#if unitGroups.other.length > 0}<NativeSelect.OptGroup label={$t('Other units')}>{#each unitGroups.other as option (option)}<NativeSelect.Option value={option}>{unitLabel(option, $uiLanguage)}</NativeSelect.Option>{/each}</NativeSelect.OptGroup>{/if}
						</NativeSelect.Root>
						{#if editPairError === 'unit'}<span id="shopping-edit-unit-error" class="mt-1 block text-xs text-danger">{$t('Enter both a quantity and its unit, or leave both empty.')}</span>{/if}
					</label>
					<ItemCategoryField bind:value={editCategory} categories={activeList?.categories ?? []} label={$t('Shopping category (optional)')} />
					<Button size="medium" variant="primary" type="submit" disabled={saving} class="self-end">{$t(ACTION_LABELS.save)}</Button>
					<Button size="medium" variant="ghost" type="button" onclick={() => { editingItemId = null; editItemModalOpen = false; }} class="self-end">{$t(ACTION_LABELS.cancel)}</Button>
				</form>
			</Modal>
		</li>
	{/if}
{/snippet}

<div class="mx-auto max-w-7xl space-y-6">
	{#if !activeList}
		<PageHeading area="Kitchen" title="Shopping" description="Add what you need, check it off at the store and put it back if plans change. Shopping works on its own.">
			{#snippet actions()}
				{#if canCreateList}
					<Button size="medium" variant="primary" type="button" onclick={() => (listModalOpen = true)}>{$t('Create a list')}</Button>
				{/if}
			{/snippet}
		</PageHeading>
	{/if}

	{#if message}<Notice tone="success" message={message} />{/if}
	{#if error}<Notice tone="error" message={error} />{/if}

	{#if shell.loading || loading}
		<Skeleton variant="list" label={$t("Loading your shopping lists…")} />
	{:else if loadError}
		<ErrorState message={loadError} retry={() => void loadLists()} />
	{:else if !canView}
		<Card as="section" variant="warning" class="p-6 sm:p-8">
			<p class="text-sm font-medium text-warning">{$t("Read-only permission for Shopping is required.")}</p>
			<h2 class="mt-2 text-xl font-semibold text-ink">{$t("Your lists stay private to the right members.")}</h2>
			<p class="mt-3 text-sm leading-6 text-ink-muted">{$t("Ask a household administrator to enable Shopping and give your account read-only permission.")}</p>
		</Card>
	{:else}
		{#if lists.length === 0}
			<EmptyState
				title={$t('Your lists')}
				description={canCreateList ? 'No lists yet. Create one to start collecting what you need.' : 'Ask a household administrator to create a shared list or give you permission to create one.'}
			/>
		{:else}
		<div class="space-y-4">
			<div class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
				<label for="shopping-list-switcher" class="sr-only">{$t('Shopping lists')}</label>
				<NativeSelect.Root id="shopping-list-switcher" variant="soft" value={activeListId === null ? '' : String(activeListId)} onchange={(event) => { const id = Number(event.currentTarget.value); if (id > 0) chooseList(id); }} class="w-full sm:hidden [&>select]:min-h-11">
					{#each lists as list (list.id)}<NativeSelect.Option value={String(list.id)}>{list.name} · {formatNumber(list.open_item_count)} {$t('to buy')}</NativeSelect.Option>{/each}
				</NativeSelect.Root>
				<nav class="hidden min-w-0 flex-wrap items-center gap-2 sm:flex" aria-label={$t('Shopping lists')}>
					{#each lists as list (list.id)}
						<Button variant="ghost" type="button" onclick={() => chooseList(list.id)} aria-current={activeListId === list.id ? 'page' : undefined} class="min-h-10 max-w-full rounded-full border px-3 text-sm {activeListId === list.id ? 'border-accent-ink/30 bg-accent/10 text-ink' : 'border-line bg-surface/[0.03] text-ink hover:bg-surface-subtle'}">
							<span class="max-w-40 truncate">{list.name}</span>
							<span class="shrink-0 text-xs tabular-nums text-ink-muted">{formatNumber(list.open_item_count)}</span>
						</Button>
					{/each}
				</nav>
				{#if lists.length >= 80}<span class="shrink-0 text-xs tabular-nums text-ink-subtle">{$t('{count} of 100', { count: lists.length })}</span>{/if}
			</div>
			{#if activeList}
				<header class="flex min-w-0 flex-wrap items-center justify-between gap-2">
					<div class="flex min-w-0 flex-wrap items-center gap-2">
						<h1 class="w-full text-sm font-semibold text-ink">{$t('Shopping')}</h1>
						<h2 class="page-title min-w-0">{activeList.name}</h2>
						<Badge>{formatNumber(openItems.length)} {$t('to buy')}</Badge>
						<Badge tone={activeList.visibility === 'household' ? 'accent' : 'neutral'}>{$t(visibilityLabel(activeList.visibility))}</Badge>
					</div>
					{#if canCreateList}
						<Button size="medium" variant="secondary" type="button" onclick={() => (listModalOpen = true)}>{$t('Create a list')}</Button>
					{/if}
				</header>
			{/if}

			{#if listLoading}
				<Skeleton variant="list" label={$t('Loading items…')} />
			{:else if failedListId !== null}
				<ErrorState message={$t('This shopping list could not be loaded.')} retry={() => { if (failedListId !== null) void loadList(failedListId); }} />
			{:else if !activeList}
				<EmptyState title={$t('Select a list to view its items.')} />
			{:else}
				<section class="min-w-0 space-y-4">
					{#if activeList.can_add_items}
						<form onsubmit={addQuickItem} class="flex min-w-0 items-center gap-2" aria-label={$t('Quick add')}>
							<label for="shopping-quick-entry" class="sr-only">{$t('Quick add item')}</label>
							<Input id="shopping-quick-entry" variant="soft" bind:value={quickEntry} type="text" autocomplete="off" placeholder={$t('Milk, 2 l')} aria-invalid={quickPairError !== null} aria-describedby={quickPairError ? 'shopping-quick-entry-error' : undefined} class="min-h-12 min-w-0 flex-1 rounded-xl border border-line-strong bg-page px-4 text-base text-ink placeholder:text-ink-subtle" />
							<Button size="medium" variant="primary" type="submit" disabled={saving} class="min-h-12 shrink-0 px-4">{$t(saving ? 'Adding…' : ACTION_LABELS.add)}</Button>
						</form>
						{#if quickPairError}<p id="shopping-quick-entry-error" role="alert" class="text-xs text-danger">{$t('Enter both a quantity and its unit, or leave both empty.')}</p>{/if}
						<div class="flex flex-wrap items-center gap-x-4 gap-y-1">
							<Button size="small" variant="ghost" type="button" onclick={openQuickDetails} class="min-h-10 px-0 text-xs font-medium text-ink-muted hover:text-ink">{$t('Add with details')}</Button>
							<Button size="small" variant="ghost" type="button" onclick={() => (mealSuggestionsOpen = true)} class="min-h-10 px-0 text-xs font-medium text-ink-muted hover:text-accent-ink">{$t('Take over planned ingredients')}</Button>
						</div>
						<Modal bind:open={addItemModalOpen} title={$t('Add item · {list}', { list: activeList.name })}>
						<form onsubmit={addItem} class="grid gap-3 sm:grid-cols-2 sm:items-end">
							<label class="min-w-0 text-xs font-medium text-ink-muted">{$t("Item")}
								<IngredientCombobox bind:inputRef={quickNameInput} bind:value={quickName} bind:ingredientId={quickIngredientId} label={$t('Item')} maxlength={180} required placeholder={$t("Apples, olive oil…")} class="mt-1.5" />
							</label>
							<label class="text-xs font-medium text-ink-muted">{$t("Quantity")}
								<Input variant="soft" bind:value={quickQuantity} type="text" inputmode="decimal" maxlength={15} placeholder={$t('e.g. 2')} aria-invalid={quickPairError === 'quantity'} aria-describedby={quickPairError === 'quantity' ? 'shopping-quick-quantity-error' : undefined} class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink placeholder:text-ink-subtle focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
								{#if quickPairError === 'quantity'}<span id="shopping-quick-quantity-error" class="mt-1 block text-xs text-danger">{$t('Enter both a quantity and its unit, or leave both empty.')}</span>{/if}
							</label>
							<label class="text-xs font-medium text-ink-muted">{$t("Unit")}
								<NativeSelect.Root variant="soft" bind:value={quickUnit} aria-invalid={quickPairError === 'unit'} aria-describedby={quickPairError === 'unit' ? 'shopping-quick-unit-error' : undefined} class="mt-1.5 w-full">
									<NativeSelect.Option value="">{$t('No unit')}</NativeSelect.Option>
									{@const unitGroups = groupedMeasurementUnitOptions(quickUnit, unitOptions, $uiLanguage)}
									{#each unitGroups.common as option (option)}<NativeSelect.Option value={option}>{unitLabel(option, $uiLanguage)}</NativeSelect.Option>{/each}
									{#if unitGroups.other.length > 0}<NativeSelect.OptGroup label={$t('Other units')}>{#each unitGroups.other as option (option)}<NativeSelect.Option value={option}>{unitLabel(option, $uiLanguage)}</NativeSelect.Option>{/each}</NativeSelect.OptGroup>{/if}
								</NativeSelect.Root>
								{#if quickPairError === 'unit'}<span id="shopping-quick-unit-error" class="mt-1 block text-xs text-danger">{$t('Enter both a quantity and its unit, or leave both empty.')}</span>{/if}
							</label>
							<ItemCategoryField bind:value={quickCategory} categories={activeList.categories ?? []} label={$t('Shopping category (optional)')} />
							<Button size="medium" variant="primary" type="submit" disabled={saving} class="min-h-11 disabled:opacity-60 sm:col-span-2">{$t(saving ? 'Adding…' : ACTION_LABELS.add)}</Button>
						</form>
						<p class="mt-3 text-xs text-ink-subtle">{$t("Add both quantity and unit, or leave both blank. No unit conversions are applied.")}</p>
						</Modal>
					{/if}

					{#if activeList.can_add_items}
						<Modal bind:open={mealSuggestionsOpen} title={$t('Add ingredients from the weekly plan')} description={$t('Matching ingredients are combined across recipes. Changes are copied to this shopping list only and do not change meal plans or recipes.')}>
							<div id="meal-suggestions-title" class="space-y-4">
							<form onsubmit={previewMealSuggestions} class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
								<label class="block text-xs font-medium text-ink-muted">{$t("Week starting Monday")}
									<Input variant="soft" bind:value={suggestionWeekStart} onchange={invalidateMealPreview} type="date" required class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
								</label>
								<Button variant="secondary" type="submit" disabled={suggestionLoading || suggestionImporting} class="min-h-11 rounded-xl px-4 text-sm font-semibold disabled:opacity-60">{$t(suggestionLoading ? 'Preparing…' : 'Review suggestions')}</Button>
							</form>

							{#if suggestionLoading}
								<Skeleton variant="line" label={$t("Preparing…")} class="mt-4" />
							{:else if suggestionLoadError}
								<ErrorState class="mt-4" message={suggestionLoadError} retry={() => void previewMealSuggestions()} />
							{:else if suggestionPreview}
								<div class="mt-4 space-y-3 border-t border-line pt-4" aria-live="polite">
									{#if !suggestionPreview.availability.meal_planning}
										<Alert variant="warning" role="status" class="border-warning/20 bg-warning/5 px-3 py-3">{$t("Meal Planning is disabled or unavailable to your account. No plan data was loaded.")}</Alert>
									{:else}
										{#if suggestionPreview.suggestions.length === 0}
											<EmptyState variant="compact" title={$t('No importable recipe ingredients were found for this week.')} />
										{:else}
										<div class="grid grid-cols-[auto_minmax(0,1fr)_5.5rem_3.5rem] items-center gap-3 border-b border-line pb-2 text-xs font-medium text-ink-muted">
											<Checkbox checked={allSuggestionsSelected} indeterminate={someSuggestionsSelected} onCheckedChange={toggleSuggestionSelection} aria-label={$t('Select all')} class="size-4" />
											<span>{$t('Ingredient')}</span><span class="text-right">{$t('Quantity')}</span><span>{$t('Unit')}</span>
										</div>
										<p class="text-xs text-ink-subtle">{$t('{selected} of {total} selected', { selected: selectedSuggestionCount, total: suggestionCount })}</p>
										<ol class="divide-y divide-line">
												{#each suggestionPreview.suggestions as suggestion (suggestion.id)}
											<li class="grid min-h-12 grid-cols-[auto_minmax(0,1fr)_5.5rem_3.5rem] items-center gap-3 py-1.5">
												<Checkbox checked={selectedSuggestionIds.includes(suggestion.id)} onCheckedChange={(checked) => setSuggestionSelected(suggestion.id, checked)} aria-label={$t('Select {item}', { item: suggestion.name })} class="size-4 shrink-0" />
												<span class="min-w-0 break-words text-sm font-medium text-ink">{suggestion.name}</span>
												<Input variant="soft" bind:value={suggestionQuantities[suggestion.id]} type="text" inputmode="decimal" autocomplete="off" aria-label={$t('Quantity to add for {item}', { item: suggestion.name })} class="min-h-9 w-full rounded-md border border-line-strong bg-page px-2 text-right text-sm tabular-nums text-ink focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
												<span class="truncate text-sm text-ink-subtle">{displayUnit(suggestion.unit)}</span>
											</li>
										{/each}
										</ol>
							{#if suggestionPreview.skipped.free_text_meals > 0}<p class="text-xs text-ink-subtle">{formatNumber(suggestionPreview.skipped.free_text_meals)} {$t("free-text meal(s) have no recipe ingredients to suggest.")}</p>{/if}
											{#if suggestionPreview.skipped.unavailable_recipes > 0}<p class="text-xs text-ink-subtle">{$t("Some linked recipes are unavailable to your account and were skipped.")}</p>{/if}
											{#if suggestionPreview.skipped.unsupported_quantities > 0}<p class="text-xs text-warning">{$t("Some quantities cannot be represented exactly in Shopping and were skipped.")}</p>{/if}
											{#if selectedSuggestionCount === 0}<p class="text-xs text-ink-subtle">{$t('Select at least one ingredient to add.')}</p>{/if}
											<Button size="small" variant="secondary" type="button" onclick={importMealSuggestions} disabled={selectedSuggestionCount === 0 || suggestionImporting} class="w-full disabled:opacity-50">{$t(suggestionImporting ? 'Adding…' : 'Add selected ingredients ({count})', { count: selectedSuggestionCount })}</Button>
										{/if}
									{/if}
								</div>
							{/if}
							</div>
						</Modal>
					{/if}

					<Card variant="surface">
						<header class="flex flex-col gap-3 border-b border-line p-4 sm:px-5">
							<div class="flex flex-wrap items-center gap-2">
								<label class="sr-only" for="shopping-filter">{$t("Show items")}</label>
								<NativeSelect.Root variant="soft" id="shopping-filter" bind:value={filter} class="w-fit [&>select]:min-h-10 [&>select]:w-auto [&>select]:px-3 [&>select]:py-1 [&>select]:text-xs max-sm:[&>select]:text-base">
									<NativeSelect.Option value="open">{$t("To buy")}</NativeSelect.Option>
									<NativeSelect.Option value="checked">{$t("Checked")}</NativeSelect.Option>
								</NativeSelect.Root>
								<label class="sr-only" for="shopping-sort">{$t("Sort items")}</label>
								<NativeSelect.Root variant="soft" id="shopping-sort" bind:value={sortMode} class="w-fit [&>select]:min-h-10 [&>select]:w-auto [&>select]:px-3 [&>select]:py-1 [&>select]:text-xs max-sm:[&>select]:text-base">
									<NativeSelect.Option value="manual">{$t("List order")}</NativeSelect.Option>
									<NativeSelect.Option value="name">{$t("Name A–Z")}</NativeSelect.Option>
								</NativeSelect.Root>
								<Button variant={shoppingMode ? 'primary' : 'ghost'} type="button" aria-pressed={shoppingMode} onclick={() => { shoppingMode = !shoppingMode; checkedExpanded = false; if (shoppingMode) filter = 'open'; }} class="min-h-11 rounded-lg px-3 text-xs sm:min-h-10">{$t(shoppingMode ? 'Exit shopping mode' : 'Shopping mode')}</Button>
								{#if activeList.can_edit}
									<Button size="small" variant="secondary" type="button" onclick={() => (renameModalOpen = true)} class="min-h-10">{$t("Rename list")}</Button>
								{/if}
				{#if canAddToPantry && activeList.can_edit && checkedItems.some((item) => !item.pantry_received)}
					<Button size="small" variant="secondary" type="button" onclick={() => askToAddToPantry(checkedItems)} class="min-h-10">{$t('Add checked items to pantry')}</Button>
				{/if}
							</div>
						</header>
						{#if activeList.can_edit}<Modal bind:open={renameModalOpen} title={$t('Rename shopping list')}><form onsubmit={renameList} class="space-y-4"><label class="block text-sm font-medium text-ink-secondary" for="shopping-list-name">{$t('List name')}<Input variant="soft" id="shopping-list-name" bind:value={activeList.name} maxlength={160} required class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink max-sm:text-base" /></label><Button variant="ghost" type="submit" disabled={saving} class="min-h-10 rounded-lg bg-accent px-4 text-sm font-semibold text-on-accent">{$t('Rename')}</Button></form></Modal>{/if}

						{#if visibleGroups.length > 0 || (filter !== 'checked' && checkedGroups.length > 0)}
							<div class="divide-y divide-line">
								{#each visibleGroups as group (group.category)}
									{@const heading = group.category ?? $t('Uncategorized')}
									<section aria-label={heading}>
										<h3 class="bg-surface/50 px-4 py-2 text-sm font-semibold text-ink-secondary sm:px-5">{heading}</h3>
										<ul aria-label={heading} class="divide-y divide-line">
											{#each group.items as item (item.id)}{@render shoppingItemRow(item)}{/each}
										</ul>
									</section>
								{/each}
								{#if filter !== 'checked' && checkedGroups.length > 0}
									<section aria-labelledby="checked-shopping-items-heading">
										<Button id="checked-shopping-items-heading" variant="ghost" type="button" aria-expanded={checkedExpanded} onclick={() => (checkedExpanded = !checkedExpanded)} class="min-h-12 w-full justify-between px-4 text-left text-sm font-medium text-ink-secondary hover:bg-surface sm:px-5">
											<span>{$t(checkedExpanded ? 'Hide checked items' : '{count} checked items', { count: checkedItems.length })}</span><span aria-hidden="true">{checkedExpanded ? '−' : '+'}</span>
										</Button>
										{#if checkedExpanded}
											{#each checkedGroups as group (group.category)}
												{@const heading = group.category ?? $t('Uncategorized')}
												<section aria-label={heading}>
													<h3 class="bg-surface/50 px-4 py-2 text-sm font-semibold text-ink-secondary sm:px-5">{heading}</h3>
													<ul aria-label={heading} class="divide-y divide-line">
														{#each group.items as item (item.id)}{@render shoppingItemRow(item)}{/each}
													</ul>
												</section>
											{/each}
										{/if}
									</section>
								{/if}
							</div>
						{:else}
							<EmptyState
								variant="compact"
								class="p-5"
								title={items.length === 0 ? 'This list is ready for its first item.' : filter === 'checked' ? 'No checked items yet.' : 'Everything is checked off.'}
								description={filter === 'checked' && checkedItems.length ? 'Checked items can be put back on the list at any time.' : 'Use Quick add above to keep the list current.'}
							/>
						{/if}
					</Card>

					<Card as="section" variant="surface" class="overflow-hidden ">
						<Button variant="ghost" type="button" aria-expanded={historyOpen} onclick={() => void toggleHistory()} class="flex min-h-12 w-full items-center justify-between gap-4 px-4 text-left text-sm font-medium text-ink-secondary hover:bg-surface sm:px-5">
							<span>{$t("List activity")}</span><span class="text-xs text-ink-subtle">{$t(historyOpen ? 'Hide' : 'Show last 100 events')} <span aria-hidden="true">{$t(historyOpen ? '−' : '+')}</span></span>
						</Button>
						{#if historyOpen}
							<div class="border-t border-line px-4 py-3 sm:px-5">
								{#if historyLoading}
									<Skeleton variant="list" label={$t("Loading activity…")} />
								{:else if historyError}
									<ErrorState message={historyError} retry={() => void loadActivity()} />
								{:else if activity.length}
									<ol class="divide-y divide-line">
										{#each activity as entry (entry.id)}
											<li class="flex flex-col gap-1 py-3 sm:flex-row sm:items-center sm:justify-between">
												<span class="break-words text-xs text-ink-secondary">{eventLabel(entry)}</span>
												<time class="shrink-0 text-[0.68rem] text-ink-subtle">{formatDate(entry.created_at)}</time>
											</li>
										{/each}
									</ol>
								{:else}
									<EmptyState variant="compact" title={$t('No list activity yet.')} />
								{/if}
							</div>
						{/if}
					</Card>
{#if pantryTransferItems.length}<ConfirmModal bind:open={pantryTransferOpen} title={$t('Add checked items to pantry?')} message={$t('Copy {count} checked shopping item(s) to your private pantry?', { count: pantryTransferItems.length })} confirmLabel={$t('Add to pantry')} onConfirm={() => addCheckedItemsToPantry()} />{/if}
{#if pendingRecipeDraft}<Modal bind:open={recipeReviewOpen} title={$t('Review recipe ingredients')} description={pendingRecipeDraft.servings ? $t('Recipe quantities for {recipe} start from {count} servings.', { recipe: pendingRecipeDraft.recipeTitle, count: pendingRecipeDraft.servings }) : $t('Recipe serving count is missing. Set it before adding ingredients.')}><div class="space-y-3"><label class="block text-sm font-medium text-ink-secondary" for="recipe-shopping-servings">{$t('Servings for shopping list')}<Input id="recipe-shopping-servings" type="number" min="1" max="1000" step="1" bind:value={recipeTargetServings} class="mt-1.5 min-h-11 w-full" /></label>{#if !validRecipeTargetServings}<p class="text-sm text-warning" role="alert">{$t('Enter servings from 1 to 1000.')}</p>{/if}<ul class="max-h-64 divide-y divide-line overflow-y-auto rounded-xl border border-line px-3">{#each pendingRecipeDraft.items as item, index}<li class="space-y-2 py-3 text-sm text-ink-secondary"><div class="flex flex-wrap items-baseline justify-between gap-2"><span>{item.name}</span>{#if item.quantity}<span class="text-ink-muted">{formatMeasurement(recipeShoppingPreview[index].quantity)} {displayUnit(recipeShoppingPreview[index].unit)}</span>{/if}</div>{#if item.quantity}{#if recipeShoppingUnitOptions(item.unit, shell.measurementUnits).length > 1}<div class="flex flex-wrap items-center gap-2"><label class="text-xs text-ink-muted" for="recipe-shopping-unit-{index}">{$t('Convert to')}</label><NativeSelect.Root id="recipe-shopping-unit-{index}" variant="soft" value={recipeTargetUnits[index] ?? item.unit} onchange={(event) => (recipeTargetUnits = { ...recipeTargetUnits, [index]: event.currentTarget.value })} class="w-fit">{#each recipeShoppingUnitOptions(item.unit, shell.measurementUnits) as unit}<NativeSelect.Option value={unit}>{unitLabel(unit, $uiLanguage)}</NativeSelect.Option>{/each}</NativeSelect.Root></div>{/if}{#if recipeShoppingPreview[index].rounded}<p class="text-xs text-warning">{$t('Rounded to shopping-list precision.')}</p>{/if}{#if !recipeShoppingPreview[index].supported}<p class="text-xs text-warning" role="alert">{$t('This amount cannot be scaled safely. Edit the recipe quantity or unit.')}</p>{/if}{/if}</li>{/each}</ul><div class="flex justify-end gap-2"><Button variant="ghost" type="button" onclick={() => { recipeReviewOpen = false; pendingRecipeDraft = undefined; recipeTargetServings = ''; recipeTargetUnits = {}; }} class="min-h-10 rounded-lg border border-line-strong px-3">{$t('Cancel')}</Button><Button variant="primary" type="button" data-primary disabled={saving || !recipeSourceServingsAvailable || !validRecipeTargetServings || recipeShoppingPreview.some((item) => item.quantity && !item.supported)} onclick={() => void addRecipeItemsToShopping()} class="min-h-10 rounded-lg px-4">{$t('Add ingredients')}</Button></div></div></Modal>{/if}
{#if itemToRemove}<ConfirmModal bind:open={removeModalOpen} title={$t('Remove shopping item?')} message={$t('You can undo this removal.')} confirmLabel={$t(ACTION_LABELS.remove)} onConfirm={() => removeItem(itemToRemove!)} />{/if}
			</section>
		{/if}
		</div>
		{/if}
		{#if canCreateList}
			<Modal bind:open={listModalOpen} title={$t('Create a list')}>
				<Card as="form" variant="surface" onsubmit={createList} class="space-y-3  p-4">
					<h2 class="text-sm font-semibold text-ink">{$t("Create a list")}</h2>
					<label class="block text-xs font-medium text-ink-muted">{$t("List name")}
						<Input variant="soft" bind:value={listName} maxlength={160} required placeholder={$t("Weekly groceries")} class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink placeholder:text-ink-subtle focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
					</label>
					{#if canManageShared}
						<label class="block text-xs font-medium text-ink-muted">{$t("Who can see it?")}
							<NativeSelect.Root variant="soft" bind:value={visibility} onchange={() => (visibilityChosen = true)} class="mt-1.5 w-full [&>select]:text-sm max-sm:[&>select]:text-base">
								<NativeSelect.Option value="private">{$t("Only me")}</NativeSelect.Option>
								<NativeSelect.Option value="household">{$t("Household")}</NativeSelect.Option>
							</NativeSelect.Root>
						</label>
					{/if}
					<Button size="medium" variant="primary" type="submit" disabled={saving} class="w-full disabled:opacity-60">{$t(saving ? 'Creating…' : ACTION_LABELS.create)}</Button>
				</Card>
			</Modal>
		{/if}
	{/if}
</div>
