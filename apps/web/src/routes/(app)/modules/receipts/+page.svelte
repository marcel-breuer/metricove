<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Disclosure from '#lib/ui/Disclosure.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import ReceiptArchiveSummary from './ReceiptArchiveSummary.svelte';
	import { MoreHorizontal } from '@lucide/svelte';
	import { goto } from '$app/navigation';
	import { onDestroy } from 'svelte';
	import { getContext } from 'svelte';
	import { get } from 'svelte/store';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { defaultCurrency, formatDate, numberLocale, t } from '#lib/i18n';
	import { canonicalizeDecimalInput, formatCurrency, formatDecimalInput, formatMeasurement, formatNumber, formatQuantityInput, formatUnitPrice } from '#lib/number-format';
	import { calculateFuelTotal, calculateMissingFuelValue, currencyAmountsDiffer, type FuelCalculationField } from '#lib/vehicle-fuel';
	import { createReceiptPdf, receiptFileSizeLimit, receiptPageLimit, receiptUploadKind } from '#lib/receipt-files';
	import { vehicleCostCategories } from '#lib/vehicles';
	import type { ReceiptDocument, ReceiptDuplicateMatch, ReceiptFieldStatus, ReceiptOptions, ReceiptPagination, ReceiptPreview, ReceiptResponse, ReceiptSuggestions } from '#lib/receipts';
	import { defaultVisibility, type ContentVisibility } from '#lib/visibility-default';

	type TargetType = 'archive' | 'vehicle';
	type ReceiptField = keyof ReceiptSuggestions;

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'receipts'));
	const canView = $derived(access?.capabilities.view === true);
	const canCreate = $derived(access?.capabilities.create === true);
	const canEdit = $derived(access?.capabilities.edit === true);
	const canManageSharing = $derived(access?.capabilities.manage === true);

	let options = $state<ReceiptOptions>({
		vehicles_available: false,
		vehicles: []
	});
	let receipts = $state<ReceiptDocument[]>([]);
	let currencies = $state<string[]>([]);
	let categoryFilters = $state<Array<{ value: string; label: string }>>([]);
	let pagination = $state<ReceiptPagination>({ current_page: 1, last_page: 1, per_page: 30, total: 0 });
	let receiptPage = $state(1);
	let receiptSearch = $state('');
	let dateFrom = $state('');
	let dateTo = $state('');
	let minAmount = $state('');
	let maxAmount = $state('');
	let currencyFilter = $state('');
	let targetFilter = $state('');
	let categoryFilter = $state('');
	let sharingStatusFilter = $state('');
	let selectedFile = $state<File | null>(null);
	let uploadInput = $state<HTMLInputElement | null>(null);
	let uploadDragging = $state(false);
	let photoPages = $state<File[]>([]);
	let preparingScan = $state(false);
	let filePreviewUrl = $state('');
	let preview = $state<ReceiptPreview | null>(null);
	let reviewOpen = $state(false);
	let fieldStatus = $state<Record<string, ReceiptFieldStatus>>({});
	let reviewRequired = $state<ReceiptField[]>([]);
	let reviewedFields = $state<ReceiptField[]>([]);
	let duplicateMatches = $state<ReceiptDuplicateMatch[]>([]);
	let duplicateAcknowledged = $state(false);
	let targetType = $state<TargetType>('archive');
	let visibility = $state<ContentVisibility>('private');
	let vehicleId = $state('');
	let vehicleCategory = $state('fuel');
	let description = $state('');
	let merchant = $state('');
	let invoiceNumber = $state('');
	let invoiceDate = $state('');
	let amount = $state('');
	let currency = $state($defaultCurrency);
	let taxAmount = $state('');
	let fuelLiters = $state('');
	let fuelUnitPrice = $state('');
	let fuelOdometerValue = $state('');
	let fuelFullTank = $state(false);
	let chargingKwh = $state('');
	let chargingUnitPrice = $state('');
	let chargingOdometerValue = $state('');
	let chargingChargerType = $state<'home' | 'ac' | 'dc'>('ac');
	let chargingStartSoc = $state('');
	let chargingEndSoc = $state('');
	let chargingFullCharge = $state(false);
	let calculatedFuelField = $state<FuelCalculationField | null>(null);
	let loading = $state(true);
	let previewing = $state(false);
	let confirming = $state(false);
	let deletingId = $state<number | null>(null);
	let sharingId = $state<number | null>(null);
	let loadError = $state('');
	let error = $state('');
	let statusMessage = $state('');
	let targetOptionsError = $state('');
	let receiptError = $state('');
	let idempotencyKey = $state('');
	let targetLinkReceiptId = $state<number | null>(null);
	let targetActionMode = $state<'link' | 'create' | null>(null);
	let linkTargetType = $state<'vehicle'>('vehicle');
	let linkSearch = $state('');
	let targetMatches = $state<Array<{ id: number; label: string; date: string; amount: string; currency: string }>>([]);
	let targetCreateVehicles = $state<ReceiptOptions['vehicles']>([]);
	let targetRecordId = $state('');
	let targetVehicleId = $state('');
	let targetVehicleCategory = $state('fuel');
	let targetOptionsLoading = $state(false);
	let targetActionBusy = $state(false);

	const availableTargetOptions = $derived([
		{ value: 'archive' as const, label: 'Save to archive only' },
		...(options.vehicles_available ? [{ value: 'vehicle' as const, label: 'Vehicle cost' }] : [])
	]);
	const hasReceiptFilters = $derived(Boolean(receiptSearch.trim() || dateFrom || dateTo || minAmount || maxAmount || currencyFilter || targetFilter || categoryFilter || sharingStatusFilter));
	const monthStart = $derived(`${new Date().getFullYear()}-${String(new Date().getMonth() + 1).padStart(2, '0')}-01`);
	const monthEnd = $derived(`${new Date().getFullYear()}-${String(new Date().getMonth() + 1).padStart(2, '0')}-${String(new Date(new Date().getFullYear(), new Date().getMonth() + 1, 0).getDate()).padStart(2, '0')}`);
	const quickFilter = $derived(dateFrom === monthStart && dateTo === monthEnd ? 'month' : targetFilter === 'vehicle' ? 'linked' : targetFilter === 'archive' ? 'unlinked' : '');
	const showFuelFields = true;
	const canConfirm = $derived(!confirming && !preparingScan && reviewRequired.every((field) => reviewedFields.includes(field)) && (duplicateMatches.length === 0 || duplicateAcknowledged));
	const fuelCalculatedTotal = $derived.by(() => {
		return calculateFuelTotal(fuelLiters, fuelUnitPrice, $numberLocale);
	});

	function updateReceiptFuelCalculation(changed: FuelCalculationField): void {
		if (calculatedFuelField && calculatedFuelField !== changed) {
			if (calculatedFuelField === 'amount') amount = '';
			if (calculatedFuelField === 'fuel_liters') fuelLiters = '';
			if (calculatedFuelField === 'fuel_unit_price') fuelUnitPrice = '';
			calculatedFuelField = null;
		}
		const calculated = calculateMissingFuelValue({ amount, fuel_liters: fuelLiters, fuel_unit_price: fuelUnitPrice, locale: $numberLocale });
		if (calculated) {
			if (calculated.field === 'amount') amount = formatDecimalInput(calculated.value, $numberLocale);
			if (calculated.field === 'fuel_liters') fuelLiters = formatQuantityInput(calculated.value, $numberLocale);
			if (calculated.field === 'fuel_unit_price') fuelUnitPrice = formatDecimalInput(calculated.value, $numberLocale);
			calculatedFuelField = calculated.field;
		} else if (calculatedFuelField === changed) {
			calculatedFuelField = null;
		}
	}
	$effect(() => {
		if (!shell.loading) void loadReceipts();
	});

	onDestroy(() => {
		if (filePreviewUrl) URL.revokeObjectURL(filePreviewUrl);
	});

	function clearMessages(): void {
		error = '';
		statusMessage = '';
	}

	function makeIdempotencyKey(): string {
		if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
		const bytes = crypto.getRandomValues(new Uint8Array(16));
		bytes[6] = (bytes[6] & 0x0f) | 0x40;
		bytes[8] = (bytes[8] & 0x3f) | 0x80;
		const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
		return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
	}

	async function request<T extends ReceiptResponse>(path: string, method = 'GET', body?: FormData | string, idempotency?: string): Promise<T> {
		const headers: Record<string, string> = { Accept: 'application/json' };
		if (method !== 'GET') {
			const token = csrfToken();
			if (!token) throw new Error('Reload this page and try again.');
			headers['X-XSRF-TOKEN'] = token;
		}
		if (typeof body === 'string') headers['Content-Type'] = 'application/json';
		if (idempotency) headers['Idempotency-Key'] = idempotency;
		const response = await fetch(path, {
			method,
			credentials: 'same-origin',
			headers,
			...(body ? { body } : {})
		});
		if (response.status === 401) {
			await goto('/login');
			throw new Error('Your session has expired.');
		}
		const result = (await response.json()) as T & ApiResponse;
		if (!response.ok) throw new Error(firstError(result) || result.message || 'The receipt request could not be completed.');
		return result as T;
	}

	async function loadReceipts(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const tasks: Array<Promise<unknown>> = [];
			if (canView) {
				const query = new URLSearchParams({ page: String(receiptPage) });
				if (receiptSearch.trim()) query.set('search', receiptSearch.trim());
				if (dateFrom) query.set('date_from', dateFrom);
				if (dateTo) query.set('date_to', dateTo);
				if (minAmount) query.set('min_amount', canonicalizeDecimalInput(minAmount, $numberLocale));
				if (maxAmount) query.set('max_amount', canonicalizeDecimalInput(maxAmount, $numberLocale));
				if (currencyFilter) query.set('currency', currencyFilter);
				if (targetFilter) query.set('target_type', targetFilter);
				if (categoryFilter) query.set('category', categoryFilter);
				if (sharingStatusFilter) query.set('sharing_status', sharingStatusFilter);
				tasks.push(request<ReceiptResponse>('/api/receipts?' + query.toString()).then((result) => {
					receipts = result.receipts ?? [];
					currencies = result.currencies ?? [];
					categoryFilters = result.category_filters ?? [];
					pagination = result.pagination ?? { current_page: 1, last_page: 1, per_page: 30, total: receipts.length };
				}));
			} else {
				receipts = [];
			}
			if (canCreate) {
				tasks.push(request<ReceiptOptions & ReceiptResponse>('/api/receipts/options').then((result) => {
					options = {
						vehicles_available: result.vehicles_available === true,
						vehicles: result.vehicles ?? []
					};
					if (!availableTargetOptions.some((option) => option.value === targetType)) {
				targetType = availableTargetOptions[0]?.value ?? 'archive';
					}
					if (!vehicleId && options.vehicles[0]) vehicleId = String(options.vehicles[0].id);
				}));
			}
			await Promise.all(tasks);
		} catch {
			loadError = 'Receipts could not be loaded.';
		} finally {
			loading = false;
		}
	}

	function applyReceiptFilters(event: SubmitEvent): void {
		event.preventDefault();
		clearMessages();
		if ((minAmount || maxAmount) && !currencyFilter) {
			error = 'Choose a currency to filter by amount.';
			return;
		}
		receiptPage = 1;
		void loadReceipts();
	}

	function clearReceiptFilters(): void {
		receiptSearch = '';
		dateFrom = '';
		dateTo = '';
		minAmount = '';
		maxAmount = '';
		currencyFilter = '';
		targetFilter = '';
		categoryFilter = '';
		sharingStatusFilter = '';
		receiptPage = 1;
		void loadReceipts();
	}

	function resumeReceiptReview(): void {
		if (preview) reviewOpen = true;
	}

	function applyQuickFilter(filter: 'month' | 'linked' | 'unlinked'): void {
		receiptSearch = '';
		dateFrom = filter === 'month' ? monthStart : '';
		dateTo = filter === 'month' ? monthEnd : '';
		minAmount = '';
		maxAmount = '';
		currencyFilter = '';
		targetFilter = filter === 'linked' ? 'vehicle' : filter === 'unlinked' ? 'archive' : '';
		categoryFilter = '';
		sharingStatusFilter = '';
		receiptPage = 1;
		void loadReceipts();
	}

	function changeReceiptPage(page: number): void {
		if (page < 1 || page > pagination.last_page || page === receiptPage) return;
		receiptPage = page;
		void loadReceipts();
	}

	function setSelectedFile(file: File | null): void {
		clearMessages();
		if (filePreviewUrl) URL.revokeObjectURL(filePreviewUrl);
		filePreviewUrl = '';
		selectedFile = file;
		preview = null;
		fieldStatus = {};
		reviewRequired = [];
		reviewedFields = [];
		duplicateMatches = [];
		duplicateAcknowledged = false;
		idempotencyKey = '';
		if (file) filePreviewUrl = URL.createObjectURL(file);
	}

	function needsReview(field: ReceiptField): boolean {
		return reviewRequired.includes(field);
	}

	function isFieldReviewed(field: ReceiptField): boolean {
		return reviewedFields.includes(field);
	}

	function setFieldReview(field: ReceiptField, checked: boolean): void {
		reviewedFields = checked
			? [...new Set([...reviewedFields, field])]
			: reviewedFields.filter((candidate) => candidate !== field);
	}

	function clearFieldReview(field: ReceiptField): void {
		if (reviewedFields.includes(field)) {
			reviewedFields = reviewedFields.filter((candidate) => candidate !== field);
		}
	}

	function fieldReviewPrompt(value: string): string {
		return value.trim() === '' ? 'I checked that this value is absent' : 'I checked or corrected this value';
	}

	function fieldStatusLabel(field: string): string {
		return fieldStatus[field] === 'missing' ? 'Not found in OCR' : 'Check this OCR suggestion';
	}

	function categoryFilterLabel(option: { value: string; label: string }): string {
		const [type, category] = option.value.split(':', 2);
		const labels: Record<string, string> = {
			fuel: 'Fuel / charging',
			maintenance: 'Maintenance',
			insurance: 'Insurance',
			tax: 'Tax',
			registration: 'Registration',
		finance: 'Vehicle financing',
			other: 'Other'
		};
		return get(t)('Vehicle') + ' · ' + get(t)(labels[category] ?? category ?? 'Other');
	}

	async function openTargetAction(receipt: ReceiptDocument, mode: 'link' | 'create', type: 'vehicle'): Promise<void> {
		clearMessages();
		receiptError = '';
		targetLinkReceiptId = receipt.id;
		targetActionMode = mode;
		linkTargetType = type;
		linkSearch = '';
		targetRecordId = '';
		targetVehicleId = '';
		targetVehicleCategory = receipt.fuel_liters !== null ? 'fuel' : 'other';
		await loadTargetOptions();
	}

	async function loadTargetOptions(): Promise<void> {
		targetOptionsError = '';
		if (targetLinkReceiptId === null) return;
		targetOptionsLoading = true;
		receiptError = '';
		try {
			const query = new URLSearchParams({ target_type: linkTargetType });
			if (linkSearch.trim()) query.set('search', linkSearch.trim());
			const result = await request<ReceiptResponse>('/api/receipts/targets?' + query.toString());
			targetMatches = result.targets ?? [];
			targetCreateVehicles = result.create_vehicles ?? [];
			if (!targetRecordId && targetMatches[0]) targetRecordId = String(targetMatches[0].id);
			if (!targetVehicleId && targetCreateVehicles[0]) targetVehicleId = String(targetCreateVehicles[0].id);
		} catch {
			targetOptionsError = 'Receipt targets could not be loaded.';
		} finally {
			targetOptionsLoading = false;
		}
	}

	async function saveReceiptTarget(): Promise<void> {
		if (targetLinkReceiptId === null || !targetRecordId) return;
		targetActionBusy = true;
		receiptError = '';
		try {
			const result = await request<ReceiptResponse>(`/api/receipts/${targetLinkReceiptId}/target`, 'PATCH', JSON.stringify({ target_type: linkTargetType, target_record_id: Number(targetRecordId) }));
			if (result.receipt) receipts = receipts.map((receipt) => receipt.id === result.receipt?.id ? result.receipt : receipt);
			statusMessage = get(t)('Receipt linked to the selected entry.');
			targetLinkReceiptId = null;
			targetActionMode = null;
		} catch (cause) {
			receiptError = cause instanceof Error ? cause.message : 'The receipt could not be linked.';
		} finally {
			targetActionBusy = false;
		}
	}

	async function createReceiptTarget(): Promise<void> {
		if (targetLinkReceiptId === null) return;
		targetActionBusy = true;
		receiptError = '';
		const payload: Record<string, string> = { target_type: linkTargetType };
		payload.vehicle_id = targetVehicleId;
		payload.vehicle_category = targetVehicleCategory;
		try {
			const result = await request<ReceiptResponse>(`/api/receipts/${targetLinkReceiptId}/target`, 'POST', JSON.stringify(payload));
			if (result.receipt) receipts = receipts.map((receipt) => receipt.id === result.receipt?.id ? result.receipt : receipt);
			statusMessage = get(t)('Entry created and linked to the receipt.');
			targetLinkReceiptId = null;
			targetActionMode = null;
		} catch (cause) {
			receiptError = cause instanceof Error ? cause.message : 'The linked entry could not be created.';
		} finally {
			targetActionBusy = false;
		}
	}

	function chooseUpload(files: File[]): void {
		if (files.length === 0) return;
		clearMessages();
		if (uploadInput) uploadInput.value = '';
		const kind = receiptUploadKind(files);
		if (kind === 'pdf') {
			photoPages = [];
			const file = files[0];
			if (file.size > receiptFileSizeLimit) {
				setSelectedFile(null);
				error = 'The invoice must be 10 MB or smaller.';
				return;
			}
			setSelectedFile(file);
			return;
		}
		if (kind === 'photos') {
			void addPhotoPages(files);
			return;
		}
		photoPages = [];
		setSelectedFile(null);
		error = get(t)('Choose a PDF, JPEG, PNG or HEIC file.');
	}

	function chooseUploadFromInput(event: Event): void {
		chooseUpload(Array.from((event.currentTarget as HTMLInputElement).files ?? []));
	}

	function dropUpload(event: DragEvent): void {
		event.preventDefault();
		uploadDragging = false;
		chooseUpload(Array.from(event.dataTransfer?.files ?? []));
	}

	async function addPhotoPages(added: File[]): Promise<void> {
		if (added.length === 0) return;
		if (photoPages.length + added.length > receiptPageLimit) {
			clearMessages();
			error = `A receipt can contain up to ${receiptPageLimit} photo pages.`;
			return;
		}
		photoPages = [...photoPages, ...added];
		await rebuildPhotoPdf();
	}

	async function removePhotoPage(index: number): Promise<void> {
		photoPages = photoPages.filter((_, pageIndex) => pageIndex !== index);
		await rebuildPhotoPdf();
	}

	async function rebuildPhotoPdf(): Promise<void> {
		setSelectedFile(null);
		if (photoPages.length === 0) return;
		preparingScan = true;
		try {
			setSelectedFile(await createReceiptPdf(photoPages));
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The photos could not be combined into a receipt.';
		} finally {
			preparingScan = false;
		}
	}

	async function previewFile(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		clearMessages();
		preview = null;
		if (!canCreate || !selectedFile) {
			error = 'Choose a PDF, JPEG or PNG invoice first.';
			return;
		}
		if (selectedFile.size > receiptFileSizeLimit) {
			error = 'The invoice must be 10 MB or smaller.';
			return;
		}
		const form = new FormData();
		form.set('file', selectedFile);
		previewing = true;
		visibility = defaultVisibility(canManageSharing);
		try {
			const result = await request<ReceiptPreview & ReceiptResponse>('/api/receipts/preview', 'POST', form);
			preview = result;
			reviewOpen = true;
			fieldStatus = result.field_status ?? {};
			reviewRequired = (result.review_required ?? []) as ReceiptField[];
			reviewedFields = [];
			duplicateMatches = result.duplicate_matches ?? [];
			duplicateAcknowledged = duplicateMatches.length === 0;
			merchant = result.suggestions?.merchant ?? '';
			invoiceNumber = result.suggestions?.invoice_number ?? '';
			invoiceDate = result.suggestions?.invoice_date ?? '';
			amount = formatDecimalInput(result.suggestions?.amount, $numberLocale);
			calculatedFuelField = null;
			fuelFullTank = false;
			currency = result.suggestions?.currency ?? result.default_currency ?? $defaultCurrency;
			taxAmount = formatDecimalInput(result.suggestions?.tax_amount, $numberLocale);
			fuelLiters = formatQuantityInput(result.suggestions?.fuel_liters, $numberLocale);
			fuelUnitPrice = formatDecimalInput(result.suggestions?.fuel_unit_price, $numberLocale);
			fuelOdometerValue = formatQuantityInput(result.suggestions?.fuel_odometer_value, $numberLocale);
			chargingKwh = ''; chargingUnitPrice = ''; chargingOdometerValue = ''; chargingChargerType = 'ac'; chargingStartSoc = ''; chargingEndSoc = ''; chargingFullCharge = false;
			updateReceiptFuelCalculation('amount');
			description = merchant ? get(t)('Invoice from') + ' ' + merchant : get(t)('Invoice expense');
			idempotencyKey = makeIdempotencyKey();
			if (options.vehicles.length > 0) vehicleId = String(options.vehicles[0].id);
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The invoice could not be previewed.';
		} finally {
			previewing = false;
		}
	}

	async function confirmReceipt(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		clearMessages();
		if (!selectedFile || !preview || !idempotencyKey) {
			error = 'Preview the invoice again before saving it.';
			return;
		}
		const unreviewed = reviewRequired.filter((field) => !reviewedFields.includes(field));
		if (unreviewed.length > 0) {
			error = 'Review or correct each highlighted field before saving the receipt.';
			return;
		}
		if (duplicateMatches.length > 0 && !duplicateAcknowledged) {
			error = 'Review the possible duplicate warning before saving the receipt.';
			return;
		}
		const form = new FormData();
		form.set('file', selectedFile);
		form.set('preview_token', preview.preview_token);
		form.set('confirmed', '1');
		form.set('target_type', targetType);
		form.set('shared_with_household', canManageSharing && visibility === 'household' ? '1' : '0');
		form.set('description', description);
		form.set('merchant', merchant);
		form.set('invoice_number', invoiceNumber);
		form.set('invoice_date', invoiceDate);
		const vehicleFuelTarget = targetType === 'vehicle' && vehicleCategory === 'fuel';
		form.set('amount', vehicleFuelTarget && calculatedFuelField === 'amount' ? '' : canonicalizeDecimalInput(amount, $numberLocale));
		form.set('currency', currency);
		form.set('tax_amount', taxAmount ? canonicalizeDecimalInput(taxAmount, $numberLocale) : '');
		if (showFuelFields) {
			form.set('fuel_liters', vehicleFuelTarget && calculatedFuelField === 'fuel_liters' ? '' : fuelLiters ? canonicalizeDecimalInput(fuelLiters, $numberLocale) : '');
			form.set('fuel_unit_price', vehicleFuelTarget && calculatedFuelField === 'fuel_unit_price' ? '' : fuelUnitPrice ? canonicalizeDecimalInput(fuelUnitPrice, $numberLocale) : '');
			form.set('fuel_odometer_value', fuelOdometerValue ? canonicalizeDecimalInput(fuelOdometerValue, $numberLocale) : '');
			form.set('fuel_full_tank', targetType === 'vehicle' && vehicleCategory === 'fuel' && fuelFullTank ? '1' : '0');
		}
		form.set('charging_kwh', targetType === 'vehicle' && vehicleCategory === 'charging' ? chargingKwh ? canonicalizeDecimalInput(chargingKwh, $numberLocale) : '' : '');
		form.set('charging_unit_price', targetType === 'vehicle' && vehicleCategory === 'charging' && chargingUnitPrice ? canonicalizeDecimalInput(chargingUnitPrice, $numberLocale) : '');
		form.set('charging_odometer_value', targetType === 'vehicle' && vehicleCategory === 'charging' && chargingOdometerValue ? canonicalizeDecimalInput(chargingOdometerValue, $numberLocale) : '');
		form.set('charging_charger_type', targetType === 'vehicle' && vehicleCategory === 'charging' ? chargingChargerType : '');
		form.set('charging_start_soc', targetType === 'vehicle' && vehicleCategory === 'charging' ? chargingStartSoc : '');
		form.set('charging_end_soc', targetType === 'vehicle' && vehicleCategory === 'charging' ? chargingEndSoc : '');
		form.set('charging_full_charge', targetType === 'vehicle' && vehicleCategory === 'charging' && chargingFullCharge ? '1' : '0');
		for (const field of reviewedFields) form.append('reviewed_fields[]', field);
		if (duplicateMatches.length > 0) form.set('duplicate_acknowledged', duplicateAcknowledged ? '1' : '0');
		if (targetType === 'vehicle') {
			form.set('vehicle_id', vehicleId);
			form.set('vehicle_category', vehicleCategory);
		}
		confirming = true;
		try {
			const result = await request<ReceiptResponse>('/api/receipts/confirm', 'POST', form, idempotencyKey);
			statusMessage = get(t)(result.message ?? (targetType === 'archive' ? 'Receipt saved to archive.' : 'Receipt saved.'));
			reviewOpen = false;
			preview = null;
			selectedFile = null;
			photoPages = [];
			fieldStatus = {};
			reviewRequired = [];
			reviewedFields = [];
			duplicateMatches = [];
			duplicateAcknowledged = false;
			if (filePreviewUrl) URL.revokeObjectURL(filePreviewUrl);
			filePreviewUrl = '';
			if (uploadInput) uploadInput.value = '';
			idempotencyKey = '';
			await loadReceipts();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The receipt could not be saved.';
		} finally {
			confirming = false;
		}
	}

	async function deleteReceipt(receipt: ReceiptDocument): Promise<void> {
		if (!canEdit || !receipt.is_owner || !window.confirm(get(t)('Delete this receipt and its file?'))) return;
		clearMessages();
		receiptError = '';
		deletingId = receipt.id;
		try {
			await request<ReceiptResponse>('/api/receipts/' + receipt.id, 'DELETE');
			receipts = receipts.filter((candidate) => candidate.id !== receipt.id);
			statusMessage = get(t)('Receipt deleted.');
		} catch (cause) {
			receiptError = cause instanceof Error ? cause.message : 'The receipt could not be deleted.';
		} finally {
			deletingId = null;
		}
	}

	async function updateReceiptSharing(receipt: ReceiptDocument): Promise<void> {
		if (!canManageSharing || !receipt.is_owner) return;
		const shared = !receipt.shared_with_household;
		const message = shared
			? get(t)('Share the original receipt and its details with household members who can view Receipts?')
			: get(t)('Stop sharing this receipt with the household?');
		if (!window.confirm(message)) return;

		clearMessages();
		receiptError = '';
		sharingId = receipt.id;
		try {
			const result = await request<ReceiptResponse>(`/api/receipts/${receipt.id}/sharing`, 'PATCH', JSON.stringify({ shared_with_household: shared }));
			if (result.receipt) {
				const updated = result.receipt;
				receipts = receipts.map((candidate) => candidate.id === receipt.id ? updated : candidate);
			}
			statusMessage = get(t)(shared ? 'Receipt shared with the household.' : 'Receipt is private again.');
		} catch (cause) {
			receiptError = cause instanceof Error ? cause.message : 'Receipt sharing could not be updated.';
		} finally {
			sharingId = null;
		}
	}
</script>

<svelte:head>
	<title>{$t('Receipts')} — Metricove</title>
</svelte:head>

{#snippet fieldReview(field: ReceiptField, value: string)}
	{#if needsReview(field)}
		<Alert variant="warning" role="none" class="mt-2 rounded-lg border-warning/30 bg-warning/5 p-2 text-xs">
			<span>{$t(fieldStatusLabel(field))}</span>
			<div class="mt-2 flex items-start gap-2">
				<Checkbox
					id="receipt-reviewed-{field}"
					checked={isFieldReviewed(field)}
					onCheckedChange={(checked) => setFieldReview(field, checked)}
					class="mt-0.5"
				/>
				<Label for="receipt-reviewed-{field}" variant="field" class="block text-xs! text-warning!">
					{$t(fieldReviewPrompt(value))}
				</Label>
			</div>
		</Alert>
	{/if}
{/snippet}

<section class="mx-auto max-w-6xl space-y-6">
	<PageHeading area="Home & mobility" title="Receipts" description="Review saved receipts and link them to household entries.">
		{#snippet actions()}
			{#if canCreate}<Button href="#receipt-upload" size="medium" variant="primary">{$t('Scan a new receipt')}</Button>{/if}
		{/snippet}
	</PageHeading>

	{#if error}<Alert variant="error" role="alert" class="border-danger/30 bg-danger/10 p-4">{error}</Alert>{/if}
	{#if statusMessage}<Alert variant="success" role="status" class="bg-positive/10 p-4">{statusMessage}</Alert>{/if}

	{#if canCreate && !canView && loading}
		<Skeleton variant="line" label={$t('Loading receipts…')} />
	{:else if canCreate && !canView && loadError}
		<ErrorState message={loadError} retry={() => void loadReceipts()} />
	{/if}
	{#snippet uploadSection()}
	{#if canCreate}
		<Card id="receipt-upload" as="section" variant="surface" class="p-4 sm:p-5" aria-labelledby="receipt-upload-heading">
			<div class="mb-3 flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
				<h2 id="receipt-upload-heading" class="text-base font-semibold text-ink">{$t('Scan a new receipt')}</h2>
				<p class="text-sm text-ink-muted">{$t('Local OCR suggests invoice fields. Nothing is saved until you confirm the preview.')}</p>
			</div>
			<form class="space-y-3" onsubmit={previewFile}>
					<div
						role="region"
						aria-label={$t('Drop a PDF or photos here')}
						class="flex min-h-16 flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed p-3 transition-colors {uploadDragging ? 'border-accent bg-accent/5' : 'border-line-strong'}"
						ondragover={(event) => { event.preventDefault(); uploadDragging = true; }}
						ondragleave={() => (uploadDragging = false)}
						ondrop={dropUpload}
					>
						<p class="text-sm font-medium text-ink-secondary">{$t('Drop a PDF or photos here')}</p>
						<Button type="button" variant="secondary" size="small" aria-controls="receipt-file-upload" aria-describedby="receipt-upload-help" onclick={() => uploadInput?.click()}>{$t('Choose files or take a photo')}</Button>
						<input id="receipt-file-upload" bind:this={uploadInput} type="file" accept="application/pdf,image/*,.pdf,.jpg,.jpeg,.png,.heic,.heif" multiple capture="environment" onchange={chooseUploadFromInput} class="sr-only" tabindex="-1" aria-hidden="true" />
					</div>
					<p id="receipt-upload-help" class="text-xs leading-5 text-ink-subtle">{$t('PDF up to 10 MB and 5 pages. Add up to 5 JPEG, PNG or iPhone HEIC photo pages; they are converted and combined on this device.')}</p>
				{#if photoPages.length > 0}
					<Card variant="inset" class="gap-0 p-3">
						<p class="text-sm font-medium text-ink-secondary">{$t('Scan pages')} ({formatNumber(photoPages.length)}/{formatNumber(receiptPageLimit)})</p>
						<ol class="mt-2 space-y-2">
							{#each photoPages as photo, index (photo.name + index)}
								<li class="flex items-center justify-between gap-3 text-sm text-ink-secondary"><span class="truncate">{formatNumber(index + 1)}. {photo.name}</span><Button type="button" onclick={() => void removePhotoPage(index)} variant="ghost" size="small" aria-label={$t('Remove page')}>{$t(ACTION_LABELS.remove)}</Button></li>
							{/each}
						</ol>
						{#if preparingScan}<Alert variant="plain" role="status" class="mt-2 text-xs text-accent-ink">{$t('Preparing scan locally…')}</Alert>{/if}
					</Card>
				{/if}
				{#if filePreviewUrl && selectedFile}
					<Card variant="inset" class="gap-0 p-3">
						<iframe title={$t('Invoice preview')} src={filePreviewUrl} class="h-[28rem] w-full rounded-lg bg-surface"></iframe>
					</Card>
				{/if}
				<Button type="submit" disabled={previewing || preparingScan || !selectedFile} class="rounded-xl px-5 disabled:cursor-wait disabled:opacity-60">
					{$t(previewing ? 'Reading invoice locally…' : 'Preview invoice')}
				</Button>
			</form>

			{#if preview && !reviewOpen}
				<div class="mt-6 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-6">
					<p class="text-sm text-ink-muted">{$t('Check every suggestion. The original file is stored only after confirmation.')}</p>
					<Button onclick={() => (reviewOpen = true)}>{$t('Review invoice details')}</Button>
				</div>
			{/if}
			{#if preview}
				<Modal bind:open={reviewOpen} size="fullscreen" title={$t('Review invoice details')} description={$t('Check every suggestion. The original file is stored only after confirmation.')}>
					{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
					<div class="grid gap-x-8 gap-y-6 {filePreviewUrl ? 'lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]' : ''}">
						{#if filePreviewUrl}
							<Card variant="inset" class="gap-0 p-3 lg:sticky lg:top-0 lg:self-start">
								<iframe title={$t('Invoice preview')} src={filePreviewUrl} class="h-[24rem] w-full rounded-lg bg-surface lg:h-[calc(100dvh-16rem)]"></iframe>
							</Card>
						{/if}
						<form id="receipt-review-form" class="min-w-0 space-y-5" onsubmit={confirmReceipt}>
							<section aria-labelledby="receipt-details-heading" class="space-y-4">
								<h3 id="receipt-details-heading" class="flex items-center gap-3 text-base font-semibold text-ink"><span class="grid size-7 shrink-0 place-items-center rounded-full surface-inset text-sm tabular-nums text-ink-secondary">1</span>{$t('Check details')}</h3>
							<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
				{#if canManageSharing}
					<div class="min-w-0 font-[550]">
						<Label variant="field" for="receipt-visibility" class="block text-sm font-medium text-ink-secondary">{$t('Visibility')}</Label>
						<NativeSelect.Root variant="soft" id="receipt-visibility" bind:value={visibility} class="mt-2"><NativeSelect.Option value="household">{$t('Household')}</NativeSelect.Option><NativeSelect.Option value="private">{$t('Private')}</NativeSelect.Option></NativeSelect.Root>
					</div>
				{/if}
								<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t('Description')}
									<Input variant="soft" bind:value={description} required maxlength={200} class="mt-2" />
								</Label>
								<div class="min-w-0 font-[550]">
									<Label variant="field" for="receipt-merchant" class="block text-sm font-medium text-ink-secondary">{$t('Merchant')}</Label>
									<Input variant="soft" id="receipt-merchant" bind:value={merchant} oninput={() => clearFieldReview('merchant')} maxlength={200} class="mt-2" />
									{@render fieldReview('merchant', merchant)}
								</div>
								<div class="min-w-0 font-[550]">
									<Label variant="field" for="receipt-invoice-number" class="block text-sm font-medium text-ink-secondary">{$t('Invoice number')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span></Label>
									<Input variant="soft" id="receipt-invoice-number" bind:value={invoiceNumber} oninput={() => clearFieldReview('invoice_number')} maxlength={100} class="mt-2" />
									{@render fieldReview('invoice_number', invoiceNumber)}
								</div>
								<div class="min-w-0 font-[550]">
									<Label variant="field" for="receipt-invoice-date" class="block text-sm font-medium text-ink-secondary">{$t('Invoice date')}</Label>
									<Input variant="soft" id="receipt-invoice-date" bind:value={invoiceDate} oninput={() => clearFieldReview('invoice_date')} type="date" required class="mt-2" />
									{@render fieldReview('invoice_date', invoiceDate)}
								</div>
								<div class="min-w-0 font-[550]">
									<Label variant="field" for="receipt-amount" class="block text-sm font-medium text-ink-secondary">{$t('Total amount')}</Label>
									<Input variant="soft" id="receipt-amount" bind:value={amount} oninput={() => { clearFieldReview('amount'); updateReceiptFuelCalculation('amount'); }} required inputmode="decimal" class="mt-2" placeholder={formatDecimalInput('125.00', $numberLocale)} />
									{@render fieldReview('amount', amount)}
								</div>
								<div class="min-w-0 font-[550]">
									<Label variant="field" for="receipt-currency" class="block text-sm font-medium text-ink-secondary">{$t('Currency')}</Label>
									<Input variant="soft" id="receipt-currency" bind:value={currency} oninput={() => clearFieldReview('currency')} required maxlength={3} class="mt-2" placeholder="EUR" />
									{@render fieldReview('currency', currency)}
								</div>
								<div class="min-w-0 font-[550]">
									<Label variant="field" for="receipt-tax-amount" class="block text-sm font-medium text-ink-secondary">{$t('Tax amount')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span></Label>
									<Input variant="soft" id="receipt-tax-amount" bind:value={taxAmount} oninput={() => clearFieldReview('tax_amount')} inputmode="decimal" class="mt-2" placeholder={formatDecimalInput('19.00', $numberLocale)} />
									{@render fieldReview('tax_amount', taxAmount)}
								</div>
							</div>
							</section>
							<section aria-labelledby="receipt-target-heading" class="space-y-4 border-t border-line pt-5">
								<h3 id="receipt-target-heading" class="flex items-center gap-3 text-base font-semibold text-ink"><span class="grid size-7 shrink-0 place-items-center rounded-full surface-inset text-sm tabular-nums text-ink-secondary">2</span>{$t('Choose target')}</h3>
								<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
									<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-entry-type" class="block">{$t('Entry type')}</Label>
										<NativeSelect.Root variant="soft" id="receipt-entry-type" bind:value={targetType} class="mt-2">
											{#each availableTargetOptions as option}<NativeSelect.Option value={option.value}>{$t(option.label)}</NativeSelect.Option>{/each}
										</NativeSelect.Root>
									</div>
									{#if targetType === 'vehicle'}
										<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-entry-vehicle" class="block">{$t('Vehicle')}</Label>
											<NativeSelect.Root variant="soft" id="receipt-entry-vehicle" bind:value={vehicleId} required class="mt-2">
												{#each options.vehicles as vehicle (vehicle.id)}<NativeSelect.Option value={vehicle.id}>{vehicle.name} · {vehicle.make} {vehicle.model}</NativeSelect.Option>{/each}
											</NativeSelect.Root>
										</div>
										<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-entry-vehicle-category" class="block">{$t('Vehicle cost category')}</Label>
											<NativeSelect.Root variant="soft" id="receipt-entry-vehicle-category" bind:value={vehicleCategory} required class="mt-2">
												{#each vehicleCostCategories as category (category.value)}<NativeSelect.Option value={category.value}>{$t(category.label)}</NativeSelect.Option>{/each}
											</NativeSelect.Root>
										</div>
									{/if}
								</div>
			{#if showFuelFields && (targetType !== 'vehicle' || vehicleCategory === 'fuel')}
								<fieldset class="rounded-xl border border-line bg-page p-4">
									<legend class="px-2 text-sm font-semibold text-ink-secondary">{$t('Fuel details')}</legend>
									<p class="mb-3 text-xs leading-5 text-ink-muted">{$t('Review liters and unit price before saving. Odometer is optional.')}</p>
									<div class="grid gap-4 sm:grid-cols-3">
										<div class="min-w-0">
										<Label variant="field" for="receipt-fuel-liters" class="block text-sm font-medium text-ink-secondary">{$t('Fuel quantity (liters)')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span></Label>
										<Input variant="soft" id="receipt-fuel-liters" bind:value={fuelLiters} oninput={() => { clearFieldReview('fuel_liters'); updateReceiptFuelCalculation('fuel_liters'); }} type="text" inputmode="decimal" class="mt-2" />
										{@render fieldReview('fuel_liters', fuelLiters)}
										</div>
										<div class="min-w-0">
										<Label variant="field" for="receipt-fuel-unit-price" class="block text-sm font-medium text-ink-secondary">{$t('Price per liter')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span></Label>
										<Input variant="soft" id="receipt-fuel-unit-price" bind:value={fuelUnitPrice} oninput={() => { clearFieldReview('fuel_unit_price'); updateReceiptFuelCalculation('fuel_unit_price'); }} type="text" inputmode="decimal" class="mt-2" />
										{@render fieldReview('fuel_unit_price', fuelUnitPrice)}
										</div>
										<div class="min-w-0">
										<Label variant="field" for="receipt-fuel-odometer-value" class="block text-sm font-medium text-ink-secondary">{$t('Odometer reading')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span></Label>
										<Input variant="soft" id="receipt-fuel-odometer-value" bind:value={fuelOdometerValue} oninput={() => clearFieldReview('fuel_odometer_value')} type="text" inputmode="decimal" class="mt-2" />
										{@render fieldReview('fuel_odometer_value', fuelOdometerValue)}
										</div>
									</div>
									{#if targetType === 'vehicle' && vehicleCategory === 'fuel'}<div class="mt-3 flex items-start gap-2 text-sm text-ink-secondary"><Checkbox id="receipt-fuel-full-tank" bind:checked={fuelFullTank} class="mt-1" /><Label variant="field" for="receipt-fuel-full-tank" class="block"><span class="font-medium">{$t('Full tank')}</span><span class="mt-1 block text-xs leading-5 text-ink-muted">{$t('Mark only after filling the tank completely. Consumption compares consecutive full refuels with odometer readings.')}</span></Label></div>{/if}
									{#if calculatedFuelField}<Alert variant="plain" class="mt-3 text-xs text-ink-muted" role="status">{$t('Calculated from the other two values.')}</Alert>{/if}
									{#if fuelCalculatedTotal !== null && currency.length === 3}
										<p class="mt-3 text-sm text-ink-secondary">{$t('Quantity × unit price')}: {formatCurrency(fuelCalculatedTotal, currency)}</p>
										{#if amount && currencyAmountsDiffer(fuelCalculatedTotal, canonicalizeDecimalInput(amount, $numberLocale), $numberLocale)}<Alert variant="warning" role="status" class="mt-2 rounded-lg border-warning/30 bg-warning/5 p-3 text-xs">{$t('This calculation differs from the invoice total; check for fees or discounts.')}</Alert>{/if}
									{/if}
								</fieldset>
							{/if}
			{#if targetType === 'vehicle' && vehicleCategory === 'charging'}
				<fieldset class="rounded-xl border border-line bg-page p-4">
					<legend class="px-2 text-sm font-semibold text-ink-secondary">{$t('Charging details')}</legend>
					<p class="mb-3 text-xs leading-5 text-ink-muted">{$t('Enter energy for the charging record. Price per kWh can be calculated from the invoice total.')}</p>
					<div class="grid gap-4 sm:grid-cols-3">
						<Label variant="field" for="receipt-charging-kwh" class="block text-sm font-medium text-ink-secondary">{$t('Energy (kWh)')}<Input variant="soft" id="receipt-charging-kwh" bind:value={chargingKwh} required type="text" inputmode="decimal" class="mt-2" /></Label>
						<Label variant="field" for="receipt-charging-unit-price" class="block text-sm font-medium text-ink-secondary">{$t('Price per kWh')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span><Input variant="soft" id="receipt-charging-unit-price" bind:value={chargingUnitPrice} type="text" inputmode="decimal" class="mt-2" /></Label>
						<Label variant="field" for="receipt-charging-odometer" class="block text-sm font-medium text-ink-secondary">{$t('Odometer reading')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span><Input variant="soft" id="receipt-charging-odometer" bind:value={chargingOdometerValue} type="text" inputmode="decimal" class="mt-2" /></Label>
						<div class="block text-sm font-medium text-ink-secondary"><Label variant="field" for="receipt-charging-type">{$t('Charger type')}</Label><NativeSelect.Root variant="soft" id="receipt-charging-type" bind:value={chargingChargerType} required class="mt-2 w-full"><NativeSelect.Option value="home">{$t('Home charger')}</NativeSelect.Option><NativeSelect.Option value="ac">{$t('AC')}</NativeSelect.Option><NativeSelect.Option value="dc">{$t('DC')}</NativeSelect.Option></NativeSelect.Root></div>
						<Label variant="field" for="receipt-charging-start-soc" class="block text-sm font-medium text-ink-secondary">{$t('Start state of charge (%)')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span><Input variant="soft" id="receipt-charging-start-soc" bind:value={chargingStartSoc} type="number" min="0" max="100" step="1" class="mt-2" /></Label>
						<Label variant="field" for="receipt-charging-end-soc" class="block text-sm font-medium text-ink-secondary">{$t('End state of charge (%)')} <span class="font-normal text-ink-subtle">{$t('Optional')}</span><Input variant="soft" id="receipt-charging-end-soc" bind:value={chargingEndSoc} type="number" min="0" max="100" step="1" class="mt-2" /></Label>
					</div>
					<div class="mt-3 flex items-start gap-2 text-sm text-ink-secondary"><Checkbox id="receipt-charging-full" bind:checked={chargingFullCharge} class="mt-1" /><Label variant="field" for="receipt-charging-full" class="block"><span class="font-medium">{$t('Full charge')}</span></Label></div>
				</fieldset>
			{/if}
			</section>
			<section aria-labelledby="receipt-confirm-heading" class="space-y-4 border-t border-line pt-5">
				<h3 id="receipt-confirm-heading" class="flex items-center gap-3 text-base font-semibold text-ink"><span class="grid size-7 shrink-0 place-items-center rounded-full surface-inset text-sm tabular-nums text-ink-secondary">3</span>{$t('Confirm')}</h3>
				<dl class="grid gap-3 rounded-xl surface-inset p-4 sm:grid-cols-2">
					<div><dt class="text-xs text-ink-muted">{$t('Merchant')}</dt><dd class="mt-1 break-words text-sm font-medium text-ink">{merchant || $t('Invoice')}</dd></div>
					<div><dt class="text-xs text-ink-muted">{$t('Invoice date')}</dt><dd class="mt-1 text-sm tabular-nums text-ink">{invoiceDate ? formatDate(invoiceDate) : '—'}</dd></div>
					<div><dt class="text-xs text-ink-muted">{$t('Total amount')}</dt><dd class="mt-1 text-lg font-semibold tabular-nums text-ink">{formatCurrency(amount, currency)}</dd></div>
					<div><dt class="text-xs text-ink-muted">{$t('Target')}</dt><dd class="mt-1 text-sm text-ink">{$t(targetType === 'archive' ? 'Save to archive only' : 'Vehicle cost')}{#if targetType === 'vehicle' && vehicleId}{' · '}{options.vehicles.find((vehicle) => String(vehicle.id) === vehicleId)?.name ?? ''}{/if}</dd></div>
				</dl>
				<p class="text-sm leading-5 text-ink-muted">{$t('Review or correct each highlighted field before saving the receipt.')}</p>
							{#if duplicateMatches.length > 0}
								<Alert variant="warning" class="block border-warning/40 p-4" role="status">
									<h4 class="font-semibold text-warning">{$t('Possible duplicate receipts')}</h4>
									<ul class="mt-2 space-y-1 text-sm text-warning/90">{#each duplicateMatches as duplicate (duplicate.id)}<li>{duplicate.merchant ?? $t('Invoice')} · {formatDate(duplicate.invoice_date)} · {formatCurrency(duplicate.amount, duplicate.currency)} ({$t(duplicate.reasons.includes('identical_file') ? 'Identical file' : duplicate.reasons.includes('merchant_invoice_number') ? 'Same merchant and invoice number' : 'Same merchant, date and total')})</li>{/each}</ul>
									<div class="mt-3 flex items-start gap-2 text-sm text-warning"><Checkbox id="receipt-duplicate-acknowledgment" bind:checked={duplicateAcknowledged} class="mt-0.5" /><Label variant="field" for="receipt-duplicate-acknowledgment" class="block font-normal! text-warning!">{$t('I reviewed the warning and want to save this receipt anyway.')}</Label></div>
								</Alert>
							{/if}
							</section>
						</form>
					</div>
					{#snippet footer()}
						<p class="mr-auto hidden text-xs leading-5 text-ink-subtle md:block">{$t('OCR runs locally. Nothing is sent to an external provider.')}</p>
						<Button size="medium" variant="ghost" type="button" onclick={() => (reviewOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
						<Button type="submit" form="receipt-review-form" disabled={!canConfirm}>{$t(confirming ? 'Saving receipt…' : targetType === 'archive' ? 'Confirm and save receipt' : 'Confirm and create entry')}</Button>
					{/snippet}
				</Modal>
			{/if}
		</Card>
	{:else}
		<Card as="section" variant="warning" class="p-5" aria-labelledby="receipt-access-heading">
			<h2 id="receipt-access-heading" class="font-semibold text-warning">{$t('Receipt creation access is required.')}</h2>
			<p class="mt-2 text-sm leading-6 text-warning/75">{$t('Ask a household administrator to enable Receipts and give your account permission to create receipts.')}</p>
		</Card>
	{/if}
	{/snippet}

	{#if canView}
		<Card as="section" variant="surface" class="overflow-hidden" aria-labelledby="saved-receipts-heading">
			<div class="px-4 pt-4 sm:px-6 sm:pt-6">
				<div>
					<h2 id="saved-receipts-heading" class="text-xl font-semibold text-ink">{$t('Receipt archive')}</h2>
					<p class="mt-1 text-sm text-ink-muted">{$t('Private and household-shared receipts you can view are listed here.')}</p>
				</div>
			</div>
			{#if receiptError}<Alert variant="error" role="alert" class="mx-4 mt-4 border-danger/30 bg-danger/10 p-4 sm:mx-6">{receiptError}</Alert>{/if}
				{#if pagination.total > 0 || hasReceiptFilters}
					<div class="mt-4 space-y-3 px-4 sm:px-6">
						<form class="flex flex-wrap items-end gap-2" onsubmit={applyReceiptFilters} aria-label={$t('Search receipts')}>
							<Label variant="field" class="block min-w-48 flex-1">{$t('Search merchant or invoice number')}
								<Input variant="soft" bind:value={receiptSearch} type="search" maxlength={100} class="mt-2 text-sm max-sm:text-base" />
							</Label>
							<Button type="submit" size="small" disabled={loading}>{$t('Search')}</Button>
						</form>
						<div class="flex flex-wrap items-center gap-2" role="group" aria-label={$t('Quick filters')}>
							<Button type="button" size="small" variant={quickFilter === 'month' ? 'primary' : 'secondary'} aria-pressed={quickFilter === 'month'} onclick={() => applyQuickFilter('month')}>{$t('This month')}</Button>
							<Button type="button" size="small" variant={quickFilter === 'linked' ? 'primary' : 'secondary'} aria-pressed={quickFilter === 'linked'} onclick={() => applyQuickFilter('linked')}>{$t('Linked')}</Button>
							<Button type="button" size="small" variant={quickFilter === 'unlinked' ? 'primary' : 'secondary'} aria-pressed={quickFilter === 'unlinked'} onclick={() => applyQuickFilter('unlinked')}>{$t('Unlinked')}</Button>
								{#if preview && !reviewOpen}<Button type="button" size="small" variant="secondary" onclick={resumeReceiptReview}>{$t('Needs review')}</Button>{/if}
						</div>
						<Disclosure summary="More filters" hint={$t('Receipts found') + ': ' + formatNumber(pagination.total)} defaultOpen={false}>
			<form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" onsubmit={applyReceiptFilters} aria-label={$t('Filter receipts')}>
				<Label variant="field" class="block gap-0">{$t('Invoice date from')}
					<Input variant="soft" bind:value={dateFrom} type="date" class="mt-2 text-sm max-sm:text-base" />
				</Label>
				<Label variant="field" class="block gap-0">{$t('Invoice date to')}
					<Input variant="soft" bind:value={dateTo} type="date" class="mt-2 text-sm max-sm:text-base" />
				</Label>
				<Label variant="field" class="block gap-0">{$t('Minimum amount')}
					<Input variant="soft" bind:value={minAmount} inputmode="decimal" class="mt-2 text-sm max-sm:text-base" />
				</Label>
				<Label variant="field" class="block gap-0">{$t('Maximum amount')}
					<Input variant="soft" bind:value={maxAmount} inputmode="decimal" class="mt-2 text-sm max-sm:text-base" />
				</Label>
				<Label variant="field" class="block gap-0">{$t('Currency')}
					<NativeSelect.Root variant="soft" bind:value={currencyFilter} required={Boolean(minAmount || maxAmount)} class="mt-2">
						<NativeSelect.Option value="">{$t('All currencies')}</NativeSelect.Option>
						{#each currencies as receiptCurrency (receiptCurrency)}
							<NativeSelect.Option value={receiptCurrency}>{receiptCurrency}</NativeSelect.Option>
						{/each}
					</NativeSelect.Root>
				</Label>
				<Label variant="field" class="block gap-0">{$t('Target')}
					<NativeSelect.Root variant="soft" bind:value={targetFilter} class="mt-2">
						<NativeSelect.Option value="">{$t('All targets')}</NativeSelect.Option>
						<NativeSelect.Option value="archive">{$t('Archived only')}</NativeSelect.Option>
						<NativeSelect.Option value="vehicle">{$t('Vehicle cost')}</NativeSelect.Option>
					</NativeSelect.Root>
				</Label>
				<Label variant="field" class="block gap-0">{$t('Category')}
					<NativeSelect.Root variant="soft" bind:value={categoryFilter} class="mt-2">
						<NativeSelect.Option value="">{$t('All categories')}</NativeSelect.Option>
						{#each categoryFilters as option (option.value)}<NativeSelect.Option value={option.value}>{categoryFilterLabel(option)}</NativeSelect.Option>{/each}
					</NativeSelect.Root>
				</Label>
				<Label variant="field" class="block gap-0">{$t('Sharing status')}
					<NativeSelect.Root variant="soft" bind:value={sharingStatusFilter} class="mt-2">
						<NativeSelect.Option value="">{$t('All sharing states')}</NativeSelect.Option>
						<NativeSelect.Option value="private">{$t('Private')}</NativeSelect.Option>
						<NativeSelect.Option value="shared">{$t('Shared with household')}</NativeSelect.Option>
					</NativeSelect.Root>
				</Label>
				<div class="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-4">
					<Button type="submit" size="small" disabled={loading}>{$t('Apply filters')}</Button>
					<Button type="button" variant="secondary" size="small" onclick={clearReceiptFilters} disabled={loading}>{$t('Clear filters')}</Button>
					<span class="ml-auto text-sm text-ink-muted">{$t('Receipts found')}: {formatNumber(pagination.total)}</span>
				</div>
				</form>
						</Disclosure>
					</div>
				{/if}
					{#if pagination.total === 0 && !hasReceiptFilters && preview && !reviewOpen}
						<div class="mt-5 px-4 sm:px-6" role="group" aria-label={$t('Quick filters')}>
							<Button type="button" size="small" variant="secondary" onclick={resumeReceiptReview}>{$t('Needs review')}</Button>
						</div>
					{/if}
			{#if loading}
				<Skeleton variant="list" label={$t('Loading receipts…')} class="mx-4 mb-4 mt-5 w-auto sm:mx-6 sm:mb-6" />
			{:else if loadError}
				<ErrorState class="mx-4 mb-4 mt-5 w-auto sm:mx-6 sm:mb-6" message={loadError} retry={() => void loadReceipts()} />
			{:else if receipts.length === 0}
				<EmptyState title={hasReceiptFilters ? 'No receipts match those filters.' : 'No receipts have been saved yet.'} class="mx-4 mb-4 mt-5 w-auto sm:mx-6 sm:mb-6" />
			{:else}
			<ol class="mt-4 divide-y divide-line border-t border-line px-4 sm:px-6">
				{#each receipts as receipt (receipt.id)}
					<li class="min-w-0 py-4 sm:py-5">
						<ReceiptArchiveSummary {receipt} />
						{#if receipt.linked_expense}<p class="mt-3 text-sm text-ink-secondary">{$t('Linked expense')}: {formatCurrency(receipt.linked_expense.amount, receipt.linked_expense.currency)} · {formatDate(receipt.linked_expense.date)} · {receipt.linked_expense.category ?? $t('Uncategorized')}</p>{/if}
						{#if receipt.invoice_number}<p class="mt-2 text-xs text-ink-subtle">{$t('Invoice number')}: {receipt.invoice_number}</p>{/if}
						{#if receipt.fuel_liters && receipt.fuel_unit_price}<p class="mt-2 text-xs text-ink-muted">{formatMeasurement(receipt.fuel_liters, 'L')} {$t('liters')} × {formatUnitPrice(receipt.fuel_unit_price, receipt.currency)}/{$t('liter')}{#if receipt.fuel_odometer_value}{' · '}{$t('Odometer reading')}: {formatMeasurement(receipt.fuel_odometer_value)}{/if}{#if receipt.fuel_full_tank}{' · '}{$t('Full tank')}{/if}</p>{/if}
						<div class="mt-3 flex items-center justify-between gap-2">
							<a href={'/api/receipts/' + receipt.id + '/preview'} target="_blank" rel="noopener noreferrer" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-surface-subtle px-3 text-sm font-medium text-accent-ink hover:bg-line/60">{$t('Preview document')}</a>
							<DropdownMenu.Root>
								<DropdownMenu.Trigger>
									{#snippet child({ props })}<Button {...props} type="button" size="small" variant="ghost" aria-label={$t('Actions for {name}', { name: receipt.merchant ?? $t('Invoice') })} title={$t('Actions for {name}', { name: receipt.merchant ?? $t('Invoice') })} class="size-11 min-h-11 min-w-11 p-0"><MoreHorizontal class="size-4" aria-hidden="true" /></Button>{/snippet}
								</DropdownMenu.Trigger>
								<DropdownMenu.Content variant="chrome" align="end" sideOffset={4} class="min-w-64">
									<DropdownMenu.Item>
										{#snippet child({ props })}<a {...props} href={receipt.file_url} download>{$t('Download original')}</a>{/snippet}
									</DropdownMenu.Item>
									{#if canEdit && receipt.is_owner && !receipt.target_linked && options.vehicles_available}
										<DropdownMenu.Item onSelect={() => void openTargetAction(receipt, 'link', 'vehicle')}>{$t('Link to existing entry')}</DropdownMenu.Item>
										<DropdownMenu.Item onSelect={() => void openTargetAction(receipt, 'create', 'vehicle')}>{$t('Create vehicle cost')}</DropdownMenu.Item>
									{/if}
									{#if canManageSharing && receipt.is_owner}
										<DropdownMenu.Item disabled={sharingId === receipt.id} onSelect={() => void updateReceiptSharing(receipt)}>{$t(sharingId === receipt.id ? 'Updating sharing…' : receipt.shared_with_household ? 'Stop sharing' : 'Share with household')}</DropdownMenu.Item>
									{/if}
									{#if canEdit && receipt.is_owner}
										<DropdownMenu.Item variant="destructive" disabled={deletingId === receipt.id} onSelect={() => void deleteReceipt(receipt)}>{$t(deletingId === receipt.id ? 'Deleting…' : ACTION_LABELS.delete)}</DropdownMenu.Item>
									{/if}
								</DropdownMenu.Content>
							</DropdownMenu.Root>
						</div>
						{#if targetLinkReceiptId === receipt.id}
							<form class="mt-4 grid gap-3 border-t border-line pt-4" onsubmit={(event) => { event.preventDefault(); void (targetActionMode === 'link' ? saveReceiptTarget() : createReceiptTarget()); }}>
								<div class="flex flex-wrap items-end gap-3">
									<div class="block min-w-48 flex-1 text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-link-type" class="block">{$t('Target type')}</Label>
									<NativeSelect.Root variant="soft" id="receipt-link-type" bind:value={linkTargetType} onchange={() => { targetRecordId = ''; void loadTargetOptions(); }} class="mt-2"><NativeSelect.Option value="vehicle">{$t('Vehicle cost')}</NativeSelect.Option></NativeSelect.Root>
									</div>
									{#if targetActionMode === 'link'}
										<Label variant="field" class="block min-w-48 flex-[2] text-sm font-medium text-ink-secondary">{$t('Search targets')}
											<Input variant="soft" bind:value={linkSearch} oninput={() => { targetRecordId = ''; }} class="mt-2" />
										</Label>
										<Button type="button" onclick={() => void loadTargetOptions()} disabled={targetOptionsLoading} variant="secondary" size="small" class="min-h-10">{$t('Search')}</Button>
									{/if}
								</div>
								{#if targetActionMode === 'link'}
									<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-link-record" class="block">{$t('Existing entry')}</Label>
										{#if targetOptionsLoading}
											<Skeleton variant="line" label={$t('Loading records…')} class="mt-2" />
										{:else if targetOptionsError}
											<ErrorState message={targetOptionsError} retry={() => void loadTargetOptions()} class="mt-2" />
										{/if}
										<NativeSelect.Root variant="soft" id="receipt-link-record" bind:value={targetRecordId} required disabled={targetOptionsLoading || targetMatches.length === 0} class="mt-2"><NativeSelect.Option value="">{$t(targetOptionsLoading ? 'Loading…' : 'No matching entries')}</NativeSelect.Option>{#each targetMatches as target (target.id)}<NativeSelect.Option value={target.id}>{target.label}</NativeSelect.Option>{/each}</NativeSelect.Root>
									</div>
								{:else}
									<div class="grid gap-3 sm:grid-cols-2">
										<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-link-vehicle" class="block">{$t('Vehicle')}</Label>
											<NativeSelect.Root variant="soft" id="receipt-link-vehicle" bind:value={targetVehicleId} required disabled={targetCreateVehicles.length === 0} class="mt-2">{#each targetCreateVehicles as vehicle (vehicle.id)}<NativeSelect.Option value={vehicle.id}>{vehicle.name} · {vehicle.make} {vehicle.model}</NativeSelect.Option>{/each}</NativeSelect.Root>
										</div>
										<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="receipt-link-vehicle-category" class="block">{$t('Vehicle cost category')}</Label>
											<NativeSelect.Root variant="soft" id="receipt-link-vehicle-category" bind:value={targetVehicleCategory} class="mt-2">{#each vehicleCostCategories as category (category.value)}<NativeSelect.Option value={category.value}>{$t(category.label)}</NativeSelect.Option>{/each}</NativeSelect.Root>
										</div>
									</div>
								{/if}
								<div class="flex flex-wrap gap-2">
									<Button variant="primary" type="submit" disabled={targetActionBusy || targetOptionsLoading || (targetActionMode === 'link' ? !targetRecordId : !targetVehicleId)} size="medium">{$t(targetActionBusy ? 'Saving…' : targetActionMode === 'link' ? ACTION_LABELS.add : ACTION_LABELS.create)}</Button>
									<Button type="button" onclick={() => { targetLinkReceiptId = null; targetActionMode = null; }} variant="ghost" size="medium">{$t(ACTION_LABELS.cancel)}</Button>
								</div>
							</form>
						{/if}
					</li>
				{/each}
			</ol>
			{/if}
			{#if pagination.last_page > 1}
				<div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
					<p class="text-sm text-ink-muted">{$t('Page')} {formatNumber(pagination.current_page)} {$t('of')} {formatNumber(pagination.last_page)}</p>
					<div class="flex gap-2">
						<Button size="small" type="button" variant="secondary" onclick={() => changeReceiptPage(receiptPage - 1)} disabled={loading || receiptPage <= 1} class="min-h-10">{$t('Previous')}</Button>
						<Button size="small" type="button" variant="secondary" onclick={() => changeReceiptPage(receiptPage + 1)} disabled={loading || receiptPage >= pagination.last_page} class="min-h-10">{$t('Next')}</Button>
					</div>
				</div>
			{/if}
		</Card>
	{/if}
	{@render uploadSection()}
</section>
