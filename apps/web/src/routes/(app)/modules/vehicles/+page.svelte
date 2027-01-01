<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import IconTile from '#lib/ui/IconTile.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { formatDate, t, visibilityLabel } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import Modal from '#lib/ui/Modal.svelte';
	import QuickRecordPicker from '#lib/ui/QuickRecordPicker.svelte';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Button from '#lib/ui/Button.svelte';
	import { RotateCw } from '@lucide/svelte';
	import { vehicleFuelTypes, type Vehicle, type VehicleResponse, type VehicleVisibility } from '#lib/vehicles';
	import { formatCurrency, formatMeasurement } from '#lib/number-format';
	import { defaultVisibility } from '#lib/visibility-default';
	import { numberLocale } from '#lib/i18n';
	import { type VehicleCostComparison, type VehicleCostSummary } from '#lib/vehicle-cost-summary';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'vehicles'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreatePrivate = $derived(access?.capabilities.create ?? false);
	const canCreateShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const odometerPickerRequested = $derived(page.url.searchParams.get('new') === 'odometer');

	let vehicles = $state<Vehicle[]>([]);
	let costComparison = $state<VehicleCostComparison | null>(null);
	let costComparisonLoading = $state(false);
	let costComparisonError = $state(false);
	let loading = $state(true);
	let saving = $state(false);
	let createOpen = $state(false);
	let odometerPickerOpen = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let name = $state('');
	let make = $state('');
	let model = $state('');
	let modelYear = $state('');
	let fuelType = $state<'petrol' | 'diesel' | 'hybrid' | 'electric' | 'lpg' | 'other'>('petrol');
	let odometerUnit = $state<'km' | 'mi'>('km');
	let visibility = $state<VehicleVisibility>('private');
	let description = $state('');

	$effect(() => {
		if (odometerPickerRequested && !shell.loading && !loading && canCreatePrivate) {
			odometerPickerOpen = true;
			void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
		}
	});

	let visibilityChosen = $state(false);
	$effect(() => {
		if (createOpen && !visibilityChosen) visibility = defaultVisibility(canCreateShared);
	});

	$effect(() => {
		if (!shell.loading) void loadVehicles();
	});

	async function loadVehicles(): Promise<void> {
		loading = true;
		loadError = '';
		if (!canView) { vehicles = []; costComparison = null; loading = false; return; }
		try {
			const response = await fetch('/api/vehicles', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as VehicleResponse;
			if (!response.ok) throw new Error(result.message ?? 'Vehicles are unavailable. Check your access and try again.');
			vehicles = result.vehicles ?? [];
			void loadCostComparison();
		} catch {
			loadError = 'Vehicles are unavailable. Check your connection and try again.';
		} finally { loading = false; }
	}

	async function loadCostComparison(): Promise<void> {
		if (!canView) return;
		costComparisonLoading = true;
		costComparisonError = false;
		try {
			const year = new Date().getFullYear();
			const response = await fetch(`/api/vehicles/cost-comparison?year=${year}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (!response.ok) throw new Error('Cost summary unavailable.');
			costComparison = (await response.json()) as VehicleCostComparison;
		} catch {
			costComparison = null;
			costComparisonError = true;
		} finally {
			costComparisonLoading = false;
		}
	}

	function costSummaryFor(vehicle: Vehicle): VehicleCostSummary | undefined {
		return costComparison?.vehicles.find((summary) => summary.vehicle.id === vehicle.id);
	}

	function vehicleFuelLabel(type: Vehicle['fuel_type']): string {
		return vehicleFuelTypes.find((fuel) => fuel.value === type)?.label ?? type;
	}

	async function createVehicle(event: SubmitEvent): Promise<void> {
		event.preventDefault(); message = ''; error = '';
		if ((visibility === 'private' && !canCreatePrivate) || (visibility === 'household' && !canCreateShared)) {
			error = 'Your account does not have permission to create this vehicle.'; return;
		}
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		saving = true;
		try {
			const response = await fetch('/api/vehicles', {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ name, make, model, model_year: modelYear === '' ? null : Number(modelYear), fuel_type: fuelType, odometer_unit: odometerUnit, visibility, description })
			});
			const result = (await response.json()) as VehicleResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok || !result.vehicle) { error = firstError(result) || result.message || 'The vehicle could not be created.'; return; }
			name = ''; make = ''; model = ''; modelYear = ''; description = '';
			createOpen = false;
			message = visibility === 'household' ? 'Household vehicle created.' : 'Private vehicle created.';
			if (canView) { await goto(`/modules/vehicles/${result.vehicle.id}`); return; }
			await loadVehicles();
		} catch {
			error = 'The vehicle could not be created. Check your connection and try again.';
		} finally { saving = false; }
	}
</script>

<svelte:head>
	<title>{$t("Vehicles")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Keep private or shared vehicle, mileage, service and cost records.")} />
</svelte:head>

{#snippet vehicleFacts(vehicle: Vehicle)}
	{@const summary = costSummaryFor(vehicle)}
	{@const costs = summary?.currencies.filter((currency) => currency.cost_per_km !== null) ?? []}
	{#if costs.length > 0 || summary?.distance || vehicle.next_service_on}
		<span class="mt-auto block space-y-1 pt-4 text-xs tabular-nums text-ink-muted">
			{#if costs.length > 0}
				<span class="block">{$t('Cost per distance')}: {costs.map((currency) => `${formatCurrency(currency.cost_per_km, currency.currency, $numberLocale)}/${summary?.distance_unit}`).join(' · ')}</span>
			{:else if summary?.distance}
				<span class="block">{$t('Distance this year')}: {formatMeasurement(summary.distance, summary.distance_unit, $numberLocale)} {summary.distance_unit}</span>
			{/if}
			{#if vehicle.next_service_on}<span class="block">{$t('Next due')}: {formatDate(vehicle.next_service_on, { day: 'numeric', month: 'short', year: 'numeric' })}</span>{/if}
		</span>
	{/if}
{/snippet}

<section class="mx-auto max-w-screen-xl">
	<PageHeading area="Home & mobility" title="Vehicles">
		{#snippet actions()}
			{#if canCreatePrivate && vehicles.length > 0}
				<Button size="medium" variant="primary" type="button" onclick={() => (odometerPickerOpen = true)}>{$t('Record odometer')}</Button>
			{/if}
			{#if canCreatePrivate || canCreateShared}
				<Button size="medium" variant={canCreatePrivate && vehicles.length > 0 ? 'secondary' : 'primary'} type="button" onclick={() => { visibilityChosen = false; visibility = defaultVisibility(canCreateShared); createOpen = true; }}>{$t('Add a vehicle')}</Button>
			{/if}
		{/snippet}
	</PageHeading>
	{#if message}<Notice tone="success" message={message} class="mt-6" />{/if}
	{#if error}<Notice tone="error" message={error} class="mt-6" />{/if}

	{#if canView}
		<section class="mt-8" aria-labelledby="vehicles-heading">
			<div class="flex items-start justify-between gap-3"><div class="min-w-0"><h2 id="vehicles-heading" class="text-xl font-semibold text-ink">{$t("Your vehicles")}</h2><p class="mt-1 max-w-2xl text-sm leading-5 text-ink-muted">{$t("Private records are visible to their owner and explicitly authorized members.")}</p></div><Button size="small" type="button" variant="ghost" aria-label={$t('Refresh')} title={$t('Refresh')} onclick={() => void loadVehicles()} disabled={loading} class="size-11 min-h-11 min-w-11 shrink-0 p-0"><RotateCw class="size-4" aria-hidden="true" /><span class="sr-only">{$t('Refresh')}</span></Button></div>
			{#if loading}
				<Skeleton variant="list" label={$t("Loading vehicles…")} class="mt-5" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadVehicles()} class="mt-5" />
			{:else if vehicles.length === 0}
				<EmptyState title={$t('No vehicles yet.')} description="Add a private vehicle for your own records, or ask an active administrator to create a shared household vehicle." class="mt-5" />
			{:else}
				<ul class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
					{#each vehicles as vehicle (vehicle.id)}
						<li><Card as="a" variant="surface" href={`/modules/vehicles/${vehicle.id}`} class="group flex min-h-52 min-w-0 flex-col p-4 transition-colors hover:border-line-strong hover:bg-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink sm:p-5">
							<span class="flex min-w-0 items-start gap-3"><IconTile area="home-mobility" icon="vehicles" size="md" /><span class="min-w-0 flex-1"><span class="flex flex-wrap items-start justify-between gap-x-2 gap-y-1"><span class="break-words font-semibold text-ink">{vehicle.name}</span><Badge class="shrink-0">{$t(visibilityLabel(vehicle.visibility))}</Badge></span><span class="mt-1 block break-words text-sm text-ink-muted">{vehicle.make} {vehicle.model}{vehicle.model_year ? ` · ${vehicle.model_year}` : ''}</span><span class="mt-1 block text-xs text-ink-subtle">{$t(vehicleFuelLabel(vehicle.fuel_type))}</span></span></span>
							<span class="mt-5 block">
								<span class="block text-xs text-ink-muted">{$t('Latest odometer')}</span>
								{#if vehicle.latest_odometer}
									<span class="mt-1 flex flex-wrap items-baseline gap-x-2 text-3xl font-semibold tabular-nums text-ink"><span>{formatMeasurement(vehicle.latest_odometer.value, vehicle.odometer_unit, $numberLocale)}</span><span class="text-base font-normal text-ink-secondary">{vehicle.odometer_unit}</span></span>
									<span class="mt-1 block text-sm tabular-nums text-ink-muted">{formatDate(vehicle.latest_odometer.date, { day: 'numeric', month: 'short', year: 'numeric' })}</span>
								{:else}
									<span class="mt-1 block text-lg font-medium text-ink-secondary">{$t('No odometer reading yet')}</span>
								{/if}
							</span>
							{@render vehicleFacts(vehicle)}
						</Card></li>
					{/each}
				</ul>
				{#if costComparisonLoading}
					<Skeleton variant="line" label={$t('Loading cost summary…')} class="mt-6" />
				{:else if costComparisonError}
					<ErrorState message={$t('Cost summary unavailable.')} retry={() => void loadCostComparison()} class="mt-6" />
				{:else if costComparison?.vehicles.some((summary) => summary.currencies.length > 0)}
					<Card variant="surface" class="mt-6  p-5 sm:p-6">
						<div class="flex flex-wrap items-baseline justify-between gap-2"><h2 class="text-lg font-semibold text-ink">{$t("Annual cost comparison")}</h2><span class="text-sm tabular-nums text-ink-muted">{costComparison.year}</span></div>
						<ul class="mt-4 divide-y divide-line">{#each costComparison.vehicles.filter((summary) => summary.currencies.length > 0) as summary (`${summary.vehicle.id}-${summary.year}`)}
			<li class="grid gap-2 py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"><a class="font-medium text-ink underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink" href={`/modules/vehicles/${summary.vehicle.id}`}>{summary.vehicle.name}</a><div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">{#each summary.currencies as currency (currency.currency)}<span class="tabular-nums text-ink-secondary">{formatCurrency(currency.total, currency.currency, $numberLocale)}{#if currency.cost_per_km !== null}<span class="text-ink-muted">{' · '}{formatCurrency(currency.cost_per_km, currency.currency, $numberLocale)}/{summary.distance_unit}</span>{/if}</span>{/each}</div></li>
						{/each}</ul>
					</Card>
				{/if}
			{/if}
		</section>
	{:else}
		<Alert variant="warning" role="none" class="mt-8 rounded-2xl border-warning/20 bg-warning/5 p-5 leading-6"><p class="font-semibold">{$t("Read-only access is not enabled.")}</p><p class="mt-1 text-warning/75">{$t("You can create a private vehicle if you have permission to add records. Reading records requires explicit permission.")}</p></Alert>
	{/if}

	{#if canCreatePrivate || canCreateShared}
		<Modal bind:open={createOpen} size="wide" title={$t('Add a vehicle.')} description={$t('Keep vehicle details and records together.')}>{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
		<div>
			<p class="mb-6 max-w-2xl text-sm leading-6 text-ink-muted">{$t("Choose the odometer unit before recording mileage. The unit is fixed once readings or maintenance mileage exist.")}</p>
			<form id="vehicle-create-form" class="grid gap-x-6 gap-y-5 sm:grid-cols-2 lg:grid-cols-4" onsubmit={createVehicle}>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Display name")}<Input variant="soft" bind:value={name} required maxlength={120} class="mt-2" placeholder={$t("Daily car")} /></Label>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Make")}<Input variant="soft" bind:value={make} required maxlength={80} class="mt-2" placeholder={$t("Volvo")} /></Label>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Model")}<Input variant="soft" bind:value={model} required maxlength={80} class="mt-2" placeholder="V60" /></Label>
				<Label variant="field" class="block text-sm font-medium text-ink-secondary">{$t("Model year")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span><Input variant="soft" bind:value={() => modelYear, (value) => (modelYear = value == null ? '' : String(value))} type="number" min="1886" max="2200" class="mt-2" placeholder="2022" /></Label>
				<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="vehicle-create-fuel-type" class="block">{$t("Fuel type")}</Label><NativeSelect.Root variant="soft" id="vehicle-create-fuel-type" bind:value={fuelType} class="mt-2">{#each vehicleFuelTypes as fuel}<NativeSelect.Option value={fuel.value}>{$t(fuel.label)}</NativeSelect.Option>{/each}</NativeSelect.Root></div>
				<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="vehicle-create-odometer-unit" class="block">{$t("Odometer unit")}</Label><NativeSelect.Root variant="soft" id="vehicle-create-odometer-unit" bind:value={odometerUnit} class="mt-2"><NativeSelect.Option value="km">{$t("Kilometres · km")}</NativeSelect.Option><NativeSelect.Option value="mi">{$t("Miles · mi")}</NativeSelect.Option></NativeSelect.Root></div>
				<div class="block text-sm font-[550] text-ink-secondary"><Label variant="field" for="vehicle-create-visibility" class="block">{$t("Visibility")}</Label><NativeSelect.Root variant="soft" id="vehicle-create-visibility" bind:value={visibility} onchange={() => (visibilityChosen = true)} class="mt-2">{#if canCreatePrivate}<NativeSelect.Option value="private">{$t("Private to me")}</NativeSelect.Option>{/if}{#if canCreateShared}<NativeSelect.Option value="household">{$t("Shared household vehicle")}</NativeSelect.Option>{/if}</NativeSelect.Root></div>
				<div class="block text-sm font-medium text-ink-secondary sm:col-span-2"><Label variant="field" for="markdown-field-6">{$t("Description")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span></Label><MarkdownEditor id="markdown-field-6" bind:value={description} maxlength={2000} rows={2} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Context for this vehicle")} /></div>
				<div class="sm:col-span-2 lg:col-span-4"><p class="text-xs leading-5 text-ink-subtle">{$t("Private vehicle, insurance, mileage and cost details are hidden from administrators unless the owner grants access.")}</p></div>
			</form>
		</div>
			{#snippet footer()}
				<Button size="medium" variant="ghost" type="button" onclick={() => (createOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
				<Button size="medium" variant="primary" type="submit" form="vehicle-create-form" disabled={saving}>{$t(saving ? 'Creating…' : ACTION_LABELS.create)}</Button>
			{/snippet}
		</Modal>
	{:else}
		<Card as="p" variant="surface" class="mt-8  px-4 py-5 text-sm leading-6 text-ink-muted">{$t("Your account does not have permission to create a vehicle. Ask an administrator to grant it.")}</Card>
	{/if}
	<QuickRecordPicker bind:open={odometerPickerOpen} title={$t('Choose a vehicle')} description={$t('Choose a vehicle you can access to add an odometer reading.')} emptyMessage={$t('No vehicles are available to read. Create one or ask for read-only access.')} busy={loading} {loadError} onRetry={() => void loadVehicles()} records={vehicles.map((vehicle) => ({ id: vehicle.id, label: [vehicle.name, vehicle.make, vehicle.model].filter(Boolean).join(' · ') }))} onSelect={(id) => void goto(`/modules/vehicles/${id}?new=odometer`)} />
</section>
