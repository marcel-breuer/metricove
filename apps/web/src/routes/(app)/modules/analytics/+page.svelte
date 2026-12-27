<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Chart from '#lib/ui/Chart.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import Notice from '#lib/ui/Notice.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { formatDate, numberLocale, t, uiLanguage } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { formatMeasurement, formatNumber } from '#lib/number-format';
	import { MoreHorizontal } from '@lucide/svelte';
	import {
		analyticsRanges,
		type AnalyticsChartType,
		type AnalyticsMetric,
		type AnalyticsRange,
		type AnalyticsResponse,
		type AnalyticsWidget
	} from '#lib/analytics';
	import { fetchAnalyticsReport, type AnalyticsReport } from '#lib/analytics-reports';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'analytics'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canEdit = $derived(access?.capabilities.edit ?? false);

	let catalog = $state<AnalyticsMetric[]>([]);
	const selectedMetric = $derived(catalog.find((metric) => metric.key === metricKey));
	let widgets = $state<AnalyticsWidget[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let loadError = $state('');
	let reportError = $state('');
	let reportLoading = $state(false);
	let error = $state('');
	let message = $state('');
	let metricKey = $state('');
	let title = $state('');
	let rangeKey = $state<AnalyticsRange>('30d');
	let chartType = $state<AnalyticsChartType>('line');
	let measureKey = $state<'change' | 'value'>('change');
	let groupKey = $state<'unit' | 'record'>('unit');
	let editingId = $state<number | null>(null);
	let createOpen = $state(false);
	let editOpen = $state(false);
	let widgetToRemove = $state<AnalyticsWidget | null>(null);
	let removeOpen = $state(false);
	let editTitle = $state('');
	let editRange = $state<AnalyticsRange>('30d');
	let editChart = $state<AnalyticsChartType>('line');
	let editMeasure = $state<'change' | 'value'>('change');
	let editGroup = $state<'unit' | 'record'>('unit');
	let reportYear = $state(new Date().getFullYear());
	let reportMonth = $state<number | null>(new Date().getMonth() + 1);
	let report = $state<AnalyticsReport | null>(null);
	const reportLabels: Record<string, string> = { utilities: 'Utilities', vehicles: 'Vehicles', tasks: 'Completed tasks', meal_planning: 'Meals planned', recipes: 'Meals cooked', shopping: 'Shopping activity', pantry: 'Pantry activity' };
	const monthLabels: Record<number, string> = { 1: 'January', 2: 'February', 3: 'March', 4: 'April', 5: 'May', 6: 'June', 7: 'July', 8: 'August', 9: 'September', 10: 'October', 11: 'November', 12: 'December' };

	$effect(() => {
		if (!shell.loading && canView) void loadDashboard();
		else if (!shell.loading) loading = false;
	});

	async function api<T extends AnalyticsResponse>(path: string, method = 'GET', body?: object): Promise<T> {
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
		if (!response.ok) throw new Error(firstError(result) || result.message || 'Analytics could not complete that request.');
		return result as T;
	}

	async function loadDashboard(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const result = await api<AnalyticsResponse>('/api/analytics/dashboard');
			catalog = result.catalog ?? [];
			widgets = result.widgets ?? [];
			if (!catalog.some((metric) => metric.key === metricKey)) metricKey = catalog[0]?.key ?? '';
		} catch {
			loadError = 'Analytics could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function loadReport(): Promise<void> {
		reportError = '';
		reportLoading = true;
		try {
			report = await fetchAnalyticsReport(reportYear, reportMonth);
		} catch {
			reportError = 'Analytics could not be loaded.';
		} finally {
			reportLoading = false;
		}
	}

	async function createWidget(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!metricKey || saving) return;
		saving = true;
		error = '';
		message = '';
		try {
			await api<AnalyticsResponse>('/api/analytics/widgets', 'POST', {
				metric_key: metricKey,
				title: title.trim() || undefined,
				range_key: rangeKey,
				chart_type: chartType,
				measure_key: measureKey,
				group_key: groupKey
			});
			title = '';
			message = 'Widget added to your dashboard.';
			createOpen = false;
			await loadDashboard();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The widget could not be added.';
		} finally {
			saving = false;
		}
	}

	function beginEdit(widget: AnalyticsWidget): void {
		editOpen = true;
		editingId = widget.id;
		editTitle = widget.title;
		editRange = widget.range_key;
		editChart = widget.chart_type;
			editMeasure = widget.measure_key;
			editGroup = widget.group_key;
	}

	async function saveWidget(widget: AnalyticsWidget): Promise<void> {
		if (saving || editingId !== widget.id) return;
		saving = true;
		error = '';
		message = '';
		try {
			await api<AnalyticsResponse>(`/api/analytics/widgets/${widget.id}`, 'PATCH', {
				expected_version: widget.version,
				title: editTitle.trim(),
				range_key: editRange,
				chart_type: editChart,
				measure_key: editMeasure,
				group_key: editGroup
			});
			editingId = null;
			editOpen = false;
			message = 'Widget settings saved.';
			await loadDashboard();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The widget could not be updated.';
		} finally {
			saving = false;
		}
	}

	async function removeWidget(widget: AnalyticsWidget): Promise<void> {
		if (saving) return;
		saving = true;
		error = '';
		message = '';
		try {
			await api<AnalyticsResponse>(`/api/analytics/widgets/${widget.id}`, 'DELETE');
			if (editingId === widget.id) editingId = null;
			message = 'Widget removed.';
			widgetToRemove = null;
			removeOpen = false;
			await loadDashboard();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The widget could not be removed.';
		} finally {
			saving = false;
		}
	}

	function periodLabel(value: string, range: AnalyticsRange): string {
		if (range === '12m') return formatDate(new Date(`${value}-01T00:00:00Z`), { month: 'short', year: '2-digit', timeZone: 'UTC' });
		const date = new Date(`${value}T00:00:00Z`);
		return formatDate(date, { month: 'short', day: 'numeric', timeZone: 'UTC' });
	}

	function displayedValue(value: string | number, currency: boolean): string {
		return currency
			? formatNumber(value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
			: formatMeasurement(value, undefined, $numberLocale);
	}

	function displayedWidgetTitle(widget: AnalyticsWidget): string {
		const metric = catalog.find((entry) => entry.key === widget.metric_key);
		return metric && widget.title === metric.label ? $t(metric.label) : widget.title;
	}

	function analyticsPoints(series: AnalyticsWidget['series'][number], periods: string[], range: AnalyticsRange) {
		return series.values.map((value, index) => {
			const parsed = value.trim() === '' ? Number.NaN : Number(value);
			return {
				label: periods[index] ? periodLabel(periods[index], range) : String(index + 1),
				value: Number.isFinite(parsed) ? parsed : null
			};
		});
	}

	function seriesChange(series: AnalyticsWidget['series'][number]): string {
		const latestValue = series.values.at(-1);
		const previousValue = series.values.at(-2);
		if (latestValue === undefined || previousValue === undefined || latestValue.trim() === '' || previousValue.trim() === '') return $t('No previous period to compare.');
		const latest = Number(latestValue);
		const previous = Number(previousValue);
		if (!Number.isFinite(latest) || !Number.isFinite(previous)) return $t('No previous period to compare.');
		const difference = latest - previous;
		if (difference === 0) return $t('Same as the previous period.');
		const amount = `${displayedValue(Math.abs(difference), false)}${series.unit ? ` ${series.unit}` : ''}`;
		return difference > 0
			? $t('{measurement} more than the previous period.', { measurement: amount })
			: $t('{measurement} less than the previous period.', { measurement: amount });
	}
</script>

<svelte:head>
	<title>{$t("Analytics")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Build private charts from the household data you can access.")} />
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading area="Data" title="Analytics" class="analytics-page-heading">
		{#snippet actions()}
			{#if canCreate}<Button size="medium" variant="primary" type="button" onclick={() => (createOpen = true)}>{$t(ACTION_LABELS.add)}</Button>{/if}
		{/snippet}
	</PageHeading>

	{#if error}<Notice tone="error" message={error} class="mt-5" />{/if}
	{#if message}<Notice tone="success" message={message} class="mt-5" />{/if}

	<Card as="section" variant="surface" class="mt-6 p-4 sm:p-6 print:break-after-page" aria-labelledby="report-heading">
			<div class="grid gap-4 print:hidden lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
			<div>
				<h2 id="report-heading" class="text-xl font-semibold text-ink">{$t('Monthly report and yearly review')}</h2>
				<p class="mt-1 text-sm text-ink-secondary">{$t('Compare a period with the one before it.')}</p>
			</div>
			<div class="grid gap-3 sm:grid-cols-[7rem_10rem_auto_auto] sm:items-end">
				<label class="block text-sm text-ink-secondary">{$t('Year')}<Input type="number" min="2000" max="2100" bind:value={reportYear} class="mt-1 w-full" /></label>
				<label class="block text-sm text-ink-secondary">{$t('Period')}<NativeSelect.Root variant="soft" bind:value={reportMonth} class="mt-1 w-full"><NativeSelect.Option value={null}>{$t('Full year')}</NativeSelect.Option>{#each Object.entries(monthLabels) as [value, label] (value)}<NativeSelect.Option value={Number(value)}>{$t(label)}</NativeSelect.Option>{/each}</NativeSelect.Root></label>
				<Button size="small" variant="secondary" onclick={loadReport} disabled={reportLoading}>{$t('View report')}</Button>
				<Button size="small" variant="secondary" onclick={() => window.print()}>{$t('Print report')}</Button>
			</div>
		</div>
		{#if reportLoading}
			<Skeleton variant="list" label={$t('Loading analytics report…')} class="mt-4" />
		{:else if reportError}
			<ErrorState message={reportError} retry={() => void loadReport()} class="mt-4" />
		{:else if report}
			<p class="mt-4 text-sm text-ink-secondary">{report.period.from} – {report.period.to} · {$t('Compared with')} {report.comparison.from} – {report.comparison.to}</p>
			<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
				{#each Object.entries(report.sections) as [key, values] (key)}
					<Card as="article" variant="default" class="p-4">
						<h3 class="font-semibold text-ink">{$t(reportLabels[key] ?? key)}</h3>
						{#if 'breakdown' in values}
							<p class="mt-3 text-sm font-medium text-ink">{$t('Readings')}: {formatNumber(values.readings.current)} ({$t('Previous period')}: {formatNumber(values.readings.previous)})</p>
							{#each values.breakdown as row (row.label)}
								<p class="mt-2 text-sm text-ink-secondary">{row.label}: {displayedValue(row.current, false)} · {$t('Previous period')}: {displayedValue(row.previous, false)} · {$t('Change')}: {displayedValue(row.delta, false)} {row.percent_delta === null ? '' : `(${formatNumber(row.percent_delta, { maximumFractionDigits: 1 })}%)`}</p>
							{/each}
						{:else if 'distance_breakdown' in values}
							<p class="mt-3 text-sm font-medium text-ink">{$t('Distance')}</p>
							{#each values.distance_breakdown as row (row.label)}
								<p class="mt-1 text-sm text-ink-secondary">{row.label}: {displayedValue(row.current, false)} · {$t('Previous period')}: {displayedValue(row.previous, false)} · {$t('Change')}: {displayedValue(row.delta, false)} {row.percent_delta === null ? '' : `(${formatNumber(row.percent_delta, { maximumFractionDigits: 1 })}%)`}</p>
							{/each}
							<p class="mt-3 text-sm font-medium text-ink">{$t('Cost')}</p>
							{#each values.cost_breakdown as row (row.label)}
								<p class="mt-1 text-sm text-ink-secondary">{row.label}: {displayedValue(row.current, true)} · {$t('Previous period')}: {displayedValue(row.previous, true)} · {$t('Change')}: {displayedValue(row.delta, true)} {row.percent_delta === null ? '' : `(${formatNumber(row.percent_delta, { maximumFractionDigits: 1 })}%)`}</p>
							{/each}
						{:else}
							<p class="mt-3 text-2xl tabular-nums text-ink">{formatNumber(values.current)}</p>
							<p class="mt-1 text-sm text-ink-secondary">{$t('Previous period')}: {formatNumber(values.previous)}</p>
							<p class="mt-1 text-sm text-ink-secondary">{$t('Change')}: {formatNumber(values.delta)} {values.percent_delta === null ? '' : `(${formatNumber(values.percent_delta, { maximumFractionDigits: 1 })}%)`}</p>
						{/if}
					</Card>
				{/each}
			</div>
		{/if}
	</Card>

	{#if canCreate}
		<Modal bind:open={createOpen} title={$t('Add a chart')} description={$t('Available charts follow your current module access.')}>
		<Card as="section" variant="surface" class="p-4 sm:p-6" aria-labelledby="add-widget-heading">
			<div class="flex flex-wrap items-start justify-between gap-3">
				<div><h2 id="add-widget-heading" class="text-lg font-semibold text-ink">{$t("Add a chart")}</h2><p class="mt-1 text-sm text-ink-muted">{$t("Available charts follow your current module access.")}</p></div>
				<Badge class="border-line-strong px-3 py-1 font-medium text-ink-muted leading-4 whitespace-normal">{$t('{count} / 12 widgets', { count: widgets.length })}</Badge>
			</div>
			{#if catalog.length === 0}
				<EmptyState variant="compact" title={$t('No data sources are available yet. Ask an administrator to enable a source module and give you read-only access.')} class="mt-5" />
			{:else}
				<form class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3" onsubmit={createWidget}>
					<label class="block text-xs font-medium text-ink-secondary">{$t('Data table')}
						<NativeSelect.Root variant="soft" bind:value={metricKey} class="mt-1.5 w-full">
							{#each catalog as metric (metric.key)}<NativeSelect.Option value={metric.key}>{$t(metric.table_label)} · {$t(metric.source_label)}</NativeSelect.Option>{/each}
						</NativeSelect.Root>
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t('Measure column')}
						<NativeSelect.Root variant="soft" bind:value={measureKey} class="mt-1.5 w-full">
							<NativeSelect.Option value="change">{$t('Change between readings')} · {selectedMetric?.measure_columns[1]}</NativeSelect.Option><NativeSelect.Option value="value">{$t('Recorded value')} · {selectedMetric?.measure_columns[0]}</NativeSelect.Option>
						</NativeSelect.Root>
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t('Group column')}
						<NativeSelect.Root variant="soft" bind:value={groupKey} class="mt-1.5 w-full">
							<NativeSelect.Option value="unit">{$t(selectedMetric?.group_columns[0] ?? 'Unit')}</NativeSelect.Option><NativeSelect.Option value="record">{$t(selectedMetric?.group_columns[1] ?? 'Record name')}</NativeSelect.Option>
						</NativeSelect.Root>
					</label>
					<p class="text-xs leading-5 text-ink-muted sm:col-span-2 xl:col-span-3">{$t('Date column')}: <code class="font-mono">{selectedMetric?.date_column}</code> · {$t('Only rows visible to your account are included.')}</p>
					<label class="block text-xs font-medium text-ink-secondary">{$t("Widget title")}
						<Input variant="soft" bind:value={title} maxlength={80} placeholder={$t(catalog.find((metric) => metric.key === metricKey)?.label ?? 'A clear title')} class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink placeholder:text-ink-subtle focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t("Time range")}
						<NativeSelect.Root variant="soft" bind:value={rangeKey} class="mt-1.5 w-full">
							{#each analyticsRanges as range (range.value)}<NativeSelect.Option value={range.value}>{$t(range.label)}</NativeSelect.Option>{/each}
						</NativeSelect.Root>
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t("Chart type")}
						<NativeSelect.Root variant="soft" bind:value={chartType} class="mt-1.5 w-full">
							<NativeSelect.Option value="line">{$t("Line")}</NativeSelect.Option><NativeSelect.Option value="bar">{$t("Bars")}</NativeSelect.Option>
						</NativeSelect.Root>
					</label>
					<Button size="medium" variant="primary" disabled={saving || widgets.length >= 12} class="self-end disabled:cursor-not-allowed disabled:opacity-50">{$t(saving ? 'Saving…' : ACTION_LABELS.add)}</Button>
				</form>
			{/if}
		</Card>
		</Modal>
	{/if}

	{#if loading}
		<Skeleton variant="list" label={$t('Loading your charts…')} class="mt-6" />
	{:else if loadError}
		<ErrorState message={loadError} retry={() => void loadDashboard()} class="mt-6" />
	{:else if widgets.length === 0}
		<EmptyState class="mt-6" title={$t('Your dashboard is ready to configure.')} description={$t('Add a chart to compare reading values or changes across the utility and vehicle records you can view.')} actionLabel={canCreate ? ACTION_LABELS.add : undefined} onAction={canCreate ? () => (createOpen = true) : undefined} />
	{:else}
		<div class="mt-6 grid items-start gap-4 xl:grid-cols-2">
			{#each widgets as widget (widget.id)}
				<Card as="article" variant="surface" class="min-w-0  p-4 sm:p-6">
					<div class="flex flex-wrap items-start justify-between gap-3">
						<div class="min-w-0"><p class="text-xs font-medium text-ink-muted">{$t(catalog.find((metric) => metric.key === widget.metric_key)?.source_label ?? 'Source unavailable')} · {$t(analyticsRanges.find((range) => range.value === widget.range_key)?.label ?? 'Last 30 days')}</p><h2 class="mt-1 break-words text-xl font-semibold text-ink">{displayedWidgetTitle(widget)}</h2></div>
						{#if canEdit}<DropdownMenu.Root>
							<DropdownMenu.Trigger>
								{#snippet child({ props })}<Button {...props} type="button" size="medium" variant="secondary" aria-label={`${$t('Actions')}: ${displayedWidgetTitle(widget)}`} class="shrink-0"><MoreHorizontal class="size-4" aria-hidden="true" /></Button>{/snippet}
							</DropdownMenu.Trigger>
							<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
								<DropdownMenu.Item onSelect={() => beginEdit(widget)}>{$t('Configure')}</DropdownMenu.Item>
								<DropdownMenu.Item variant="destructive" onSelect={() => { widgetToRemove = widget; removeOpen = true; }}>{$t(ACTION_LABELS.remove)}</DropdownMenu.Item>
							</DropdownMenu.Content>
						</DropdownMenu.Root>{/if}
					</div>

					{#if !widget.available}
						<Alert variant="plain" role="status" class="mt-5 rounded-xl border border-line bg-page p-4 text-sm leading-6 text-ink-muted">{$t("This source is no longer available to your account. Its records are not loaded. The widget will return when read-only access is restored.")}</Alert>
					{:else if widget.series.length === 0}
						<EmptyState variant="compact" title={$t('No visible records match this time range.')} class="mt-5" />
					{:else}
						<div class="mt-5 divide-y divide-line">
							{#each widget.series as series (series.label)}
								<section class="min-w-0 py-4 first:pt-0 last:pb-0" aria-label={$t('{series} series', { series: series.label })}>
									<div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
										<p class="text-sm font-semibold text-ink">{series.label}</p>
										<p class="text-sm tabular-nums text-ink-secondary">{$t('Total')}: <span class="font-semibold text-ink">{displayedValue(series.total, false)} {series.unit}</span></p>
										<p class="w-full text-sm text-ink-muted">{seriesChange(series)}</p>
									</div>
									<Chart
									class="mt-3"
									title={$t('Chart for {series}', { series: series.label })}
									area="data"
									kind={widget.chart_type}
									unit={series.unit}
									seriesLabel={series.label}
									formatValue={(value) => displayedValue(value, false)}
									points={analyticsPoints(series, widget.periods, widget.range_key)}
								/>
								</section>
							{/each}
						</div>
					{/if}

					{#if editingId === widget.id}
						<Modal bind:open={editOpen} title={$t('Edit widget')}>
						<Card as="form" variant="inset" class="mt-4 grid gap-3 p-4 sm:grid-cols-2" onsubmit={(event) => { event.preventDefault(); void saveWidget(widget); }}>
							<label class="block text-xs font-medium text-ink-secondary">{$t("Widget title")}<Input variant="soft" bind:value={editTitle} maxlength={80} required class="mt-1.5 min-h-10 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink focus:border-accent-ink focus:outline-none max-sm:text-base" /></label>
							<label class="block text-xs font-medium text-ink-secondary">{$t("Time range")}<NativeSelect.Root variant="soft" bind:value={editRange} class="mt-1.5 w-full">{#each analyticsRanges as range (range.value)}<NativeSelect.Option value={range.value}>{$t(range.label)}</NativeSelect.Option>{/each}</NativeSelect.Root></label>
							<label class="block text-xs font-medium text-ink-secondary">{$t("Chart type")}<NativeSelect.Root variant="soft" bind:value={editChart} class="mt-1.5 w-full"><NativeSelect.Option value="line">{$t("Line")}</NativeSelect.Option><NativeSelect.Option value="bar">{$t("Bars")}</NativeSelect.Option></NativeSelect.Root></label>
			<label class="block text-xs font-medium text-ink-secondary">{$t('Measure column')}<NativeSelect.Root variant="soft" bind:value={editMeasure} class="mt-1.5 w-full"><NativeSelect.Option value="change">{$t('Change between readings')}</NativeSelect.Option><NativeSelect.Option value="value">{$t('Recorded value')}</NativeSelect.Option></NativeSelect.Root></label>
			<label class="block text-xs font-medium text-ink-secondary">{$t('Group column')}<NativeSelect.Root variant="soft" bind:value={editGroup} class="mt-1.5 w-full"><NativeSelect.Option value="unit">{$t('Unit')}</NativeSelect.Option><NativeSelect.Option value="record">{$t('Record name')}</NativeSelect.Option></NativeSelect.Root></label>
							<div class="flex items-end gap-2"><Button size="medium" variant="primary" disabled={saving} class="disabled:opacity-50">{$t(ACTION_LABELS.save)}</Button><Button size="medium" variant="ghost" type="button" onclick={() => { editingId = null; editOpen = false; }}>{$t(ACTION_LABELS.cancel)}</Button><Button size="small" variant="ghost" type="button" disabled={saving} onclick={() => { widgetToRemove = widget; removeOpen = true; }} class="ml-auto disabled:opacity-50 text-ink-muted hover:text-destructive">{$t(ACTION_LABELS.remove)}</Button></div>
										</Card>
						</Modal>
					{/if}
				</Card>
			{/each}
		</div>
	{/if}
	{#if widgetToRemove}<ConfirmModal bind:open={removeOpen} title={$t('Remove widget?')} message={$t('Remove this chart from your dashboard?')} confirmLabel={$t(ACTION_LABELS.remove)} onConfirm={() => void removeWidget(widgetToRemove!)} />{/if}
</section>

<style>
	:global(.analytics-page-heading) {
		flex-wrap: nowrap;
		align-items: flex-start;
		gap: 0.75rem;
	}

	:global(.analytics-page-heading > div:first-child) {
		flex: 1 1 auto;
	}
</style>
