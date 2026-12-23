<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import RowActions from '#lib/ui/RowActions.svelte';
	import { chartTip } from '#lib/ui/chart-tip';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import Markdown from '#lib/ui/Markdown.svelte';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import VehicleFormField from '#lib/ui/VehicleFormField.svelte';
	import VehicleFormGrid from '#lib/ui/VehicleFormGrid.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import RecordTabs from '#lib/ui/RecordTabs.svelte';
	import * as Tabs from '#lib/components/ui/tabs/index.js';
	import BackLink from '#lib/ui/BackLink.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { t, visibilityLabel } from '#lib/i18n';
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Button from '#lib/ui/Button.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
import { MoreHorizontal, Plus } from '@lucide/svelte';
import { recordTabUrl } from '#lib/ui/record-tabs';
	import { canonicalizeDecimalInput, formatDecimalInput, formatMeasurement, formatCurrency, formatNumber, formatQuantityInput, formatUnitPrice } from '#lib/number-format';
	import { calculateMissingFuelValue, type FuelCalculationField } from '#lib/vehicle-fuel';
	import { CHARGING_DETAIL_SEPARATOR, calculateMissingChargingValue, chargingCostDetailParts, type ChargingCalculationField } from '#lib/vehicle-charging';
	import { vehicleCostCategoryEntries, type VehicleCostSummary } from '#lib/vehicle-cost-summary';
	import { defaultCurrency, formatDate, formatDateTime, numberLocale, uiLanguage } from '#lib/i18n';
	import { vehicleCostCategories, vehicleFuelTypes, vehicleDistanceChartPoints, vehiclePeriods, type Vehicle, type VehicleCost, type VehicleDistanceTrend, type VehicleInsurancePolicy, type VehicleMaintenanceRecord, type VehicleOdometerReading, type VehicleOdometerRevision, type VehicleResponse } from '#lib/vehicles';
	import type { UtilityMeter } from '#lib/utilities';
	import type { UtilityTariff } from '#lib/utility-tariffs';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const vehicleId = $derived(Number(page.params.vehicleId));
	const odometerRequested = $derived(page.url.searchParams.get('new') === 'odometer');
	const access = $derived(shell.modules.find((module) => module.key === 'vehicles'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canEdit = $derived(access?.capabilities.edit ?? false);
	const canManage = $derived(access?.capabilities.manage ?? false);
	const canViewUtilities = $derived(shell.modules.find((module) => module.key === 'utilities')?.capabilities.view ?? false);
	const vehicleTabs = [
		{ value: 'overview', label: 'Overview' },
		{ value: 'odometer', label: 'Odometer' },
		{ value: 'maintenance', label: 'Maintenance' },
		{ value: 'insurance', label: 'Insurance' },
		{ value: 'costs', label: 'Costs' }
	];

	let vehicle = $state<Vehicle | null>(null);
	let distanceTrend = $state<VehicleDistanceTrend | null>(null);
	let costSummary = $state<VehicleCostSummary | null>(null);
	let costSummaryYear = $state(String(new Date().getFullYear()));
	let costSummaryLoading = $state(false);
	let costSummaryError = $state(false);
	let odometerReadings = $state<VehicleOdometerReading[]>([]);
	let hasMoreOdometerReadings = $state(false);
	let loadingMoreOdometerReadings = $state(false);
	let maintenanceRecords = $state<VehicleMaintenanceRecord[]>([]);
	let insurancePolicies = $state<VehicleInsurancePolicy[]>([]);
	let costs = $state<VehicleCost[]>([]);
	let moreHistory = $state({ maintenance: false, insurance: false, costs: false });
	let loadingHistory = $state({ maintenance: false, insurance: false, costs: false });
	let loading = $state(true);
	let saving = $state(false);
	let correcting = $state(false);
	let vehicleModalOpen = $state(false);
	let odometerModalOpen = $state(false);
	let correctionModalOpen = $state(false);
	let maintenanceModalOpen = $state(false);
	let insuranceModalOpen = $state(false);
	let costModalOpen = $state(false);
	let editingCostId = $state<number | null>(null);
	let loadError = $state('');
	let moreOdometerError = $state('');
	let error = $state('');
	let message = $state('');
	let deleteTarget = $state<{ id: number; type: 'odometer' | 'maintenance' | 'insurance' | 'costs' } | null>(null);
	let deleteOpen = $state(false);
	let deleting = $state(false);
	let vehicleName = $state('');
	let make = $state('');
	let model = $state('');
	let modelYear = $state('');
	let fuelType = $state('petrol');
	const fuelLabel = (value: string) => vehicleFuelTypes.find((fuel) => fuel.value === value)?.label ?? value;
	let odometerUnit = $state<'km' | 'mi'>('km');
	let description = $state('');
	let readingDate = $state(localDate());
	let readingValue = $state('');
	let readingNote = $state('');
	let editingReadingId = $state<number | null>(null);
	let correctionDate = $state('');
	let correctionValue = $state('');
	let correctionNote = $state('');
	let correctionReason = $state('');
	let revisionsByReading = $state<Record<number, VehicleOdometerRevision[]>>({});
	let revisionsLoading = $state<number | null>(null);
	let revisionErrors = $state<Record<number, boolean>>({});
	let maintenanceTitle = $state('');
	let maintenanceType = $state('service');
	let maintenanceDate = $state(localDate());
	let maintenanceNextDueDate = $state('');
	let maintenanceOdometer = $state('');
	let maintenanceNote = $state('');
	let insuranceProvider = $state('');
	let insuranceCoverage = $state('comprehensive');
	let insuranceFrom = $state(localDate());
	let insuranceUntil = $state('');
	let insuranceNote = $state('');
	let costCategory = $state('fuel');
	let costAmount = $state('');
	let costCurrency = $state($defaultCurrency);
	let costFuelLiters = $state('');
	let costFuelUnitPrice = $state('');
	let costFuelOdometer = $state('');
	let costFuelFullTank = $state(false);
	let costCalculatedFuelField = $state<FuelCalculationField | null>(null);
	let costChargingKwh = $state('');
	let costChargingUnitPrice = $state('');
	let costChargingOdometer = $state('');
	let costChargingChargerType = $state<'home' | 'ac' | 'dc'>('ac');
	let costChargingStartSoc = $state('');
	let costChargingEndSoc = $state('');
	let costChargingFull = $state(false);
	let costChargingLocation = $state('');
	let costCalculatedChargingField = $state<ChargingCalculationField | null>(null);
	let costPeriodStart = $state(localDate());
	let costPeriodEnd = $state('');
	let costPeriod = $state<'once' | 'monthly' | 'quarterly' | 'yearly'>('once');
	let costDescription = $state('');
	let costInvoiceFile = $state<File | null>(null);
	let removeCostInvoice = $state(false);
	let costInvoiceInput = $state<HTMLInputElement | null>(null);
	let homeTariffMeters = $state<UtilityMeter[]>([]);
	let homeTariffMeterId = $state('');

	const chartPoints = $derived(distanceTrend ? vehicleDistanceChartPoints(distanceTrend, $numberLocale) : []);
	const availableCostCategories = $derived(vehicleCostCategories.filter((category) => category.value !== 'charging' || vehicle?.fuel_type === 'electric' || vehicle?.fuel_type === 'hybrid').filter((category) => category.value !== 'fuel' || vehicle?.fuel_type !== 'electric'));
	const chartMaximum = $derived(Math.max(1, ...chartPoints.map((point) => Number(point.distance))));
	const projectionLinePoints = $derived(chartPoints.slice(Math.max(0, (distanceTrend?.months.length ?? 0) - 1)).map((point, offset) => {
		const index = Math.max(0, (distanceTrend?.months.length ?? 0) - 1) + offset;
		return `${chartX(index)},${chartY(point.distance)}`;
	}).join(' '));
	let latestOdometer = $state<VehicleResponse['latest_odometer']>(null);
	let activeInsuranceCount = $state(0);

	$effect(() => {
		if (!shell.loading) void loadVehicle();
	});

	$effect(() => {
		if (!shell.loading && canView && canViewUtilities) void loadHomeTariffMeters();
	});

	async function loadHomeTariffMeters(): Promise<void> {
		try {
			const response = await fetch('/api/utilities/meters', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.ok) {
				const result = (await response.json()) as { meters?: UtilityMeter[] };
				homeTariffMeters = (result.meters ?? []).filter((item) => item.unit === 'kWh');
			}
		} catch { homeTariffMeters = []; }
	}

	async function applyHomeTariff(): Promise<void> {
		const id = Number(homeTariffMeterId);
		if (!canViewUtilities || !canView || !Number.isInteger(id) || id < 1) return;
		try {
			const response = await fetch(`/api/utilities/meters/${id}/tariffs`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (!response.ok) return;
			const result = (await response.json()) as { tariffs?: UtilityTariff[] };
			const tariff = (result.tariffs ?? []).filter((item) => item.valid_from <= costPeriodStart).at(-1);
			if (tariff) {
				costChargingUnitPrice = formatDecimalInput(tariff.unit_price, $numberLocale);
				updateCostChargingCalculation('charging_unit_price');
			}
		} catch {}
	}

	$effect(() => {
		if (!odometerRequested || !canCreate || !vehicle) return;
		void (async () => {
			const url = recordTabUrl(clearQuickCreateFromUrl(page.url), 'odometer');
			await goto(url, { replaceState: true });
			odometerModalOpen = true;
		})();
	});

	async function openVehicleCreate(kind: 'odometer' | 'maintenance' | 'insurance' | 'costs'): Promise<void> {
		const tab = kind === 'odometer' ? 'odometer' : kind;
		await goto(recordTabUrl(page.url, tab), { replaceState: true });
		if (kind === 'odometer') odometerModalOpen = true;
		else if (kind === 'maintenance') maintenanceModalOpen = true;
		else if (kind === 'insurance') insuranceModalOpen = true;
		else beginCreateCost();
	}

	async function openVehicleEdit(): Promise<void> {
		await goto(recordTabUrl(page.url, 'overview'), { replaceState: true });
		vehicleModalOpen = true;
	}

	function localDate(): string {
		const date = new Date();
		return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
	}

	function chartX(index: number): number {
		return 46 + index * (628 / 14);
	}

	function chartY(distance: string): number {
		return 154 - Number(distance) / chartMaximum * 112;
	}

	async function loadVehicle(): Promise<void> {
		loading = true; loadError = '';
		if (!canView || !Number.isInteger(vehicleId) || vehicleId < 1) {
			vehicle = null; distanceTrend = null; odometerReadings = []; hasMoreOdometerReadings = false; maintenanceRecords = []; insurancePolicies = []; costs = []; moreHistory = { maintenance: false, insurance: false, costs: false }; activeInsuranceCount = 0; loading = false; return;
		}
		try {
			const response = await fetch(`/api/vehicles/${vehicleId}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as VehicleResponse;
			if (!response.ok || !result.vehicle) throw new Error(result.message ?? 'This vehicle is unavailable or you do not have access.');
			vehicle = result.vehicle;
			void loadCostSummary();
			distanceTrend = result.distance_trend ?? null;
			latestOdometer = result.latest_odometer ?? null;
			activeInsuranceCount = result.active_insurance_count ?? 0;
			odometerReadings = result.odometer_readings ?? [];
			hasMoreOdometerReadings = result.has_more_odometer_readings ?? false;
			maintenanceRecords = result.maintenance_records ?? [];
			insurancePolicies = result.insurance_policies ?? [];
			costs = result.costs ?? [];
			moreHistory = {
				maintenance: result.has_more_maintenance_records ?? false,
				insurance: result.has_more_insurance_policies ?? false,
				costs: result.has_more_costs ?? false
			};
			vehicleName = vehicle.name; make = vehicle.make; model = vehicle.model;
			modelYear = vehicle.model_year === null ? '' : String(vehicle.model_year);
			fuelType = vehicle.fuel_type; odometerUnit = vehicle.odometer_unit; description = vehicle.description ?? '';
		} catch {
			loadError = 'The vehicle could not be loaded. Check your connection and try again.';
		} finally { loading = false; }
	}

	async function loadCostSummary(): Promise<void> {
		costSummaryLoading = true;
		costSummaryError = false;
		try {
			const response = await fetch(`/api/vehicles/${vehicleId}/cost-summary?year=${encodeURIComponent(costSummaryYear)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			const result = (await response.json()) as VehicleCostSummary & ApiResponse;
			if (!response.ok) throw new Error(result.message ?? 'Cost summary unavailable.');
			costSummary = result;
		} catch {
			costSummaryError = true;
			costSummary = null;
		} finally {
			costSummaryLoading = false;
		}
	}

	async function loadMoreOdometerReadings(): Promise<void> {
		const oldestReading = odometerReadings.find((entry) => (entry.source ?? 'odometer') === 'odometer');
		if (!oldestReading || !hasMoreOdometerReadings || loadingMoreOdometerReadings) return;
		loadingMoreOdometerReadings = true;
		moreOdometerError = '';
		try {
			const cursor = new URLSearchParams({
				limit: '5',
				before_reading_date: oldestReading.reading_date,
				before_id: String(oldestReading.id)
			});
			const response = await fetch(`/api/vehicles/${vehicleId}/odometer-readings?${cursor.toString()}`, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as VehicleResponse;
			if (!response.ok) throw new Error(result.message ?? 'Older odometer readings could not be loaded.');
			odometerReadings = [...(result.odometer_readings ?? []), ...odometerReadings];
			hasMoreOdometerReadings = result.has_more_odometer_readings ?? false;
		} catch {
			moreOdometerError = 'Older odometer readings could not be loaded. Check your connection and try again.';
		} finally {
			loadingMoreOdometerReadings = false;
		}
	}

	type VehicleHistoryType = 'maintenance' | 'insurance' | 'costs';
	let historyErrors = $state<Partial<Record<VehicleHistoryType, boolean>>>({});

	async function deleteRecord(): Promise<void> {
		if (!deleteTarget) return;
		const target = deleteTarget;
		const token = tokenOrError(); if (!token) return;
		deleting = true; error = ''; message = '';
		const path = target.type === 'odometer'
			? `/api/vehicles/odometer-readings/${target.id}`
			: `/api/vehicles/${target.type === 'costs' ? 'costs' : target.type}/${target.id}`;
		try {
			const response = await fetch(path, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The vehicle record could not be deleted.'; return; }
			deleteOpen = false; deleteTarget = null;
			message = target.type === 'odometer' ? 'Odometer reading deleted. The timeline was recalculated.' : 'Vehicle record deleted.';
			await loadVehicle();
		} catch { error = 'The vehicle record could not be deleted. Check your connection and try again.'; }
		finally { deleting = false; }
	}


	async function loadMoreHistory(type: VehicleHistoryType): Promise<void> {
		const records = type === 'maintenance' ? maintenanceRecords : type === 'insurance' ? insurancePolicies : costs;
		const oldest = records.at(-1);
		if (!oldest || !moreHistory[type] || loadingHistory[type]) return;

		const beforeDate = type === 'maintenance'
			? (oldest as VehicleMaintenanceRecord).occurred_on
			: type === 'insurance'
				? (oldest as VehicleInsurancePolicy).valid_from
				: (oldest as VehicleCost).period_start;
		loadingHistory = { ...loadingHistory, [type]: true };
		historyErrors[type] = false;
		try {
			const cursor = new URLSearchParams({ limit: '5', before_date: beforeDate, before_id: String(oldest.id) });
			const response = await fetch(`/api/vehicles/${vehicleId}/history/${type}?${cursor.toString()}`, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as VehicleResponse;
			if (!response.ok) throw new Error(result.message ?? 'Older vehicle records could not be loaded.');
			if (type === 'maintenance') maintenanceRecords = [...maintenanceRecords, ...(result.maintenance_records ?? [])];
			if (type === 'insurance') insurancePolicies = [...insurancePolicies, ...(result.insurance_policies ?? [])];
			if (type === 'costs') costs = [...costs, ...(result.costs ?? [])];
			const hasMore = type === 'maintenance'
				? result.has_more_maintenance_records
				: type === 'insurance'
					? result.has_more_insurance_policies
					: result.has_more_costs;
			moreHistory = { ...moreHistory, [type]: hasMore ?? false };
		} catch {
			historyErrors[type] = true;
		} finally {
			loadingHistory = { ...loadingHistory, [type]: false };
		}
	}

	function tokenOrError(): string | null {
		const token = csrfToken();
		if (!token) error = 'Reload this page and try again.';
		return token;
	}

	async function saveVehicle(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!vehicle || !canManage) return;
		message = ''; error = '';
		const token = tokenOrError(); if (!token) return;
		saving = true;
		try {
			const response = await fetch(`/api/vehicles/${vehicle.id}`, {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ name: vehicleName, make, model, model_year: modelYear === '' ? null : Number(modelYear), fuel_type: fuelType, odometer_unit: odometerUnit, description })
			});
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok || !result.vehicle) { error = firstError(result) || result.message || 'Vehicle settings could not be saved.'; return; }
			message = 'Vehicle details saved.'; vehicleModalOpen = false; await loadVehicle();
		} catch { error = 'Vehicle details could not be saved. Check your connection and try again.'; }
		finally { saving = false; }
	}

	async function saveOdometer(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!vehicle || !canCreate) return;
		message = ''; error = '';
		const token = tokenOrError(); if (!token) return;
		saving = true;
		try {
			const response = await fetch(`/api/vehicles/${vehicle.id}/odometer-readings`, {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ reading_date: readingDate, value: canonicalizeDecimalInput(readingValue, $numberLocale), note: readingNote })
			});
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The odometer reading could not be saved.'; return; }
			readingValue = ''; readingNote = ''; readingDate = localDate(); message = 'Odometer reading saved.'; odometerModalOpen = false; await loadVehicle();
		} catch { error = 'The odometer reading could not be saved. Check your connection and try again.'; }
		finally { saving = false; }
	}

	function beginCorrection(reading: VehicleOdometerReading): void {
		correctionModalOpen = true;
		editingReadingId = reading.id; correctionDate = reading.reading_date; correctionValue = formatQuantityInput(reading.value, $numberLocale);
		correctionNote = reading.note ?? ''; correctionReason = ''; message = ''; error = '';
	}

	async function saveCorrection(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!editingReadingId || !canEdit) return;
		const token = tokenOrError(); if (!token) return;
		correcting = true; error = ''; message = '';
		try {
			const response = await fetch(`/api/vehicles/odometer-readings/${editingReadingId}`, {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ reading_date: correctionDate, value: canonicalizeDecimalInput(correctionValue, $numberLocale), note: correctionNote, reason: correctionReason || null })
			});
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The correction could not be saved.'; return; }
			editingReadingId = null; message = 'Odometer correction saved. The reading timeline was recalculated.'; correctionModalOpen = false; await loadVehicle();
		} catch { error = 'The correction could not be saved. Check your connection and try again.'; }
		finally { correcting = false; }
	}

	async function loadRevisions(readingId: number): Promise<void> {
		if (revisionsByReading[readingId]) { revisionsByReading = { ...revisionsByReading, [readingId]: [] }; return; }
		revisionsLoading = readingId;
		revisionErrors[readingId] = false;
		try {
			const response = await fetch(`/api/vehicles/odometer-readings/${readingId}/revisions`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as VehicleResponse;
			if (!response.ok) throw new Error(result.message ?? 'Correction history is unavailable.');
			revisionsByReading = { ...revisionsByReading, [readingId]: result.revisions ?? [] };
		} catch { revisionErrors[readingId] = true; }
		finally { revisionsLoading = null; }
	}

	async function saveMaintenance(event: SubmitEvent): Promise<void> {
		event.preventDefault(); if (!vehicle || !canCreate) return;
		const payload = { title: maintenanceTitle, service_type: maintenanceType, occurred_on: maintenanceDate, next_due_on: maintenanceNextDueDate || null, odometer_value: maintenanceOdometer ? canonicalizeDecimalInput(maintenanceOdometer, $numberLocale) : null, note: maintenanceNote };
		await createRecord('maintenance', payload, () => { maintenanceTitle = ''; maintenanceOdometer = ''; maintenanceNote = ''; maintenanceDate = localDate(); maintenanceNextDueDate = ''; });
	}

	async function saveInsurance(event: SubmitEvent): Promise<void> {
		event.preventDefault(); if (!vehicle || !canCreate) return;
		const payload = { provider: insuranceProvider, coverage_type: insuranceCoverage, valid_from: insuranceFrom, valid_until: insuranceUntil, note: insuranceNote };
		await createRecord('insurance', payload, () => { insuranceProvider = ''; insuranceUntil = ''; insuranceNote = ''; insuranceFrom = localDate(); });
	}

	async function saveCost(event: SubmitEvent): Promise<void> {
		event.preventDefault(); if (!vehicle || (!editingCostId && !canCreate)) return;
		const payload = { category: costCategory, amount: (costCategory === 'fuel' && costCalculatedFuelField === 'amount') || (costCategory === 'charging' && costCalculatedChargingField === 'amount') ? null : canonicalizeDecimalInput(costAmount, $numberLocale), currency: costCurrency, period_start: costPeriodStart, period_end: costPeriodEnd || null, period: costPeriod, description: costDescription, fuel_liters: costCategory === 'fuel' && costCalculatedFuelField !== 'fuel_liters' && costFuelLiters ? canonicalizeDecimalInput(costFuelLiters, $numberLocale) : null, fuel_unit_price: costCategory === 'fuel' && costCalculatedFuelField !== 'fuel_unit_price' && costFuelUnitPrice ? canonicalizeDecimalInput(costFuelUnitPrice, $numberLocale) : null, fuel_odometer_value: costCategory === 'fuel' && costFuelOdometer ? canonicalizeDecimalInput(costFuelOdometer, $numberLocale) : null, fuel_full_tank: costCategory === 'fuel' && costFuelFullTank, charging_kwh: costCategory === 'charging' ? canonicalizeDecimalInput(costChargingKwh, $numberLocale) : null, charging_unit_price: costCategory === 'charging' && costCalculatedChargingField !== 'charging_unit_price' && costChargingUnitPrice ? canonicalizeDecimalInput(costChargingUnitPrice, $numberLocale) : null, charging_odometer_value: costCategory === 'charging' && costChargingOdometer ? canonicalizeDecimalInput(costChargingOdometer, $numberLocale) : null, charging_charger_type: costCategory === 'charging' ? costChargingChargerType : null, charging_start_soc: costCategory === 'charging' && costChargingStartSoc !== '' ? Number(costChargingStartSoc) : null, charging_end_soc: costCategory === 'charging' && costChargingEndSoc !== '' ? Number(costChargingEndSoc) : null, charging_full_charge: costCategory === 'charging' && costChargingFull, charging_location: costCategory === 'charging' ? costChargingLocation : null };
		if (editingCostId && !canEdit) return;
		message = ''; error = '';
		const token = tokenOrError(); if (!token) return;
		const body = new FormData();
		for (const [key, value] of Object.entries(payload)) body.set(key, value === null ? '' : typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
		if (costInvoiceFile) body.set('invoice', costInvoiceFile);
		if (removeCostInvoice) body.set('remove_invoice', '1');
		saving = true;
		try {
			const response = await fetch(editingCostId ? `/api/vehicles/costs/${editingCostId}` : `/api/vehicles/${vehicle.id}/costs`, {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token },
				body
			});
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The vehicle cost could not be saved.'; return; }
			const wasEditing = editingCostId !== null;
			resetCost(); editingCostId = null; costModalOpen = false; message = wasEditing ? 'Vehicle cost updated.' : 'Vehicle cost saved.'; await loadVehicle();
		} catch { error = 'The vehicle cost could not be saved. Check your connection and try again.'; }
		finally { saving = false; }
	}

	function resetCost(): void {
		costAmount = ''; costDescription = ''; costPeriodStart = localDate(); costPeriodEnd = ''; costPeriod = 'once'; costFuelLiters = ''; costFuelUnitPrice = ''; costFuelOdometer = ''; costFuelFullTank = false; costCalculatedFuelField = null; costChargingKwh = ''; costChargingUnitPrice = ''; costChargingOdometer = ''; costChargingChargerType = 'ac'; costChargingStartSoc = ''; costChargingEndSoc = ''; costChargingFull = false; costChargingLocation = ''; costCalculatedChargingField = null; costCurrency = $defaultCurrency; costCategory = vehicle?.fuel_type === 'electric' ? 'charging' : 'fuel'; costInvoiceFile = null; removeCostInvoice = false;
		if (costInvoiceInput) costInvoiceInput.value = '';
	}

	function chooseCostInvoice(event: Event): void {
		costInvoiceFile = (event.currentTarget as HTMLInputElement).files?.[0] ?? null;
		if (costInvoiceFile) removeCostInvoice = false;
	}

	function editCost(cost: VehicleCost): void {
		if (!cost.can_edit) return;
		editingCostId = cost.id;
		costCategory = cost.category;
		costAmount = formatDecimalInput(cost.amount, $numberLocale);
		costCurrency = cost.currency;
		costPeriodStart = cost.period_start;
		costPeriodEnd = cost.period_end ?? '';
		costPeriod = cost.period;
		costDescription = cost.description ?? '';
		costFuelLiters = cost.fuel_liters ? formatQuantityInput(cost.fuel_liters, $numberLocale) : '';
		costFuelUnitPrice = cost.fuel_unit_price ? formatDecimalInput(cost.fuel_unit_price, $numberLocale) : '';
		costFuelOdometer = cost.fuel_odometer_value ? formatQuantityInput(cost.fuel_odometer_value, $numberLocale) : '';
		costFuelFullTank = cost.fuel_full_tank;
		costChargingKwh = cost.charging_kwh ? formatQuantityInput(cost.charging_kwh, $numberLocale) : '';
		costChargingUnitPrice = cost.charging_unit_price ? formatDecimalInput(cost.charging_unit_price, $numberLocale) : '';
		costChargingOdometer = cost.charging_odometer_value ? formatQuantityInput(cost.charging_odometer_value, $numberLocale) : '';
		costChargingChargerType = cost.charging_charger_type ?? 'ac';
		costChargingStartSoc = cost.charging_start_soc === null ? '' : String(cost.charging_start_soc);
		costChargingEndSoc = cost.charging_end_soc === null ? '' : String(cost.charging_end_soc);
		costChargingFull = cost.charging_full_charge;
		costChargingLocation = cost.charging_location ?? '';
		costInvoiceFile = null; removeCostInvoice = false;
		if (costInvoiceInput) costInvoiceInput.value = '';
		costCalculatedFuelField = null;
		message = ''; error = ''; costModalOpen = true;
	}

	function beginCreateCost(): void {
		editingCostId = null;
		costCategory = vehicle?.fuel_type === 'electric' ? 'charging' : 'fuel'; costAmount = ''; costCurrency = $defaultCurrency;
		costFuelLiters = ''; costFuelUnitPrice = ''; costFuelOdometer = ''; costFuelFullTank = false; costCalculatedFuelField = null;
		costChargingKwh = ''; costChargingUnitPrice = ''; costChargingOdometer = ''; costChargingChargerType = 'ac'; costChargingStartSoc = ''; costChargingEndSoc = ''; costChargingFull = false; costChargingLocation = ''; costCalculatedChargingField = null;
		costPeriodStart = localDate(); costPeriodEnd = ''; costPeriod = 'once'; costDescription = ''; costInvoiceFile = null; removeCostInvoice = false;
		if (costInvoiceInput) costInvoiceInput.value = '';
		message = ''; error = ''; costModalOpen = true;
	}

	function fuelConsumptionReason(reason: VehicleCost['fuel_consumption_unavailable_reason']): string {
		switch (reason) {
			case 'not_full_to_full': return 'Mark this and the previous refueling as full to see consumption.';
			case 'missing_previous_full_tank': return 'A previous full refueling is needed to calculate consumption.';
			case 'missing_odometer': return 'Add odometer readings to both full refuelings to calculate consumption.';
			case 'non_comparable': return 'Consumption cannot be calculated because the odometer values are not comparable.';
			default: return '';
		}
	}

	function updateCostFuelCalculation(changed: FuelCalculationField): void {
		if (costCalculatedFuelField && costCalculatedFuelField !== changed) {
			if (costCalculatedFuelField === 'amount') costAmount = '';
			if (costCalculatedFuelField === 'fuel_liters') costFuelLiters = '';
			if (costCalculatedFuelField === 'fuel_unit_price') costFuelUnitPrice = '';
			costCalculatedFuelField = null;
		}
		const calculated = calculateMissingFuelValue({ amount: costAmount, fuel_liters: costFuelLiters, fuel_unit_price: costFuelUnitPrice, locale: $numberLocale });
		if (calculated) {
			if (calculated.field === 'amount') costAmount = formatDecimalInput(calculated.value, $numberLocale);
			if (calculated.field === 'fuel_liters') costFuelLiters = formatQuantityInput(calculated.value, $numberLocale);
			if (calculated.field === 'fuel_unit_price') costFuelUnitPrice = formatDecimalInput(calculated.value, $numberLocale);
			costCalculatedFuelField = calculated.field;
		} else if (costCalculatedFuelField === changed) {
			costCalculatedFuelField = null;
		}
	}

	function updateCostChargingCalculation(changed: ChargingCalculationField): void {
		if (costCalculatedChargingField && costCalculatedChargingField !== changed) {
			if (costCalculatedChargingField === 'amount') costAmount = '';
			if (costCalculatedChargingField === 'charging_kwh') costChargingKwh = '';
			if (costCalculatedChargingField === 'charging_unit_price') costChargingUnitPrice = '';
			costCalculatedChargingField = null;
		}
		const calculated = calculateMissingChargingValue({ amount: costAmount, charging_kwh: costChargingKwh, charging_unit_price: costChargingUnitPrice, locale: $numberLocale });
		if (calculated) {
			if (calculated.field === 'amount') costAmount = formatDecimalInput(calculated.value, $numberLocale);
			if (calculated.field === 'charging_kwh') costChargingKwh = formatQuantityInput(calculated.value, $numberLocale);
			if (calculated.field === 'charging_unit_price') costChargingUnitPrice = formatDecimalInput(calculated.value, $numberLocale);
			costCalculatedChargingField = calculated.field;
		} else if (costCalculatedChargingField === changed) costCalculatedChargingField = null;
	}

	async function createRecord(kind: 'maintenance' | 'insurance' | 'costs', payload: Record<string, unknown>, reset: () => void): Promise<void> {
		if (!vehicle || !canCreate) return;
		message = ''; error = '';
		const token = tokenOrError(); if (!token) return;
		saving = true;
		try {
			const response = await fetch(`/api/vehicles/${vehicle.id}/${kind}`, {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify(payload)
			});
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The record could not be saved.'; return; }
			reset();
			if (kind === 'maintenance') maintenanceModalOpen = false;
			if (kind === 'insurance') insuranceModalOpen = false;
			if (kind === 'costs') costModalOpen = false;
			message = kind === 'costs' ? 'Vehicle cost saved.' : kind === 'insurance' ? 'Insurance policy saved.' : 'Maintenance record saved.'; await loadVehicle();
		} catch { error = 'The record could not be saved. Check your connection and try again.'; }
		finally { saving = false; }
	}
</script>

{#snippet vehicleHistoryState(type: VehicleHistoryType)}
	{#if loadingHistory[type]}
		<Skeleton variant="line" label={$t('Loading older records…')} class="mt-3" />
	{:else if historyErrors[type]}
		<ErrorState message={$t('Older vehicle records could not be loaded.')} retry={() => void loadMoreHistory(type)} class="mt-3" />
	{:else if moreHistory[type]}
		<div class="mt-3 flex justify-center">
			<Button type="button" size="small" variant="secondary" onclick={() => void loadMoreHistory(type)}>{$t('Load older vehicle records')}</Button>
		</div>
	{/if}
{/snippet}

<svelte:head>
	<title>{vehicle ? `${vehicle.name} · Vehicles · Metricove` : 'Vehicles · Metricove'}</title>
	<meta name="description" content={$t("Vehicle details, odometer timeline, insurance, maintenance and costs.")} />
</svelte:head>

{#if loading}
	<Skeleton variant="list" label={$t("Loading vehicle…")} />
{:else if !canView}
	<Card as="section" variant="warning" class="mx-auto max-w-2xl p-6 sm:p-8"><p class="text-sm font-medium text-warning">{$t("Read-only permission for Vehicles is required.")}</p><h1 class="mt-2 text-2xl font-semibold text-ink">{$t("This vehicle is private to its authorized members.")}</h1><p class="mt-3 text-sm leading-6 text-ink-muted">{$t("An administrator can enable Vehicles and grant the specific module permission. Private vehicle records still require an explicit record grant.")}</p><Button href="/modules/vehicles" variant="secondary" class="mt-6 border-line-strong bg-transparent text-ink-secondary hover:not-disabled:border-accent-ink hover:not-disabled:bg-transparent">{$t("Back to Vehicles")}</Button></Card>
{:else if vehicle && !loadError}
	<section class="mx-auto max-w-screen-xl">
		<BackLink href="/modules/vehicles" label={$t('All vehicles')} />
		<PageHeading class="mt-5 border-b border-line pb-6" area="Home & mobility" title={vehicle?.name ?? ''} translateTitle={false}>
			{#snippet details()}{#if vehicle}<p class="mt-2 text-sm text-ink-muted">{vehicle.make} {vehicle.model}{vehicle.model_year ? ` · ${vehicle.model_year}` : ''} · {$t(visibilityLabel(vehicle.visibility))}</p><Markdown class="mt-2 max-w-2xl text-sm leading-6 text-ink-muted" value={vehicle.description ?? `${$t(fuelLabel(vehicle.fuel_type))} · ${$t("Odometer in {unit}", { unit: vehicle.odometer_unit })}`} />{/if}{/snippet}
			{#snippet actions()}
				{#if vehicle}
				<div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center">
					{#if canCreate}
						<DropdownMenu.Root>
							<DropdownMenu.Trigger>
								{#snippet child({ props })}<Button {...props} type="button" size="small" variant="primary"><Plus class="mr-2 size-4" aria-hidden="true" />{$t('Record')}</Button>{/snippet}
							</DropdownMenu.Trigger>
							<DropdownMenu.Content variant="glass" align="end" sideOffset={4}>
								<DropdownMenu.Item onSelect={() => void openVehicleCreate('odometer')}>{$t('Add odometer reading')}</DropdownMenu.Item>
								<DropdownMenu.Item onSelect={() => void openVehicleCreate('maintenance')}>{$t('Add service record')}</DropdownMenu.Item>
								<DropdownMenu.Item onSelect={() => void openVehicleCreate('insurance')}>{$t('Add insurance policy')}</DropdownMenu.Item>
								<DropdownMenu.Item onSelect={() => void openVehicleCreate('costs')}>{$t('Add vehicle cost')}</DropdownMenu.Item>
							</DropdownMenu.Content>
						</DropdownMenu.Root>
					{/if}
					{#if canManage}
						<DropdownMenu.Root>
							<DropdownMenu.Trigger>
								{#snippet child({ props })}<Button {...props} type="button" size="small" variant="secondary" aria-label={$t('Actions')}><MoreHorizontal class="size-4" aria-hidden="true" /></Button>{/snippet}
							</DropdownMenu.Trigger>
							<DropdownMenu.Content variant="glass" align="end" sideOffset={4}>
								<DropdownMenu.Item onSelect={() => void openVehicleEdit()}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>
							</DropdownMenu.Content>
						</DropdownMenu.Root>
					{/if}
				</div>
				{/if}
			{/snippet}
		</PageHeading>
		{#if message}<Notice tone="success" message={message} class="mt-5" />{/if}
		{#if error}<Notice tone="error" message={error} class="mt-5" />{/if}
		<RecordTabs tabs={vehicleTabs}>
		<Tabs.Content value="overview" class="mt-8">
		<div class="grid gap-3 sm:grid-cols-2"><Card variant="glass" class="rounded-xl px-4 py-3"><span class="block text-xs text-ink-subtle">{$t("Latest odometer")}</span><span class="mt-1 block text-lg font-semibold text-ink">{formatMeasurement(latestOdometer?.value, vehicle.odometer_unit)} <span class="text-sm font-medium text-ink-muted">{vehicle.odometer_unit}</span></span></Card><Card variant="glass" class="rounded-xl px-4 py-3"><span class="block text-xs text-ink-subtle">{$t("Active cover")}</span><span class="mt-1 block text-lg font-semibold text-ink">{formatNumber(activeInsuranceCount)}</span></Card></div>
		<Card variant="glass" class="mt-5 rounded-[20px] p-5 sm:p-6" aria-labelledby="vehicle-cost-summary-heading">
			<div class="flex flex-wrap items-end justify-between gap-3">
				<div><p class="text-sm font-medium text-accent-ink">{$t("Vehicles")}</p><h2 id="vehicle-cost-summary-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Annual ownership cost")}</h2></div>
				<div class="w-32"><Label variant="field" for="vehicle-cost-summary-year" class="text-xs text-ink-muted">{$t("Year")}</Label><NativeSelect.Root variant="glass" id="vehicle-cost-summary-year" bind:value={costSummaryYear} class="mt-1" onchange={() => void loadCostSummary()}>{#each Array.from({ length: 6 }, (_, index) => new Date().getFullYear() - index) as year}<NativeSelect.Option value={String(year)}>{year}</NativeSelect.Option>{/each}</NativeSelect.Root></div>
			</div>
			{#if costSummaryLoading}
				<Skeleton variant="line" label={$t("Loading cost summary…")} class="mt-4" />
			{:else if costSummaryError}
				<ErrorState message={$t("Cost summary unavailable.")} retry={() => void loadCostSummary()} class="mt-4" />
			{:else if costSummary}
				<div class="mt-4 flex flex-wrap items-baseline gap-x-2 gap-y-1 text-sm text-ink-secondary"><span>{$t("Distance driven")}</span><span class="font-medium text-ink">{formatMeasurement(costSummary.distance, costSummary.distance_unit, $numberLocale)} {costSummary.distance_unit}</span>{#if costSummary.unavailable_reason}<span class="text-ink-muted">{$t(costSummary.unavailable_reason === 'zero_distance' ? 'Cost per kilometer is unavailable because distance is zero.' : 'Cost per kilometer is unavailable because distance is unknown.')}</span>{/if}</div>
				{#if costSummary.currencies.length === 0}<EmptyState variant="compact" title={$t('No costs recorded for this year.')} class="mt-4" />{:else}
					<div class="mt-4 grid gap-3 lg:grid-cols-2">{#each costSummary.currencies as currency (currency.currency)}
						<section class="rounded-xl border border-line bg-page/70 p-4" aria-label={$t("Annual costs in {currency}", { currency: currency.currency })}>
							<div class="grid gap-4 sm:grid-cols-2"><div><p class="text-xs text-ink-muted">{$t("Cost per kilometer")}</p><p class="mt-1 text-xl font-semibold tabular-nums text-accent-ink">{currency.cost_per_km === null ? '—' : `${formatCurrency(currency.cost_per_km, currency.currency, $numberLocale)} / ${costSummary.distance_unit}`}</p></div><div><p class="text-xs text-ink-muted">{$t("Annual total")} · {currency.currency}</p><p class="mt-1 text-lg font-medium tabular-nums text-ink">{formatCurrency(currency.total, currency.currency, $numberLocale)}</p><p class="mt-1 text-xs tabular-nums text-ink-muted">{formatCurrency(currency.monthly_average, currency.currency, $numberLocale)} {$t("per month on average")}</p></div></div>
							{#if vehicleCostCategoryEntries(currency).length}<ul class="mt-4 grid gap-2 border-t border-line pt-3 text-sm">{#each vehicleCostCategoryEntries(currency) as entry (entry.category)}<li class="flex justify-between gap-3"><span class="text-ink-secondary">{$t(entry.category === 'fuel' ? 'Fuel' : entry.category === 'charging' ? 'Electric charging' : entry.category === 'insurance' ? 'Insurance' : entry.category === 'maintenance' ? 'Maintenance' : 'Other')}</span><span class="tabular-nums text-ink">{formatCurrency(entry.amount, currency.currency, $numberLocale)}</span></li>{/each}</ul>{/if}
						</section>
					{/each}</div>
				{/if}
			{/if}
		</Card>
		{#if canManage}
			<Modal bind:open={vehicleModalOpen} size="wide" title={$t('Edit vehicle')}>{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
			<form id="vehicle-form" class="grid gap-x-6 gap-y-5 sm:grid-cols-2 lg:grid-cols-4" onsubmit={saveVehicle}>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Display name")}<Input variant="glass" bind:value={vehicleName} required maxlength={120} class="mt-2" /></Label>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Make")}<Input variant="glass" bind:value={make} required maxlength={80} class="mt-2" /></Label>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Model")}<Input variant="glass" bind:value={model} required maxlength={80} class="mt-2" /></Label>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Model year")}<Input variant="glass" bind:value={() => modelYear, (value) => (modelYear = value == null ? '' : String(value))} type="number" min="1886" max="2200" class="mt-2" /></Label>
				<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="vehicle-edit-fuel-type" class="block">{$t("Fuel type")}</Label><NativeSelect.Root variant="glass" id="vehicle-edit-fuel-type" bind:value={fuelType} class="mt-2"><NativeSelect.Option value="petrol">{$t("Petrol")}</NativeSelect.Option><NativeSelect.Option value="diesel">{$t("Diesel")}</NativeSelect.Option><NativeSelect.Option value="hybrid">{$t("Hybrid")}</NativeSelect.Option><NativeSelect.Option value="electric">{$t("Electric")}</NativeSelect.Option><NativeSelect.Option value="lpg">{$t("LPG")}</NativeSelect.Option><NativeSelect.Option value="other">{$t("Other")}</NativeSelect.Option></NativeSelect.Root></div>
				<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="vehicle-edit-odometer-unit" class="block">{$t("Odometer unit")}</Label><NativeSelect.Root variant="glass" id="vehicle-edit-odometer-unit" bind:value={odometerUnit} class="mt-2"><NativeSelect.Option value="km">km</NativeSelect.Option><NativeSelect.Option value="mi">mi</NativeSelect.Option></NativeSelect.Root></div>
				<div class="block text-sm font-medium text-ink-secondary lg:col-span-2"><Label variant="field" for="vehicle-description">{$t("Description")}</Label><MarkdownEditor id="vehicle-description" bind:value={description} maxlength={2000} rows={2} class="mt-2 min-h-11 w-full rounded-[10px] border border-line-strong bg-page px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></div>
				
			</form>
				{#snippet footer()}
					<Button size="medium" variant="ghost" type="button" onclick={() => (vehicleModalOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
					<Button size="medium" variant="primary" type="submit" form="vehicle-form" disabled={saving}>{$t(saving ? 'Saving…' : ACTION_LABELS.save)}</Button>
				{/snippet}
			</Modal>
		{/if}

		<Card as="section" variant="glass" class="mt-8 rounded-[20px] p-5 sm:p-7" aria-labelledby="odometer-trend-heading">
			<div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-sm font-medium text-accent-ink">{$t("Mileage trend")}</p><h2 id="odometer-trend-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Monthly distance")}</h2></div><p class="text-xs text-ink-subtle">{$t("Last 12 months · next 3 months projected")}</p></div>
			{#if !distanceTrend?.has_data}
				<Alert variant="plain" role="none" class="mt-5 rounded-xl border border-line bg-page px-4 py-5 text-sm leading-6 text-ink-muted">{$t("Add two visible odometer readings from the last 12 months to see monthly distance and an average projection for the next three months.")}</Alert>
			{:else if distanceTrend}
				<div role="group" class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-ink-secondary" aria-label={$t("Distance chart legend")}>
					<span class="inline-flex items-center gap-2"><span class="size-3 rounded-sm bg-accent" aria-hidden="true"></span>{$t("Recorded distance")}</span>
					<span class="inline-flex items-center gap-2"><span class="w-6 border-t-2 border-dashed border-warning" aria-hidden="true"></span>{$t("Average monthly projection")}: {formatMeasurement(distanceTrend.average_monthly_distance, distanceTrend.unit, $numberLocale)} {distanceTrend.unit}</span>
				</div>
				<p id="vehicle-distance-chart-scroll-hint" class="mt-2 text-xs leading-5 text-ink-muted sm:hidden">{$t("Swipe or scroll horizontally to view the full chart.")}</p>
				<!-- svelte-ignore a11y_no_noninteractive_tabindex -->
				<div class="mt-3 overflow-x-auto focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink" role="region" aria-label={$t("Monthly distance chart")} aria-describedby="vehicle-distance-chart-scroll-hint" tabindex="0">
					<svg class="h-52 min-w-[38rem] w-full" viewBox="0 0 720 205" role="img" aria-labelledby="vehicle-distance-chart-title" aria-describedby="vehicle-distance-chart-description vehicle-distance-chart-data">
						<title id="vehicle-distance-chart-title">{$t("Monthly distance chart")}</title>
						<desc id="vehicle-distance-chart-description">{$t("Monthly distance chart description", { unit: distanceTrend.unit })}</desc>
						<line x1="28" y1="154" x2="700" y2="154" stroke="#334155" stroke-width="1" />
						<polyline points={projectionLinePoints} fill="none" stroke="#fcd34d" stroke-width="2.5" stroke-dasharray="7 5" />
						{#each chartPoints as point, index (point.period)}
							{@const x = chartX(index)}
							{@const height = Number(point.distance) === 0 ? 0 : Math.max(2, Number(point.distance) / chartMaximum * 112)}
							{#if point.kind === 'actual'}
								<rect use:chartTip={`${point.accessibleLabel}: ${formatMeasurement(point.distance, distanceTrend.unit, $numberLocale)} ${distanceTrend.unit} — ${$t("Recorded distance")}`} x={x - 11} y={154 - height} width="22" height={height} rx="4" fill="#67e8f9" opacity="0.9"></rect>
							{:else}
								<circle use:chartTip={`${point.accessibleLabel}: ${formatMeasurement(point.distance, distanceTrend.unit, $numberLocale)} ${distanceTrend.unit} — ${$t("Projected distance")}`} cx={x} cy={chartY(point.distance)} r="4.5" fill="#0f172a" stroke="#fcd34d" stroke-width="2.5"></circle>
							{/if}
							<text x={x} y="176" text-anchor="middle" fill={point.kind === 'projection' ? '#fcd34d' : '#94a3b8'} font-size="10">{point.label}</text>
						{/each}
					</svg>
					<ul id="vehicle-distance-chart-data" class="sr-only" aria-label={$t("Distance chart data")}>
						{#each chartPoints as point (point.period)}<li>{point.accessibleLabel}: {$t(point.kind === 'actual' ? 'Recorded distance' : 'Projected distance')}, {formatMeasurement(point.distance, distanceTrend.unit, $numberLocale)} {distanceTrend.unit}</li>{/each}
					</ul>
				</div>
			{/if}
		</Card>

		</Tabs.Content>
		<Tabs.Content value="odometer" class="mt-8">
		<div class="grid gap-8">
			{#if canCreate}
				<Modal bind:open={odometerModalOpen} title={$t('Add odometer reading')}>
					<form id="vehicle-odometer-form" class="mt-1" onsubmit={saveOdometer}>
						<VehicleFormGrid>
							<VehicleFormField label={$t('Reading date')} for="vehicle-odometer-date" required>
								<Input id="vehicle-odometer-date" variant="glass" bind:value={readingDate} type="date" required class="mt-2 h-10 min-h-10 min-w-[11rem]" />
							</VehicleFormField>
							<VehicleFormField label={$t('Odometer value')} for="vehicle-odometer-value" required>
								<div class="mt-2 flex h-10 min-w-0">
									<Input id="vehicle-odometer-value" variant="glass" bind:value={readingValue} required inputmode="decimal" class="h-10 min-h-10 min-w-0 flex-1 rounded-r-none" placeholder={formatDecimalInput('123456.7', $numberLocale)} />
									<span class="inline-flex shrink-0 items-center rounded-r-[10px] border border-l-0 border-control-line bg-surface-subtle px-3 text-sm text-ink-muted">{vehicle.odometer_unit}</span>
								</div>
							</VehicleFormField>
							<VehicleFormField label={$t('Note')} for="markdown-field-7" optional class="sm:col-span-2">
								<MarkdownEditor id="markdown-field-7" bind:value={readingNote} maxlength={2000} rows={4} class="mt-2 min-h-28 w-full resize-y rounded-[10px] border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t('Context for this reading')} />
							</VehicleFormField>
						</VehicleFormGrid>
					</form>
					{#snippet footer()}
						<Button size="medium" variant="ghost" type="button" onclick={() => (odometerModalOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
						<Button size="medium" variant="primary" type="submit" form="vehicle-odometer-form" disabled={saving}>{$t(saving ? 'Saving…' : ACTION_LABELS.add)}</Button>
					{/snippet}
				</Modal>
			{/if}

			<section aria-labelledby="odometer-history-heading">
				<div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-sm font-medium text-accent-ink">{$t("Odometer history")}</p><h2 id="odometer-history-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Chronological timeline")}</h2></div><span class="text-xs text-ink-subtle">{formatNumber(odometerReadings.length)} {$t("recent readings")}</span></div>
				{#if odometerReadings.length === 0}<EmptyState title={$t('No odometer readings yet.')} description="Record the current odometer to begin the vehicle timeline." class="mt-4" />
				{:else}<ol class="mt-4 space-y-3">{#each [...odometerReadings].reverse() as reading (`${reading.source ?? 'odometer'}-${reading.id}`)}<Card as="li" variant="glass" class="p-4 sm:p-5"><div class="flex flex-wrap items-start justify-between gap-4"><div><time datetime={reading.reading_date} class="font-semibold text-ink">{formatDate(reading.reading_date)}</time><p class="mt-2 text-2xl font-semibold tracking-tight text-ink">{formatMeasurement(reading.value, reading.unit)} <span class="text-sm font-medium text-ink-muted">{reading.unit}</span></p>{#if reading.source === 'fuel' || reading.source === 'charging' || reading.source === 'maintenance'}<p class="mt-1 text-xs text-ink-subtle">{$t(reading.source === 'fuel' ? 'From a fuel entry' : reading.source === 'charging' ? 'From a charging entry' : 'From a service record')}</p>{/if}{#if reading.note}<Markdown class="mt-2 text-sm text-ink-muted" value={reading.note} />{/if}</div><div class="min-w-36 text-left sm:text-right"><span class="block text-xs text-ink-subtle">{$t("Since previous")}</span><span class="mt-1 block text-base font-semibold text-accent-ink">{formatMeasurement(reading.distance_since_previous, reading.unit)} {reading.distance_since_previous === null ? '' : reading.unit}</span>{#if reading.days_since_previous !== null}<span class="mt-1 block text-xs text-ink-subtle">{$t('{count} days since the previous reading', { count: reading.days_since_previous })}</span>{/if}</div></div>
							<div class="mt-4 flex flex-wrap gap-3 border-t border-line pt-3">{#if reading.can_edit}<RowActions onEdit={() => beginCorrection(reading)} onDelete={() => { deleteTarget = { id: reading.id, type: 'odometer' }; deleteOpen = true; }} />{/if}{#if reading.revision_count > 0}<Button type="button" onclick={() => void loadRevisions(reading.id)} variant="ghost" size="small" class="rounded-lg px-2 text-sm font-medium text-ink-secondary">{$t(revisionsByReading[reading.id]?.length ? 'Hide correction history' : 'Correction history')}</Button>{/if}</div>
							{#if editingReadingId === reading.id}
								<Modal bind:open={correctionModalOpen} title={$t("Edit odometer reading")}>
									<form id={`vehicle-correction-${reading.id}`} onsubmit={saveCorrection}>
										<VehicleFormGrid>
										<VehicleFormField label={$t('Corrected date')} for={`vehicle-correction-date-${reading.id}`} required><Input id={`vehicle-correction-date-${reading.id}`} variant="glass" bind:value={correctionDate} type="date" required class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>
										<VehicleFormField label={$t('Corrected value ({unit})', { unit: reading.unit })} for={`vehicle-correction-value-${reading.id}`} required><div class="mt-2 flex h-10 min-w-0"><Input id={`vehicle-correction-value-${reading.id}`} variant="glass" bind:value={correctionValue} required inputmode="decimal" class="h-10 min-h-10 min-w-0 flex-1 rounded-r-none" /><span class="inline-flex shrink-0 items-center rounded-r-[10px] border border-l-0 border-control-line bg-surface-subtle px-3 text-sm text-ink-muted">{reading.unit}</span></div></VehicleFormField>
											<VehicleFormField label={$t('Note')} for={`markdown-field-8-${reading.id}`} optional class="sm:col-span-2"><MarkdownEditor id={`markdown-field-8-${reading.id}`} bind:value={correctionNote} maxlength={2000} rows={4} class="mt-2 min-h-28 w-full resize-y rounded-[10px] border glass-control px-3 py-2.5 text-sm leading-6 text-ink max-sm:text-base" /></VehicleFormField>
											<VehicleFormField label={$t('Reason for correction')} for={`vehicle-correction-reason-${reading.id}`} optional class="sm:col-span-2"><Input id={`vehicle-correction-reason-${reading.id}`} variant="glass" bind:value={correctionReason} maxlength={500} class="mt-2 h-10 min-h-10" placeholder={$t("Explain why the original reading changed")} /></VehicleFormField>
										</VehicleFormGrid>
									</form>
									{#snippet footer()}
										<Button size="medium" variant="ghost" type="button" onclick={() => { editingReadingId = null; correctionModalOpen = false; }}>{$t(ACTION_LABELS.cancel)}</Button>
										<Button size="medium" variant="primary" type="submit" form={`vehicle-correction-${reading.id}`} disabled={correcting}>{$t(correcting ? 'Saving…' : ACTION_LABELS.save)}</Button>
									{/snippet}
								</Modal>
							{/if}
							{#if revisionsByReading[reading.id]?.length}<ol class="mt-3 space-y-2 rounded-xl bg-page p-3" aria-label={$t("Odometer correction history")}>{#each revisionsByReading[reading.id] as revision (revision.id)}<li class="border-l-2 border-line-strong pl-3 text-sm"><p class="font-medium text-ink-secondary">{formatDate(revision.old_reading_date)}: {formatMeasurement(revision.old_value, reading.unit)} → {formatDate(revision.new_reading_date)}: {formatMeasurement(revision.new_value, reading.unit)} {reading.unit}</p>{#if revision.reason}<p class="mt-1 text-ink-muted">{revision.reason}</p>{/if}<time class="mt-1 block text-xs text-ink-subtle">{formatDateTime(revision.changed_at)}</time></li>{/each}</ol>{:else if revisionsLoading === reading.id}<Skeleton variant="list" label={$t("Loading correction history…")} class="mt-3" />{:else if revisionErrors[reading.id]}<ErrorState message={$t("Correction history is unavailable.")} retry={() => void loadRevisions(reading.id)} class="mt-3" />{:else if revisionsByReading[reading.id]}<EmptyState variant="compact" title={$t('No corrections recorded.')} class="mt-3" />{/if}
				</Card>{/each}</ol>{/if}
				{#if hasMoreOdometerReadings && !moreOdometerError}<div class="mt-4 flex justify-center"><Button type="button" variant="secondary" onclick={() => void loadMoreOdometerReadings()} disabled={loadingMoreOdometerReadings} aria-live="polite" class="min-h-11 rounded-xl border-line-strong bg-transparent px-5 text-sm font-semibold text-ink-secondary hover:not-disabled:border-accent-ink hover:not-disabled:bg-surface-subtle hover:not-disabled:text-accent-ink">{$t('Load older odometer readings')}</Button></div>{/if}
				{#if loadingMoreOdometerReadings}
					<Skeleton variant="line" label={$t('Loading older records…')} class="mt-3" />
				{:else if moreOdometerError}
					<ErrorState message={moreOdometerError} retry={() => void loadMoreOdometerReadings()} class="mt-3" />
				{/if}
			</section>
		</div>

		</Tabs.Content>
		<Tabs.Content value="maintenance" class="mt-8">
		<div class="grid gap-8">
			<section aria-labelledby="maintenance-heading"><div><p class="text-sm font-medium text-accent-ink">{$t("Service log")}</p><h2 id="maintenance-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Maintenance")}</h2></div>{#if canCreate}<Modal bind:open={maintenanceModalOpen} size="wide" class="w-[min(100%-2rem,42rem)]" title={$t("Add service record")}>{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}<form id="vehicle-service-form" onsubmit={saveMaintenance}><VehicleFormGrid>
					<VehicleFormField label={$t('Service name')} for="vehicle-service-name" required class="sm:col-span-2"><Input id="vehicle-service-name" variant="glass" bind:value={maintenanceTitle} required maxlength={160} class="mt-2 h-10 min-h-10" placeholder={$t("Annual service")} /></VehicleFormField>
					<VehicleFormField label={$t('Type')} for="vehicle-service-type" required><NativeSelect.Root variant="glass" id="vehicle-service-type" bind:value={maintenanceType} required class="mt-2 w-full [&>select]:h-10 [&>select]:min-h-10"><NativeSelect.Option value="service">{$t("Service")}</NativeSelect.Option><NativeSelect.Option value="repair">{$t("Repair")}</NativeSelect.Option><NativeSelect.Option value="inspection">{$t("Inspection")}</NativeSelect.Option><NativeSelect.Option value="tires">{$t("Tires")}</NativeSelect.Option><NativeSelect.Option value="registration">{$t("Registration")}</NativeSelect.Option><NativeSelect.Option value="other">{$t("Other")}</NativeSelect.Option></NativeSelect.Root></VehicleFormField>
					<VehicleFormField label={$t('Date')} for="vehicle-service-date" required><Input id="vehicle-service-date" variant="glass" bind:value={maintenanceDate} type="date" required class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>
					<VehicleFormField label={$t('Odometer')} for="vehicle-service-odometer" optional><div class="mt-2 flex h-10 min-w-0"><Input id="vehicle-service-odometer" variant="glass" bind:value={maintenanceOdometer} inputmode="decimal" class="h-10 min-h-10 min-w-0 flex-1 rounded-r-none" /><span class="inline-flex shrink-0 items-center rounded-r-[10px] border border-l-0 border-control-line bg-surface-subtle px-3 text-sm text-ink-muted">{vehicle.odometer_unit}</span></div></VehicleFormField>
					<VehicleFormField label={$t('Next due')} for="vehicle-service-next-due" optional><Input id="vehicle-service-next-due" variant="glass" bind:value={maintenanceNextDueDate} type="date" min={maintenanceDate} class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>
					<VehicleFormField label={$t('Notes')} for="markdown-field-9" optional class="sm:col-span-2"><MarkdownEditor id="markdown-field-9" bind:value={maintenanceNote} maxlength={2000} rows={4} class="mt-2 min-h-28 w-full resize-y rounded-[10px] border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink max-sm:text-base" /></VehicleFormField>
				</VehicleFormGrid></form>{#snippet footer()}
					<Button size="medium" variant="ghost" type="button" onclick={() => (maintenanceModalOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
					<Button size="medium" variant="primary" type="submit" form="vehicle-service-form" disabled={saving}>{$t(ACTION_LABELS.add)}</Button>
				{/snippet}
			</Modal>{/if}<ol class="mt-4 space-y-3">{#each maintenanceRecords as record (record.id)}<Card as="li" variant="glass" class="rounded-xl p-4"><p class="font-semibold text-ink">{record.title}</p><p class="mt-1 text-xs capitalize text-ink-subtle">{$t(record.service_type)} · {formatDate(record.occurred_on)}{record.next_due_on ? ` · ${$t("Next due")} ${formatDate(record.next_due_on)}` : ""}</p>{#if record.odometer_value}<p class="mt-2 text-sm text-ink-secondary">{formatMeasurement(record.odometer_value, record.odometer_unit)} {record.odometer_unit ?? ''}</p>{/if}{#if record.note}<Markdown class="mt-2 text-sm text-ink-muted" value={record.note} />{/if}{#if record.can_edit}<Button type="button" onclick={() => { deleteTarget = { id: record.id, type: 'maintenance' }; deleteOpen = true; }} variant="ghost" size="small">{$t(ACTION_LABELS.delete)}</Button>{/if}</Card>{:else}<li><EmptyState variant="compact" title={$t('No maintenance records yet.')} /></li>{/each}</ol>{@render vehicleHistoryState('maintenance')}</section>

			</div>
			</Tabs.Content>
			<Tabs.Content value="insurance" class="mt-8">
			<section aria-labelledby="insurance-heading"><div><p class="text-sm font-medium text-accent-ink">{$t("Coverage")}</p><h2 id="insurance-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Insurance")}</h2></div>{#if canCreate}<Modal bind:open={insuranceModalOpen} size="wide" class="w-[min(100%-2rem,42rem)]" title={$t("Add insurance policy")}>{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}<form id="vehicle-insurance-form" onsubmit={saveInsurance}><VehicleFormGrid>
					<VehicleFormField label={$t('Provider')} for="vehicle-insurance-provider" required class="sm:col-span-2"><Input id="vehicle-insurance-provider" variant="glass" bind:value={insuranceProvider} required maxlength={120} class="mt-2 h-10 min-h-10" placeholder={$t("e.g. Allianz")} /></VehicleFormField>
					<VehicleFormField label={$t('Coverage')} for="vehicle-insurance-coverage" required><NativeSelect.Root variant="glass" id="vehicle-insurance-coverage" bind:value={insuranceCoverage} required class="mt-2 w-full [&>select]:h-10 [&>select]:min-h-10"><NativeSelect.Option value="liability">{$t("Liability")}</NativeSelect.Option><NativeSelect.Option value="partial">{$t("Partial cover")}</NativeSelect.Option><NativeSelect.Option value="comprehensive">{$t("Comprehensive")}</NativeSelect.Option><NativeSelect.Option value="other">{$t("Other")}</NativeSelect.Option></NativeSelect.Root></VehicleFormField>
					<VehicleFormField label={$t('Valid from')} for="vehicle-insurance-from" required><Input id="vehicle-insurance-from" variant="glass" bind:value={insuranceFrom} type="date" required class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>
					<VehicleFormField label={$t('Valid until')} for="vehicle-insurance-until" required><Input id="vehicle-insurance-until" variant="glass" bind:value={insuranceUntil} type="date" required min={insuranceFrom} class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>
					<VehicleFormField label={$t('Notes')} for="markdown-field-10" optional class="sm:col-span-2"><MarkdownEditor id="markdown-field-10" bind:value={insuranceNote} maxlength={2000} rows={4} class="mt-2 min-h-28 w-full resize-y rounded-[10px] border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink max-sm:text-base" /></VehicleFormField>
				</VehicleFormGrid></form>{#snippet footer()}
					<Button size="medium" variant="ghost" type="button" onclick={() => (insuranceModalOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
					<Button size="medium" variant="primary" type="submit" form="vehicle-insurance-form" disabled={saving}>{$t(ACTION_LABELS.add)}</Button>
				{/snippet}
			</Modal>{/if}<ol class="mt-4 space-y-3">{#each insurancePolicies as policy (policy.id)}<Card as="li" variant="glass" class="rounded-xl p-4"><div class="flex flex-wrap items-start justify-between gap-2"><p class="font-semibold text-ink">{policy.provider}</p><Badge class="px-2 py-0.5 capitalize text-ink-muted font-normal leading-4 whitespace-normal">{policy.status}</Badge></div><p class="mt-1 text-xs capitalize text-ink-subtle">{policy.coverage_type} · {formatDate(policy.valid_from)} — {formatDate(policy.valid_until)}</p>{#if policy.note}<Markdown class="mt-2 text-sm text-ink-muted" value={policy.note} />{/if}{#if policy.can_edit}<Button type="button" onclick={() => { deleteTarget = { id: policy.id, type: 'insurance' }; deleteOpen = true; }} variant="ghost" size="small">{$t(ACTION_LABELS.delete)}</Button>{/if}</Card>{:else}<li><EmptyState variant="compact" title={$t('No insurance records yet.')} /></li>{/each}</ol>{@render vehicleHistoryState('insurance')}</section>

			</Tabs.Content>
			<Tabs.Content value="costs" class="mt-8">
			<section aria-labelledby="costs-heading"><div><p class="text-sm font-medium text-accent-ink">{$t("Ownership")}</p><h2 id="costs-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Costs")}</h2></div>{#if canCreate || editingCostId}<Modal bind:open={costModalOpen} size="wide" class="w-[min(100%-2rem,42rem)]" title={$t(editingCostId ? "Edit vehicle cost" : "Add vehicle cost")}>{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}<form id="vehicle-cost-form" onsubmit={saveCost}><VehicleFormGrid class="gap-4">
					<VehicleFormField label={$t('Category')} for="vehicle-cost-category" required class="sm:col-span-2"><NativeSelect.Root variant="glass" id="vehicle-cost-category" bind:value={costCategory} required class="mt-2 w-full [&>select]:h-10 [&>select]:min-h-10">{#each availableCostCategories as category}<NativeSelect.Option value={category.value}>{$t(category.label)}</NativeSelect.Option>{/each}</NativeSelect.Root></VehicleFormField>
					{#if costCategory === 'fuel'}<fieldset class="min-w-0 rounded-xl border border-line bg-surface-subtle p-4 sm:col-span-2"><legend class="px-1 text-sm font-medium text-ink-secondary">{$t("Fuel details")}</legend><p class="mb-3 text-sm leading-5 text-ink-muted">{$t("Enter the total amount; fuel quantity, price per liter and odometer are optional. Two values calculate the third.")}</p><div class="grid gap-3 sm:grid-cols-3"><Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t("Fuel quantity (liters)")}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t("Optional")}</span><Input variant="glass" bind:value={costFuelLiters} oninput={() => updateCostFuelCalculation("fuel_liters")} type="text" inputmode="decimal" class="mt-2 h-10 min-h-10" /></Label><Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t("Price per liter")}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t("Optional")}</span><Input variant="glass" bind:value={costFuelUnitPrice} oninput={() => updateCostFuelCalculation("fuel_unit_price")} type="text" inputmode="decimal" class="mt-2 h-10 min-h-10" /></Label><Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t("Odometer reading")}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t("Optional")}</span><Input variant="glass" bind:value={costFuelOdometer} type="text" inputmode="decimal" class="mt-2 h-10 min-h-10" /></Label></div><div class="flex items-start gap-2 text-sm text-ink-secondary sm:col-span-3"><Checkbox id="vehicle-fuel-full-tank" bind:checked={costFuelFullTank} class="mt-1" /><Label variant="field" for="vehicle-fuel-full-tank" class="block"><span class="font-medium">{$t("Full tank")}</span><span class="mt-1 block text-xs leading-5 text-ink-muted">{$t("Mark only after filling the tank completely. Consumption compares consecutive full refuels with odometer readings.")}</span></Label></div>{#if costCalculatedFuelField}<Alert variant="plain" class="text-xs text-ink-muted sm:col-span-3" role="status">{$t("Calculated from the other two values.")}</Alert>{/if}</fieldset>{/if}
					{#if costCategory === 'charging'}
						<fieldset class="min-w-0 rounded-xl border border-line bg-surface-subtle p-4 sm:col-span-2">
							<legend class="px-1 text-sm font-medium text-ink-secondary">{$t('Charging details')}</legend>
							<p class="mb-3 text-sm leading-5 text-ink-muted">{$t('Enter energy and total cost. Price per kWh is calculated when left blank.')}</p>
			{#if canViewUtilities && homeTariffMeters.length > 0}<label class="mb-3 block max-w-sm text-sm font-medium text-ink-secondary">{$t('Prefill from home tariff')}<NativeSelect.Root variant="glass" bind:value={homeTariffMeterId} onchange={() => void applyHomeTariff()} class="mt-2 w-full"><NativeSelect.Option value="">{$t('Choose a utility meter')}</NativeSelect.Option>{#each homeTariffMeters as tariffMeter (tariffMeter.id)}<NativeSelect.Option value={String(tariffMeter.id)}>{tariffMeter.name}</NativeSelect.Option>{/each}</NativeSelect.Root></label>{/if}
							<div class="grid gap-3 sm:grid-cols-3">
								<Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t('Energy (kWh)')}<Input variant="glass" bind:value={costChargingKwh} oninput={() => updateCostChargingCalculation('charging_kwh')} required type="text" inputmode="decimal" class="mt-2 h-10 min-h-10" /></Label>
								<Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t('Price per kWh')}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t('Optional')}</span><Input variant="glass" bind:value={costChargingUnitPrice} oninput={() => updateCostChargingCalculation('charging_unit_price')} type="text" inputmode="decimal" class="mt-2 h-10 min-h-10" /></Label>
								<Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t('Odometer reading')}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t('Optional')}</span><Input variant="glass" bind:value={costChargingOdometer} type="text" inputmode="decimal" class="mt-2 h-10 min-h-10" /></Label>
								<div class="block text-sm font-medium text-ink-secondary"><Label variant="field" for="vehicle-charging-type">{$t('Charger type')}</Label><NativeSelect.Root variant="glass" id="vehicle-charging-type" bind:value={costChargingChargerType} required class="mt-2 w-full"><NativeSelect.Option value="home">{$t('Home charger')}</NativeSelect.Option><NativeSelect.Option value="ac">{$t('AC')}</NativeSelect.Option><NativeSelect.Option value="dc">{$t('DC')}</NativeSelect.Option></NativeSelect.Root></div>
								<Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t('Start state of charge (%)')}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t('Optional')}</span><Input variant="glass" bind:value={costChargingStartSoc} type="number" min="0" max="100" step="1" class="mt-2 h-10 min-h-10" /></Label>
								<Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary">{$t('End state of charge (%)')}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t('Optional')}</span><Input variant="glass" bind:value={costChargingEndSoc} type="number" min="0" max="100" step="1" class="mt-2 h-10 min-h-10" /></Label>
								<Label variant="field" class="block min-w-0 text-sm font-medium text-ink-secondary sm:col-span-2">{$t('Location')}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t('Optional')}</span><Input variant="glass" bind:value={costChargingLocation} maxlength={160} class="mt-2 h-10 min-h-10" /></Label>
							</div>
							<div class="mt-3 flex items-start gap-2 text-sm text-ink-secondary"><Checkbox id="vehicle-charging-full" bind:checked={costChargingFull} class="mt-1" /><Label variant="field" for="vehicle-charging-full" class="block"><span class="font-medium">{$t('Full charge')}</span><span class="mt-1 block text-xs leading-5 text-ink-muted">{$t('Mark a full charge to calculate consumption between full charges.')}</span></Label></div>
							{#if costCalculatedChargingField}<Alert variant="plain" class="mt-3 text-xs text-ink-muted" role="status">{$t('Calculated from the other two values.')}</Alert>{/if}
						</fieldset>
					{/if}
					<VehicleFormField label={$t('Amount')} for="vehicle-cost-amount" required><Input id="vehicle-cost-amount" variant="glass" bind:value={costAmount} oninput={() => costCategory === 'charging' ? updateCostChargingCalculation('amount') : updateCostFuelCalculation('amount')} required inputmode="decimal" class="mt-2 h-10 min-h-10" placeholder={formatDecimalInput('125.00', $numberLocale)} /></VehicleFormField>
					<VehicleFormField label={$t('Currency')} for="vehicle-cost-currency" required><Input id="vehicle-cost-currency" variant="glass" bind:value={costCurrency} required maxlength={3} class="mt-2 h-10 min-h-10" placeholder={$t("EUR")} /></VehicleFormField>
					<VehicleFormField label={$t('Period starts')} for="vehicle-cost-period-start" required><Input id="vehicle-cost-period-start" variant="glass" bind:value={costPeriodStart} type="date" required class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>
					<VehicleFormField label={$t('Period')} for="vehicle-cost-period" required><NativeSelect.Root variant="glass" id="vehicle-cost-period" bind:value={costPeriod} required class="mt-2 w-full [&>select]:h-10 [&>select]:min-h-10">{#each vehiclePeriods as period}<NativeSelect.Option value={period.value}>{$t(period.label)}</NativeSelect.Option>{/each}</NativeSelect.Root></VehicleFormField>
					{#if costPeriod !== 'once'}<VehicleFormField label={$t('Period ends')} for="vehicle-cost-period-end" optional><Input id="vehicle-cost-period-end" variant="glass" bind:value={costPeriodEnd} type="date" class="mt-2 h-10 min-h-10 min-w-[11rem]" /></VehicleFormField>{/if}
					<VehicleFormField label={$t('Description')} for="markdown-field-11" optional class="sm:col-span-2"><MarkdownEditor id="markdown-field-11" bind:value={costDescription} maxlength={500} rows={4} class="mt-2 min-h-28 w-full resize-y rounded-[10px] border border-control-line bg-control px-3 py-2.5 text-sm leading-6 text-ink max-sm:text-base" placeholder={$t("Service invoice, fuel stop…")} /></VehicleFormField>
					<div class="min-w-0 sm:col-span-2"><Label for="vehicle-cost-invoice" variant="field" class="block text-sm font-medium text-ink-secondary">{$t('Invoice file')} <span class="font-normal text-ink-muted">{$t('Optional · PDF, JPEG or PNG · 10 MB max')}</span></Label><Input id="vehicle-cost-invoice" variant="file" bind:ref={costInvoiceInput} type="file" accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png" onchange={chooseCostInvoice} class="mt-2 min-h-0 border-0 bg-transparent! p-0 text-sm text-ink-muted shadow-none! file:mr-3 file:rounded-lg file:border file:border-line-strong file:bg-control file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-secondary" />{#if costInvoiceFile}<span class="mt-2 block text-xs text-ink-muted">{$t('Selected:')} {costInvoiceFile.name}</span>{:else if editingCostId && costs.find((cost) => cost.id === editingCostId)?.invoice_url && !removeCostInvoice}<span class="mt-2 flex items-center gap-3 text-xs"><a href={costs.find((cost) => cost.id === editingCostId)?.invoice_url ?? ''} target="_blank" rel="noreferrer" class="text-accent-ink underline">{$t('Open current invoice')}</a><Button type="button" variant="ghost" size="small" onclick={() => (removeCostInvoice = true)}>{$t(ACTION_LABELS.remove)}</Button></span>{:else if removeCostInvoice}<span class="mt-2 block text-xs text-ink-muted">{$t('The current invoice will be removed when you save.')}</span>{/if}</div>
				</VehicleFormGrid></form>{#snippet footer()}
					<Button size="medium" variant="ghost" type="button" onclick={() => (costModalOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
					<Button size="medium" variant="primary" type="submit" form="vehicle-cost-form" disabled={saving}>{$t(editingCostId ? ACTION_LABELS.save : ACTION_LABELS.add)}</Button>
				{/snippet}
			</Modal>{/if}<ol class="mt-4 space-y-3">{#each costs as cost (cost.id)}<Card as="li" variant="glass" class="rounded-xl p-4"><div class="flex flex-wrap items-start justify-between gap-2"><p class="font-semibold capitalize text-ink">{$t(cost.category === 'charging' ? 'Electric charging' : cost.category)}</p><span class="font-semibold text-accent-ink">{formatCurrency(cost.amount, cost.currency)}</span></div><p class="mt-1 text-xs capitalize text-ink-subtle">{$t(cost.period)} · {formatDate(cost.period_start)}{cost.period_end ? ` — ${formatDate(cost.period_end)}` : ''}</p>{#if cost.fuel_liters || cost.fuel_unit_price || cost.fuel_odometer_value || cost.fuel_full_tank}<p class="mt-2 text-xs text-ink-muted">{#if cost.fuel_liters && cost.fuel_unit_price}{formatMeasurement(cost.fuel_liters, "L")} {$t("liters")} × {formatUnitPrice(cost.fuel_unit_price, cost.currency)}/{$t("liter")}{:else if cost.fuel_liters}{formatMeasurement(cost.fuel_liters, "L")} {$t("liters")}{:else if cost.fuel_unit_price}{formatUnitPrice(cost.fuel_unit_price, cost.currency)}/{$t("liter")}{/if}{#if cost.fuel_odometer_value}{#if cost.fuel_liters || cost.fuel_unit_price} · {/if}{$t("Odometer reading")}: {formatMeasurement(cost.fuel_odometer_value, vehicle.odometer_unit)} {vehicle.odometer_unit}{/if}{#if cost.fuel_full_tank}{#if cost.fuel_liters || cost.fuel_unit_price || cost.fuel_odometer_value} · {/if}{$t("Full tank")}{/if}</p>{/if}{#if cost.category === 'fuel' && cost.fuel_consumption_l_per_100km !== null}<p class="mt-2 text-sm font-medium text-accent-ink">{$t("Fuel consumption")}: {formatMeasurement(cost.fuel_consumption_l_per_100km, "L/100 km", $numberLocale)} L/100 km</p>{:else if cost.category === 'fuel' && cost.fuel_consumption_unavailable_reason}<p class="mt-2 text-xs leading-5 text-ink-muted">{$t(fuelConsumptionReason(cost.fuel_consumption_unavailable_reason))}</p>{/if}{#if cost.category === 'charging'}
					{@const chargingDetails = chargingCostDetailParts(cost, $t, vehicle.odometer_unit, $numberLocale)}{#if chargingDetails.length}<p class="mt-2 text-xs text-ink-muted">{chargingDetails.join(CHARGING_DETAIL_SEPARATOR)}</p>{/if}
					{#if cost.charging_consumption_kwh_per_100km !== null}<p class="mt-2 text-sm font-medium text-accent-ink">{$t('Charging consumption')}: {formatMeasurement(cost.charging_consumption_kwh_per_100km, 'kWh/100 km', $numberLocale)} kWh/100 km</p>{/if}
					{#if cost.charging_cost_per_km}<p class="mt-1 text-sm text-ink-secondary">{$t('Cost per km')}: {formatCurrency(cost.charging_cost_per_km, cost.currency)}/km</p>{/if}
				{/if}
				{#if cost.category === 'fuel' && cost.fuel_cost_per_km}<p class="mt-1 text-sm text-ink-secondary">{$t('Cost per km')}: {formatCurrency(cost.fuel_cost_per_km, cost.currency)}/km</p>{/if}
				{#if cost.description}<Markdown class="mt-2 text-sm text-ink-muted" value={cost.description} />{/if}{#if cost.invoice_url}<a href={cost.invoice_url} target="_blank" rel="noreferrer" class="mt-3 inline-flex text-sm font-medium text-accent-ink underline">{$t('View invoice')}{#if cost.invoice_name}<span class="ml-2 text-ink-muted">{cost.invoice_name}</span>{/if}</a>{/if}{#if cost.can_edit}<div class="mt-3 flex flex-wrap gap-2"><RowActions onEdit={() => editCost(cost)} onDelete={() => { deleteTarget = { id: cost.id, type: 'costs' }; deleteOpen = true; }} /></div>{/if}</Card>{:else}<li><EmptyState variant="compact" title={$t('No vehicle costs yet.')} /></li>{/each}</ol>{@render vehicleHistoryState('costs')}</section>
		</Tabs.Content>
		</RecordTabs>
	</section>
	{#if deleteTarget}<ConfirmModal bind:open={deleteOpen} title={$t("Delete vehicle record?")} message={$t(deleteTarget.type === 'odometer' ? 'Delete this odometer reading and its correction history? The timeline will be recalculated.' : 'Delete this vehicle record?')} busy={deleting} onConfirm={() => void deleteRecord()} />{/if}
{:else}
	<Card as="section" variant="danger" class="mx-auto max-w-2xl p-6 sm:p-8">
		<p class="text-sm font-medium text-danger">{$t("Vehicle unavailable")}</p>
		<h1 class="mt-2 text-2xl font-semibold tracking-tight text-ink">{$t("This vehicle could not be opened.")}</h1>
		<ErrorState
			class="mt-3"
			message={loadError || $t("It may have been removed, Vehicles may be disabled, or you may not have a record-level grant.")}
			retry={() => void loadVehicle()}
		/>
		<Button href="/modules/vehicles" variant="secondary" class="mt-6 border-line-strong bg-transparent text-ink-secondary hover:not-disabled:border-accent-ink hover:not-disabled:bg-transparent">{$t("Back to Vehicles")}</Button>
	</Card>
{/if}
