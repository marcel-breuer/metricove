<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Chart, { type ChartArea } from '#lib/ui/Chart.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import Button from '#lib/ui/Button.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import Markdown from '#lib/ui/Markdown.svelte';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import RowActions from '#lib/ui/RowActions.svelte';
	import RecordTabs from '#lib/ui/RecordTabs.svelte';
	import * as Tabs from '#lib/components/ui/tabs/index.js';
	import BackLink from '#lib/ui/BackLink.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { t, uiLanguage, visibilityLabel } from '#lib/i18n';
	import { formatDate, formatDateTime, numberLocale } from '#lib/i18n';
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { canonicalizeDecimalInput, formatCurrency, formatDecimalInput, formatMeasurement, formatNumber, formatQuantityInput, formatUnitPrice } from '#lib/number-format';
	import { MoreHorizontal, Plus } from '@lucide/svelte';
	import { recordTabUrl } from '#lib/ui/record-tabs';
	import { utilityMonthlyOverview, type UtilityMeter, type UtilityMonthlySummary, type UtilityReading, type UtilityReadingRevision, type UtilitiesResponse } from '#lib/utilities';
	import type { UtilityCostSummary, UtilityTariff } from '#lib/utility-tariffs';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const meterId = $derived(Number(page.params.meterId));
	const readingRequested = $derived(page.url.searchParams.get('new') === 'reading');
	const access = $derived(shell.modules.find((module) => module.key === 'utilities'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canEdit = $derived(access?.capabilities.edit ?? false);
	const canManage = $derived(access?.capabilities.manage ?? false);
	const meterTabs = [
		{ value: 'overview', label: 'Overview' },
		{ value: 'readings', label: 'Readings' },
		{ value: 'settings', label: 'Settings' }
	];

	let meter = $state<UtilityMeter | null>(null);
	let readings = $state<UtilityReading[]>([]);
	let monthly = $state<UtilityMonthlySummary | undefined>();
	let loading = $state(true);
	let saving = $state(false);
	let correcting = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let readingDate = $state(localDate());
	let readingValue = $state('');
	let readingNote = $state('');
	let readingPhoto = $state<File | null>(null);
	let meterName = $state('');
	let alertThreshold = $state('');
	let editingReadingId = $state<number | null>(null);
	let correctionDate = $state('');
	let correctionValue = $state('');
	let correctionNote = $state('');
	let correctionReason = $state('');
	let tariffs = $state<UtilityTariff[]>([]);
	let tariffsLoading = $state(false);
	let tariffsError = $state(false);
	let canCreateTariffs = $state(false);
	let canEditTariffs = $state(false);
	let costSummary = $state<UtilityCostSummary | null>(null);
	let tariffDate = $state(localDate());
	let tariffPrice = $state('');
	let tariffBaseFee = $state('');
	let tariffAdvance = $state('');
	let tariffNote = $state('');
	let editingTariffId = $state<number | null>(null);
	let editingTariffVersion = $state(1);
	let tariffToDelete = $state<UtilityTariff | null>(null);
	let tariffDeleteOpen = $state(false);
	let deletingTariff = $state(false);
	let readingToDelete = $state<UtilityReading | null>(null);
	let readingDeleteOpen = $state(false);
	let deletingReading = $state(false);
	let revisionsByReading = $state<Record<number, UtilityReadingRevision[]>>({});
	let revisionsLoading = $state<number | null>(null);
	let revisionErrors = $state<Record<number, boolean>>({});
	let meterModalOpen = $state(false);
	let readingModalOpen = $state(false);
	let correctionModalOpen = $state(false);

	const alertCount = $derived(readings.filter((reading) => reading.alert).length);
	const currentMonthKey = $derived.by(() => {
		const now = new Date();
		return `${now.getUTCFullYear()}-${String(now.getUTCMonth() + 1).padStart(2, '0')}`;
	});
	const monthlyOverview = $derived(utilityMonthlyOverview(monthly?.months ?? [], currentMonthKey));
	const monthlyDelta = $derived(monthlyOverview.month && monthlyOverview.previousMonth
		&& monthlyOverview.value !== null
		&& (monthlyOverview.previousMonth.projected ?? monthlyOverview.previousMonth.consumption) !== null
		? Number(monthlyOverview.value) - Number(monthlyOverview.previousMonth.projected ?? monthlyOverview.previousMonth.consumption)
		: null);

	function chartArea(meterType: string): ChartArea {
		return meterType === 'electricity' || meterType === 'gas' || meterType === 'water' ? meterType : 'home-mobility';
	}

	function monthLabel(month: string, options: Intl.DateTimeFormatOptions = { month: 'long', year: 'numeric' }): string {
		return formatDate(`${month}-01`, { ...options, timeZone: 'UTC' });
	}

	function monthlySummary(): string {
		if (monthlyDelta === null || !meter || !monthlyOverview.previousMonth) return $t('No previous month to compare.');
		if (monthlyDelta === 0) return $t('Same as {month}.', { month: monthLabel(monthlyOverview.previousMonth.month) });
		const measurement = `${formatMeasurement(Math.abs(monthlyDelta), undefined, $numberLocale)} ${meter.unit}`;
		return monthlyDelta > 0
			? $t('{measurement} more than {month}.', { measurement, month: monthLabel(monthlyOverview.previousMonth.month) })
			: $t('{measurement} less than {month}.', { measurement, month: monthLabel(monthlyOverview.previousMonth.month) });
	}

	$effect(() => { if (!shell.loading) void loadMeter(); });

	$effect(() => {
		if (!readingRequested || !canCreate || !meter) return;
		void (async () => {
			const url = recordTabUrl(clearQuickCreateFromUrl(page.url), 'readings');
			await goto(url, { replaceState: true });
			readingModalOpen = true;
		})();
	});

	async function openReadingModal(): Promise<void> {
		await goto(recordTabUrl(page.url, 'readings'), { replaceState: true });
		error = '';
		readingModalOpen = true;
	}

	async function openMeterSettings(): Promise<void> {
		await goto(recordTabUrl(page.url, 'settings'), { replaceState: true });
		meterModalOpen = true;
	}

	function localDate(): string {
		const date = new Date();
		return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
	}

	async function loadMeter(): Promise<void> {
		loading = true;
		loadError = '';
		if (!canView || !Number.isInteger(meterId) || meterId < 1) {
			meter = null;
			readings = [];
			loading = false;
			return;
		}
		try {
			const response = await fetch(`/api/utilities/meters/${meterId}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as UtilitiesResponse;
			if (!response.ok || !result.meter) throw new Error(result.message ?? 'This meter is unavailable or you do not have access.');
			meter = result.meter;
			meterModalOpen = false;
			readings = result.readings ?? [];
			monthly = result.monthly;
			meterName = meter.name;
			alertThreshold = meter.alert_threshold === null ? '' : formatQuantityInput(meter.alert_threshold, $numberLocale);
			void loadTariffs(meter.id);
		} catch {
			loadError = 'The meter could not be loaded. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function loadTariffs(id: number): Promise<void> {
		tariffsLoading = true;
		tariffsError = false;
		try {
			const [tariffResponse, summaryResponse] = await Promise.all([
				fetch(`/api/utilities/meters/${id}/tariffs`, { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
				fetch(`/api/utilities/meters/${id}/cost-summary`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			]);
			if (tariffResponse.ok) {
				const result = (await tariffResponse.json()) as { tariffs?: UtilityTariff[]; can_create?: boolean; can_edit?: boolean };
				tariffs = result.tariffs ?? []; canCreateTariffs = result.can_create ?? false; canEditTariffs = result.can_edit ?? false;
			}
			if (summaryResponse.ok) costSummary = (await summaryResponse.json()) as UtilityCostSummary;
			tariffsError = !tariffResponse.ok || !summaryResponse.ok;
		} catch {
			tariffs = [];
			costSummary = null;
			tariffsError = true;
		} finally {
			tariffsLoading = false;
		}
	}

	async function saveTariff(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		const editing = editingTariffId !== null;
		if (!meter || (!canCreateTariffs && !(editing && canEditTariffs))) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		saving = true; error = ''; message = '';
		try {
			const response = await fetch(`/api/utilities/meters/${meter.id}/tariffs${editing ? `/${editingTariffId}` : ''}`, {
				method: editing ? 'PATCH' : 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ valid_from: tariffDate, unit_price: canonicalizeDecimalInput(tariffPrice, $numberLocale), base_fee_monthly: tariffBaseFee ? canonicalizeDecimalInput(tariffBaseFee, $numberLocale) : null, advance_payment_monthly: tariffAdvance ? canonicalizeDecimalInput(tariffAdvance, $numberLocale) : null, note: tariffNote || null, ...(editing ? { version: editingTariffVersion } : {}) })
			});
			const result = (await response.json()) as ApiResponse & { tariff?: UtilityTariff };
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || $t('The tariff could not be saved.'); return; }
			cancelTariffEdit(); message = $t('Tariff saved.');
			await loadTariffs(meter.id);
		} catch { error = $t('The tariff could not be saved. Check your connection and try again.'); }
		finally { saving = false; }
	}

	function editTariff(tariff: UtilityTariff): void {
		if (!canEditTariffs) return;
		editingTariffId = tariff.id; editingTariffVersion = tariff.version; tariffDate = tariff.valid_from;
		tariffPrice = formatDecimalInput(tariff.unit_price, $numberLocale);
		tariffBaseFee = tariff.base_fee_monthly ? formatDecimalInput(tariff.base_fee_monthly, $numberLocale) : '';
		tariffAdvance = tariff.advance_payment_monthly ? formatDecimalInput(tariff.advance_payment_monthly, $numberLocale) : '';
		tariffNote = tariff.note ?? '';
	}

	function cancelTariffEdit(): void {
		editingTariffId = null; tariffDate = localDate(); tariffPrice = ''; tariffBaseFee = ''; tariffAdvance = ''; tariffNote = '';
	}

	async function deleteTariff(): Promise<void> {
		if (!meter || !tariffToDelete || !canEditTariffs) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		deletingTariff = true;
		try {
			const response = await fetch(`/api/utilities/meters/${meter.id}/tariffs/${tariffToDelete.id}`, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = $t('The tariff could not be deleted.'); return; }
			if (editingTariffId === tariffToDelete.id) cancelTariffEdit();
			tariffDeleteOpen = false; tariffToDelete = null; message = $t('Tariff deleted.');
			await loadTariffs(meter.id);
		} catch { error = $t('The tariff could not be deleted. Check your connection and try again.'); }
		finally { deletingTariff = false; }
	}

	async function saveReading(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = ''; error = '';
		if (!meter || !canCreate) { error = 'Your account does not have permission to add readings in Utilities.'; return; }
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		const form = new FormData();
		form.set('reading_date', readingDate);
		form.set('value', canonicalizeDecimalInput(readingValue, $numberLocale));
		form.set('note', readingNote);
		if (readingPhoto) form.set('photo', readingPhoto);
		saving = true;
		try {
			const response = await fetch(`/api/utilities/meters/${meter.id}/readings`, {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }, body: form
			});
			const result = (await response.json()) as UtilitiesResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The reading could not be saved.'; return; }
			readingValue = ''; readingNote = ''; readingPhoto = null; readingDate = localDate();
			readingModalOpen = false;
			message = 'Meter reading saved.';
			await loadMeter();
		} catch {
			error = 'The reading could not be saved. Check your connection and try again.';
		} finally {
			saving = false;
		}
	}

	async function saveMeter(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!meter || !canManage) return;
		message = ''; error = '';
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		saving = true;
		try {
			const response = await fetch(`/api/utilities/meters/${meter.id}`, {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ name: meterName, alert_threshold: alertThreshold ? canonicalizeDecimalInput(alertThreshold, $numberLocale) : null })
			});
			const result = (await response.json()) as UtilitiesResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok || !result.meter) { error = firstError(result) || result.message || 'The meter settings could not be saved.'; return; }
			meter = result.meter;
			message = 'Meter settings saved.';
			await loadMeter();
		} catch { error = 'The meter settings could not be saved. Check your connection and try again.'; }
		finally { saving = false; }
	}

	function beginCorrection(reading: UtilityReading): void {
		correctionModalOpen = true;
		editingReadingId = reading.id;
		correctionDate = reading.reading_date;
		correctionValue = formatQuantityInput(reading.value, $numberLocale);
		correctionNote = reading.note ?? '';
		correctionReason = '';
		message = '';
		error = '';
	}

	async function saveCorrection(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!editingReadingId || !canEdit) return;
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		correcting = true; error = ''; message = '';
		try {
			const response = await fetch(`/api/utilities/readings/${editingReadingId}`, {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ reading_date: correctionDate, value: canonicalizeDecimalInput(correctionValue, $numberLocale), note: correctionNote, reason: correctionReason || null })
			});
			const result = (await response.json()) as UtilitiesResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) { error = firstError(result) || result.message || 'The correction could not be saved.'; return; }
			editingReadingId = null;
			correctionModalOpen = false;
			message = 'Correction saved. Usage intervals were recalculated.';
			await loadMeter();
		} catch { error = 'The correction could not be saved. Check your connection and try again.'; }
		finally { correcting = false; }
	}

	async function deleteReading(): Promise<void> {
		if (!readingToDelete) return;
		deletingReading = true; error = ''; message = '';
		try {
			const token = csrfToken();
			if (!token) { error = 'Reload this page and try again.'; return; }
			const response = await fetch(`/api/utilities/readings/${readingToDelete.id}`, { method: 'DELETE', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as ApiResponse;
			if (!response.ok) { error = firstError(result) || result.message || 'The reading could not be deleted. Check your connection and try again.'; return; }
			message = 'Reading deleted. Adjacent consumption has been recalculated.';
			await loadMeter();
		} catch { error = 'The reading could not be deleted. Check your connection and try again.'; }
		finally { deletingReading = false; readingDeleteOpen = false; }
	}

	async function loadRevisions(readingId: number): Promise<void> {
		if (revisionsByReading[readingId]) { revisionsByReading = { ...revisionsByReading, [readingId]: [] }; return; }
		revisionsLoading = readingId;
		revisionErrors[readingId] = false;
		try {
			const response = await fetch(`/api/utilities/readings/${readingId}/revisions`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as UtilitiesResponse;
			if (!response.ok) throw new Error(result.message ?? 'Correction history is unavailable.');
			revisionsByReading = { ...revisionsByReading, [readingId]: result.revisions ?? [] };
		} catch { revisionErrors[readingId] = true; }
		finally { revisionsLoading = null; }
	}
</script>

<svelte:head>
	<title>{meter ? `${meter.name} · Utilities · Metricove` : 'Utilities · Metricove'}</title>
	<meta name="description" content={$t("Meter reading history, consumption trends and corrections.")} />
</svelte:head>

{#if loading}
	<Skeleton variant="list" label={$t("Loading meter…")} />
{:else if !canView}
	<Card as="section" variant="warning" class="mx-auto max-w-2xl p-6 sm:p-8"><p class="text-sm font-medium text-warning">{$t("Read-only permission for Utilities is required.")}</p><h1 class="mt-2 text-2xl font-semibold text-ink">{$t("This meter is private to its authorized members.")}</h1><p class="mt-3 text-sm leading-6 text-ink-muted">{$t("An administrator can enable Utilities and grant the specific module permission. Private meter records still require an explicit record grant.")}</p><a href="/modules/utilities" class="mt-6 inline-flex rounded-xl bg-surface-subtle px-4 py-2.5 text-sm font-semibold text-ink-secondary hover:bg-line/60">{$t("Back to Utilities")}</a></Card>
{:else if meter && !loadError}
	<section class="mx-auto max-w-screen-xl">
		<BackLink href="/modules/utilities" label={$t('All meters')} />
		<PageHeading class="mt-5" area="Home & mobility" title={meter?.name ?? ''} translateTitle={false}>
			{#snippet details()}{#if meter}<p class="mt-2 text-sm text-ink-muted">{$t(meter.meter_label)} · {$t(visibilityLabel(meter.visibility))}</p>{#if meter.description}<Markdown class="mt-2 max-w-2xl text-sm leading-6 text-ink-muted" value={meter.description} />{/if}{/if}{/snippet}
			{#snippet actions()}
				{#if meter}
				<div class="flex flex-wrap items-center gap-2">
					{#if canCreate}
						<Button size="small" variant="primary" type="button" onclick={() => void openReadingModal()}><Plus class="mr-2 size-4" aria-hidden="true" />{$t('Record')}</Button>
					{/if}
					{#if canManage}
						<DropdownMenu.Root>
							<DropdownMenu.Trigger>
								{#snippet child({ props })}<Button {...props} type="button" size="small" variant="secondary" aria-label={$t('Actions')}><MoreHorizontal class="size-4" aria-hidden="true" /></Button>{/snippet}
							</DropdownMenu.Trigger>
							<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
								<DropdownMenu.Item onSelect={() => void openMeterSettings()}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>
							</DropdownMenu.Content>
						</DropdownMenu.Root>
					{/if}
				</div>
				{/if}
			{/snippet}
		</PageHeading>
		{#if message}<Notice tone="success" message={message} class="mt-5" />{/if}
		{#if error && !readingModalOpen}<Notice tone="error" message={error} class="mt-5" />{/if}

		{#if canManage}
			<Modal bind:open={meterModalOpen} title={$t('Edit meter settings')}>
			<Card as="form" variant="surface" class="mt-6 grid gap-4  p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end" onsubmit={saveMeter}>
				<label class="block text-sm font-medium text-ink-secondary">{$t("Meter name")}<Input variant="soft" bind:value={meterName} required maxlength={120} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
				<label class="block text-sm font-medium text-ink-secondary">{$t("Interval alert threshold")} <span class="font-normal text-ink-subtle">({meter.unit})</span><Input variant="soft" bind:value={alertThreshold} inputmode="decimal" class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("No alert")} /></label>
				<Button size="medium" variant="primary" type="submit" disabled={saving} class="disabled:opacity-50">{$t(saving ? 'Saving…' : ACTION_LABELS.save)}</Button>
			</Card>
			</Modal>
		{/if}

		<RecordTabs tabs={meterTabs}>
		<Tabs.Content value="overview" class="mt-8 space-y-8">
		<Card as="section" variant="surface" class="min-w-0 p-5 sm:p-7" aria-labelledby="monthly-consumption-heading">
			<div class="flex flex-wrap items-end justify-between gap-3">
				{#if monthlyOverview.month && monthlyOverview.value !== null}
					<div class="min-w-0">
						<p class="text-sm font-medium text-ink-muted">{$t('Monthly consumption')}</p>
						<h2 id="monthly-consumption-heading" class="mt-1 text-4xl font-semibold tabular-nums text-ink sm:text-5xl">{formatMeasurement(monthlyOverview.value, undefined, $numberLocale)} <span class="text-lg font-medium text-ink-muted sm:text-xl">{meter.unit}</span></h2>
						<p class="mt-2 text-sm text-ink-muted">{monthLabel(monthlyOverview.month.month)}</p>
						{#if monthlyOverview.projected}<p class="mt-1 text-sm text-ink-secondary">{$t('Includes a forecast for this month.')}</p>{/if}
						<p class="mt-1 text-sm text-ink-secondary">{monthlySummary()}</p>
					</div>
				{:else}
					<div id="monthly-consumption-heading" class="min-w-0 flex-1"><EmptyState title={readings.length < 2 ? 'Two readings are needed to show monthly consumption.' : 'No monthly consumption is available for the last 12 months.'} variant="compact" /></div>
				{/if}
				{#if alertCount > 0}<p class="text-sm font-medium text-warning">{$t('{count} usage alerts', { count: formatNumber(alertCount) })}</p>{/if}
			</div>
			{#if monthly?.months.length}
				<div class="mt-5 grid grid-cols-1 gap-4 border-t border-line pt-4 sm:grid-cols-2">
					<div><p class="text-sm text-ink-muted">{$t('Average per month')}</p><p class="mt-1 text-lg font-medium tabular-nums text-ink">{monthly.average_monthly === null ? $t('No value') : `${formatMeasurement(monthly.average_monthly, undefined, $numberLocale)} ${meter.unit}`}</p></div>
					<div><p class="text-sm text-ink-muted">{$t('Next month forecast')}</p><p class="mt-1 text-lg font-medium tabular-nums text-ink">{monthlyOverview.nextMonthForecast?.projected === null || monthlyOverview.nextMonthForecast?.projected === undefined ? $t('No forecast available.') : `${formatMeasurement(monthlyOverview.nextMonthForecast.projected, undefined, $numberLocale)} ${meter.unit}`}</p></div>
				</div>
				<p class="mt-4 text-sm text-ink-muted">{$t('Consumption between readings is spread evenly across the days.')}</p>
				<Chart
					class="mt-5"
					title={$t('Monthly consumption history')}
					area={chartArea(meter.meter_type)}
					kind="bar"
					unit={meter.unit}
					seriesLabel={$t('Measured')}
					secondary={{ label: $t('Forecast'), values: monthly.months.map((month) => month.projected === null ? null : Number(month.projected)) }}
					summary={$t('Consumption by calendar month.')}
					formatValue={(value) => formatMeasurement(value, undefined, $numberLocale)}
					points={monthly.months.map((month) => ({
						label: monthLabel(month.month),
						axisLabel: monthLabel(month.month, { month: 'short' }),
						value: month.consumption === null ? null : Number(month.consumption)
					}))}
				/>
			{/if}
		</Card>
		<Card as="section" variant="surface" class=" p-5 sm:p-7" aria-labelledby="tariffs-heading">
			<div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-sm font-medium text-accent-ink">{$t('Tariffs')}</p><h2 id="tariffs-heading" class="mt-1 text-xl font-semibold text-ink">{$t('Costs and advance payments')}</h2></div>
				{#if costSummary}<div class="text-right">{#if costSummary.cost}<p class="text-sm font-semibold text-ink">{$t('Period cost')}: {formatCurrency(costSummary.cost, costSummary.currency, $numberLocale)}</p>{/if}{#if costSummary.forecast_yearly}<p class="mt-1 text-xs text-ink-muted">{$t('Yearly forecast')}: {formatCurrency(costSummary.forecast_yearly, costSummary.currency, $numberLocale)}</p>{/if}{#if costSummary.advance_payment}<p class="mt-1 text-xs text-ink-muted">{$t('Advance payments')}: {formatCurrency(costSummary.advance_payment, costSummary.currency, $numberLocale)} · {$t(costSummary.advance_status === 'under' ? 'Advances too low' : costSummary.advance_status === 'over' ? 'Advances too high' : costSummary.advance_status === 'ok' ? 'Advances match' : 'Unavailable')}</p>{/if}</div>{/if}
			</div>
			{#if costSummary?.unavailable_reason}<Alert variant="plain" role="status" class="mt-4 rounded-xl border border-line bg-page px-4 py-3 text-sm text-ink-muted">{$t('The cost summary is incomplete because some readings or tariff values are unavailable.')}</Alert>{/if}
			{#if tariffsLoading}
				<Skeleton variant="line" label={$t('Loading tariffs and cost summary…')} class="mt-4" />
			{:else if tariffsError}
				<ErrorState message={$t('Tariffs or cost summary could not be loaded.')} retry={() => { if (meter) void loadTariffs(meter.id); }} class="mt-4" />
			{/if}
			{#if tariffs.length > 0}<ul class="mt-5 divide-y divide-line">{#each tariffs as tariff (tariff.id)}<li class="flex flex-wrap items-center justify-between gap-2 py-3 first:pt-0"><span class="text-sm font-medium text-ink">{$t('From')} {formatDate(tariff.valid_from)}</span><span class="flex flex-wrap items-center gap-2 text-sm tabular-nums text-ink-secondary">{formatUnitPrice(tariff.unit_price, costSummary?.currency ?? 'EUR', $numberLocale)}/{meter.unit}{#if tariff.base_fee_monthly}{' · '}{formatCurrency(tariff.base_fee_monthly, costSummary?.currency ?? 'EUR', $numberLocale)} {$t('monthly base fee')}{/if}{#if canEditTariffs}<Button size="small" variant="ghost" type="button" onclick={() => editTariff(tariff)}>{$t('Edit')}</Button><Button size="small" variant="ghost" type="button" onclick={() => { tariffToDelete = tariff; tariffDeleteOpen = true; }}>{$t('Delete')}</Button>{/if}</span></li>{/each}</ul>{:else}<EmptyState variant="compact" title={$t('No tariffs have been added.')} class="mt-4" />{/if}
			{#if canCreateTariffs || (editingTariffId !== null && canEditTariffs)}<form class="mt-5 grid gap-3 border-t border-line pt-5 sm:grid-cols-2 lg:grid-cols-4" onsubmit={saveTariff}>
				<label class="text-sm font-medium text-ink-secondary">{$t('Valid from')}<Input variant="soft" bind:value={tariffDate} type="date" required class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink" /></label>
				<label class="text-sm font-medium text-ink-secondary">{$t('Price per unit')} ({meter.unit})<Input variant="soft" bind:value={tariffPrice} inputmode="decimal" required class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink" /></label>
				<label class="text-sm font-medium text-ink-secondary">{$t('Monthly base fee')}<Input variant="soft" bind:value={tariffBaseFee} inputmode="decimal" class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink" /></label>
				<label class="text-sm font-medium text-ink-secondary">{$t('Monthly advance payment')}<Input variant="soft" bind:value={tariffAdvance} inputmode="decimal" class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink" /></label>
				<label class="text-sm font-medium text-ink-secondary sm:col-span-2">{$t('Note')}<Input variant="soft" bind:value={tariffNote} maxlength={2000} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink" /></label>
				<div class="flex items-end gap-2"><Button size="medium" variant="primary" type="submit" disabled={saving}>{$t(saving ? 'Saving…' : editingTariffId === null ? 'Save tariff' : 'Update tariff')}</Button>{#if editingTariffId !== null}<Button size="medium" variant="ghost" type="button" onclick={cancelTariffEdit}>{$t('Cancel')}</Button>{/if}</div>
			</form>{/if}
		</Card>
		</Tabs.Content>

		<Tabs.Content value="readings" class="mt-8">
		<p class="mb-4 text-sm leading-6 text-ink-muted">{$t('Readings are cumulative. Consumption is calculated from adjacent dates in chronological order.')}</p>
		<div class="grid gap-8">
			{#if canCreate}
				<Modal bind:open={readingModalOpen} title={$t('Add reading')}>
					<form class="mt-5 space-y-4" onsubmit={saveReading}>
						{#if error}<Notice tone="error" message={error} />{/if}
						<label class="block text-sm font-medium text-ink-secondary">{$t("Reading date")}<Input variant="soft" bind:value={readingDate} type="date" required class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
						<label class="block text-sm font-medium text-ink-secondary">{$t("Cumulative value")} <span class="font-normal text-ink-subtle">({meter.unit})</span><Input variant="soft" bind:value={() => readingValue, (value) => (readingValue = value == null ? '' : String(value))} type="number" min={0} step={1} required inputmode="numeric" class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder="1234" /></label>
						<div class="block text-sm font-medium text-ink-secondary"><label for="markdown-field-3">{$t("Note")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span></label><MarkdownEditor id="markdown-field-3" bind:value={readingNote} maxlength={2000} rows={2} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Meter display or context")} /></div>
						<label class="block text-sm font-medium text-ink-secondary">{$t("Meter photo")} <span class="font-normal text-ink-subtle">{$t("(optional, max 5 MB)")}</span><Input variant="file" type="file" accept="image/jpeg,image/png,image/webp" onchange={(event) => { readingPhoto = event.currentTarget.files?.[0] ?? null; }} class="mt-2" /></label>
						<Button size="medium" variant="primary" type="submit" disabled={saving} class="w-full disabled:cursor-wait disabled:opacity-60">{$t(saving ? 'Saving…' : ACTION_LABELS.add)}</Button>
					</form>
				</Modal>
			{/if}

			<section aria-labelledby="history-heading">
				<div class="flex flex-wrap items-end justify-between gap-3"><div><p class="text-sm font-medium text-accent-ink">{$t("Reading history")}</p><h2 id="history-heading" class="mt-1 text-xl font-semibold text-ink">{$t("Chronological record")}</h2></div><span class="text-xs text-ink-subtle">{formatNumber(readings.length)} {$t("recent readings")}</span></div>
				{#if readings.length === 0}
					<EmptyState title={$t('No readings yet.')} description="Save the current register value. The next reading will establish the first usage interval." class="mt-4" />
				{:else}
				<ol class="mt-4 space-y-3">
					{#each [...readings].reverse() as reading (reading.id)}
						<Card as="li" variant={reading.alert ? 'warning' : 'surface'} class={['p-4 sm:p-5', reading.alert && 'border-warning/30 bg-warning/[0.06]']}>
							<div class="flex flex-wrap items-start justify-between gap-4">
								<div><div class="flex flex-wrap items-center gap-2"><time datetime={reading.reading_date} class="font-semibold text-ink">{formatDate(reading.reading_date)}</time>{#if reading.alert}<Badge class="bg-warning/15 px-2 py-0.5 font-semibold text-warning border-0 leading-4 whitespace-normal">{$t("Usage alert")}</Badge>{/if}{#if reading.revision_count > 0}<Badge class="border-line-strong px-2 py-0.5 text-ink-muted font-normal leading-4 whitespace-normal">{formatNumber(reading.revision_count)} {$t(reading.revision_count === 1 ? 'correction' : 'corrections')}</Badge>{/if}</div><p class="mt-2 text-2xl font-semibold tracking-tight text-ink">{formatMeasurement(reading.value, reading.unit)} <span class="text-sm font-medium text-ink-muted">{reading.unit}</span></p></div>
								<div class="min-w-36 text-left sm:text-right"><span class="block text-xs text-ink-subtle">{$t("Since previous")}</span><span class="mt-1 block text-base font-semibold {reading.alert ? 'text-warning' : 'text-accent-ink'}">{formatMeasurement(reading.consumption_since_previous, meter.unit)} {reading.consumption_since_previous === null ? '' : reading.unit}</span>{#if reading.days_since_previous !== null}<span class="mt-1 block text-xs text-ink-subtle">{$t('{count} days since the previous reading', { count: reading.days_since_previous })}</span>{/if}</div>
							</div>
							{#if reading.note}<Markdown class="mt-3 text-sm leading-6 text-ink-secondary" value={reading.note} />{/if}
							{#if reading.photo_url}<a href={reading.photo_url} target="_blank" rel="noreferrer" class="mt-3 inline-flex rounded-xl bg-surface-subtle p-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink"><img src={reading.photo_url} alt={$t('Meter photo for {date}', { date: formatDate(reading.reading_date) })} loading="lazy" class="max-h-36 max-w-48 rounded-md object-cover" /></a>{/if}
							<div class="mt-4 flex flex-wrap gap-3 border-t border-line pt-3">
								{#if reading.can_edit}<RowActions onEdit={() => beginCorrection(reading)} onDelete={() => { readingToDelete = reading; readingDeleteOpen = true; }} />{/if}
								{#if reading.revision_count > 0}<Button variant="ghost" type="button" onclick={() => void loadRevisions(reading.id)} class="rounded-lg px-2 py-1 text-sm font-medium text-ink-secondary hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">{$t(revisionsByReading[reading.id] ? (revisionsByReading[reading.id].length ? 'Hide correction history' : 'Correction history') : 'Correction history')}</Button>{/if}
							</div>
							{#if editingReadingId === reading.id}
								<Modal bind:open={correctionModalOpen} title={$t('Edit meter reading')}>
								<Card as="form" variant="inset" class="mt-4 grid gap-3 p-4 sm:grid-cols-2" onsubmit={saveCorrection}>
									<label class="block text-sm font-medium text-ink-secondary">{$t("Corrected date")}<Input variant="soft" bind:value={correctionDate} type="date" required class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
									<label class="block text-sm font-medium text-ink-secondary">{$t("Corrected value (")}{reading.unit})<Input variant="soft" bind:value={correctionValue} required inputmode="decimal" class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></label>
									<div class="block text-sm font-medium text-ink-secondary sm:col-span-2"><label for="markdown-field-4">{$t("Note")}</label><MarkdownEditor id="markdown-field-4" bind:value={correctionNote} maxlength={2000} rows={2} class="mt-2 w-full rounded-xl border surface-inset px-3 py-2 text-sm text-ink outline-none focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /></div>
									<label class="block text-sm font-medium text-ink-secondary sm:col-span-2">{$t("Reason for correction")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span><Input variant="soft" bind:value={correctionReason} maxlength={500} class="mt-2 min-h-10 w-full rounded-xl border surface-inset px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Explain why the original reading changed")} /></label>
									<div class="flex flex-wrap gap-2 sm:col-span-2"><Button size="medium" variant="primary" type="submit" disabled={correcting} class="disabled:opacity-50">{$t(correcting ? 'Saving…' : ACTION_LABELS.save)}</Button><Button size="medium" variant="ghost" type="button" onclick={() => { editingReadingId = null; correctionModalOpen = false; }}>{$t(ACTION_LABELS.cancel)}</Button></div>
								</Card>
								</Modal>
							{/if}
							{#if revisionsByReading[reading.id]?.length}
							<Card variant="inset" class="mt-3 p-3"><ol class="space-y-2" aria-label={$t("Correction history")}>{#each revisionsByReading[reading.id] as revision (revision.id)}<li class="border-l-2 border-line-strong pl-3 text-sm"><p class="font-medium text-ink-secondary">{formatDate(revision.old_reading_date)}: {formatMeasurement(revision.old_value, reading.unit)} → {formatDate(revision.new_reading_date)}: {formatMeasurement(revision.new_value, reading.unit)} {reading.unit}</p>{#if revision.reason}<p class="mt-1 text-ink-muted">{revision.reason}</p>{/if}<time class="mt-1 block text-xs text-ink-subtle">{formatDateTime(revision.changed_at)}</time></li>{/each}</ol></Card>
							{:else if revisionsLoading === reading.id}<Skeleton variant="list" label={$t("Loading correction history…")} class="mt-3" />{:else if revisionErrors[reading.id]}<ErrorState message={$t("Correction history is unavailable.")} retry={() => void loadRevisions(reading.id)} class="mt-3" />{:else if revisionsByReading[reading.id]}<EmptyState variant="compact" title={$t('No corrections recorded.')} class="mt-3" />{/if}
						</Card>
					{/each}
				</ol>
				{/if}
			</section>
		</div>
		</Tabs.Content>
		<Tabs.Content value="settings" class="mt-8">
			<Card as="section" variant="surface" class=" p-5 sm:p-7">
				<h2 class="text-xl font-semibold text-ink">{$t('Settings')}</h2>
				<dl class="mt-5 grid gap-4 sm:grid-cols-2">
					<div><dt class="text-sm text-ink-muted">{$t('Meter name')}</dt><dd class="mt-1 font-medium text-ink">{meter.name}</dd></div>
					<div><dt class="text-sm text-ink-muted">{$t('Interval alert threshold')}</dt><dd class="mt-1 font-medium text-ink">{meter.alert_threshold === null ? $t('No alert') : `${formatMeasurement(meter.alert_threshold, meter.unit)} ${meter.unit}`}</dd></div>
				</dl>
			</Card>
		</Tabs.Content>
		</RecordTabs>
		{#if readingToDelete}<ConfirmModal bind:open={readingDeleteOpen} title={$t('Delete reading?')} message={$t('Delete this meter reading and its correction history? The neighboring consumption intervals will be recalculated.')} busy={deletingReading} onConfirm={() => void deleteReading()} />{/if}
		{#if tariffToDelete}<ConfirmModal bind:open={tariffDeleteOpen} title={$t('Delete tariff?')} message={$t('Deleting this tariff changes historical cost calculations for the meter.')} busy={deletingTariff} onConfirm={() => void deleteTariff()} />{/if}
	</section>
{:else}
	<Card as="section" variant="danger" class="mx-auto max-w-2xl p-6 sm:p-8">
		<p class="text-sm font-medium text-danger">{$t("Meter unavailable")}</p>
		<h1 class="mt-2 text-2xl font-semibold tracking-tight text-ink">{$t("This meter could not be opened.")}</h1>
		<ErrorState
			class="mt-3"
			message={loadError || $t("It may have been removed, Utilities may be disabled, or you may not have a record-level grant.")}
			retry={() => void loadMeter()}
		/>
		<a href="/modules/utilities" class="mt-6 inline-flex rounded-xl bg-surface-subtle px-4 py-2.5 text-sm font-semibold text-ink-secondary hover:bg-line/60">{$t("Back to Utilities")}</a>
	</Card>
{/if}
