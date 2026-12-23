<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import { chartTip } from '#lib/ui/chart-tip';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import { Card } from '#lib/components/ui/card/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import Notice from '#lib/ui/Notice.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { formatDate, t, uiLanguage } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { formatMeasurement, formatNumber } from '#lib/number-format';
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
			: formatMeasurement(value);
	}
</script>

<svelte:head>
	<title>{$t("Analytics")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Build private charts from the household data you can access.")} />
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading area="Data" title="Analytics" description="Choose an available data table, its date, measure and grouping columns, and the chart type.">
		{#snippet actions()}
			{#if canCreate}<Button size="small" variant="secondary" type="button" onclick={() => (createOpen = true)}>{$t(ACTION_LABELS.add)}</Button>{/if}
		{/snippet}
	</PageHeading>

	{#if error}<Notice tone="error" message={error} class="mt-5" />{/if}
	{#if message}<Notice tone="success" message={message} class="mt-5" />{/if}

	<Card as="section" variant="glass" class="mt-6 p-4 sm:p-6 print:break-after-page" aria-labelledby="report-heading">
		<div class="flex flex-wrap items-end justify-between gap-4 print:hidden">
			<div>
				<h2 id="report-heading" class="text-xl font-semibold text-ink">{$t('Monthly report and yearly review')}</h2>
				<p class="mt-1 text-sm text-ink-secondary">{$t('Compare a period with the one before it.')}</p>
			</div>
			<div class="flex flex-wrap items-end gap-3">
				<label class="text-sm text-ink-secondary">{$t('Year')}<Input type="number" min="2000" max="2100" bind:value={reportYear} class="mt-1 w-28" /></label>
				<label class="text-sm text-ink-secondary">{$t('Period')}<NativeSelect.Root variant="glass" bind:value={reportMonth} class="mt-1 w-40"><NativeSelect.Option value={null}>{$t('Full year')}</NativeSelect.Option>{#each Object.entries(monthLabels) as [value, label] (value)}<NativeSelect.Option value={Number(value)}>{$t(label)}</NativeSelect.Option>{/each}</NativeSelect.Root></label>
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
		<Card as="section" variant="glass" class="p-4 sm:p-6" aria-labelledby="add-widget-heading">
			<div class="flex flex-wrap items-start justify-between gap-3">
				<div><h2 id="add-widget-heading" class="text-lg font-semibold text-ink">{$t("Add a chart")}</h2><p class="mt-1 text-sm text-ink-muted">{$t("Available charts follow your current module access.")}</p></div>
				<Badge class="border-line-strong px-3 py-1 font-medium text-ink-muted leading-4 whitespace-normal">{$t('{count} / 12 widgets', { count: widgets.length })}</Badge>
			</div>
			{#if catalog.length === 0}
				<EmptyState variant="compact" title={$t('No data sources are available yet. Ask an administrator to enable a source module and give you read-only access.')} class="mt-5" />
			{:else}
				<form class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3" onsubmit={createWidget}>
					<label class="block text-xs font-medium text-ink-secondary">{$t('Data table')}
						<NativeSelect.Root variant="glass" bind:value={metricKey} class="mt-1.5 w-full">
							{#each catalog as metric (metric.key)}<NativeSelect.Option value={metric.key}>{$t(metric.table_label)} · {$t(metric.source_label)}</NativeSelect.Option>{/each}
						</NativeSelect.Root>
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t('Measure column')}
						<NativeSelect.Root variant="glass" bind:value={measureKey} class="mt-1.5 w-full">
							<NativeSelect.Option value="change">{$t('Change between readings')} · {selectedMetric?.measure_columns[1]}</NativeSelect.Option><NativeSelect.Option value="value">{$t('Recorded value')} · {selectedMetric?.measure_columns[0]}</NativeSelect.Option>
						</NativeSelect.Root>
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t('Group column')}
						<NativeSelect.Root variant="glass" bind:value={groupKey} class="mt-1.5 w-full">
							<NativeSelect.Option value="unit">{$t(selectedMetric?.group_columns[0] ?? 'Unit')}</NativeSelect.Option><NativeSelect.Option value="record">{$t(selectedMetric?.group_columns[1] ?? 'Record name')}</NativeSelect.Option>
						</NativeSelect.Root>
					</label>
					<p class="text-xs leading-5 text-ink-muted sm:col-span-2 xl:col-span-3">{$t('Date column')}: <code class="font-mono">{selectedMetric?.date_column}</code> · {$t('Only rows visible to your account are included.')}</p>
					<label class="block text-xs font-medium text-ink-secondary">{$t("Widget title")}
						<Input variant="glass" bind:value={title} maxlength={80} placeholder={$t(catalog.find((metric) => metric.key === metricKey)?.label ?? 'A clear title')} class="mt-1.5 min-h-11 w-full rounded-[10px] border border-line-strong bg-page px-3 text-sm text-ink placeholder:text-ink-subtle focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t("Time range")}
						<NativeSelect.Root variant="glass" bind:value={rangeKey} class="mt-1.5 w-full">
							{#each analyticsRanges as range (range.value)}<NativeSelect.Option value={range.value}>{$t(range.label)}</NativeSelect.Option>{/each}
						</NativeSelect.Root>
					</label>
					<label class="block text-xs font-medium text-ink-secondary">{$t("Chart type")}
						<NativeSelect.Root variant="glass" bind:value={chartType} class="mt-1.5 w-full">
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
		<EmptyState class="mt-6" title={$t('Your dashboard is ready to configure.')} description="Add a chart to compare reading values or changes across the utility and vehicle records you can view." actionLabel={canCreate ? ACTION_LABELS.add : undefined} onAction={canCreate ? () => (createOpen = true) : undefined} />
	{:else}
		<div class="mt-6 grid gap-4 xl:grid-cols-2">
			{#each widgets as widget (widget.id)}
				<Card as="article" variant="glass" class="min-w-0 rounded-[20px] p-4 sm:p-6">
					<div class="flex flex-wrap items-start justify-between gap-3">
						<div class="min-w-0"><p class="text-xs font-medium text-accent-ink">{catalog.find((metric) => metric.key === widget.metric_key)?.source_label ?? 'Source unavailable'} · {analyticsRanges.find((range) => range.value === widget.range_key)?.label}</p><h2 class="mt-1 truncate text-xl font-semibold text-ink">{widget.title}</h2></div>
						{#if canEdit}<Button variant="ghost" type="button" onclick={() => beginEdit(widget)} class="shrink-0 rounded-lg border border-line-strong px-3 py-2 text-xs font-semibold text-ink-secondary transition hover:border-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">{$t("Configure")}</Button>{/if}
					</div>

					{#if !widget.available}
						<Alert variant="plain" role="status" class="mt-5 rounded-xl border border-line bg-page p-4 text-sm leading-6 text-ink-muted">{$t("This source is no longer available to your account. Its records are not loaded. The widget will return when read-only access is restored.")}</Alert>
					{:else if widget.series.length === 0}
						<EmptyState variant="compact" title={$t('No visible records match this time range.')} class="mt-5" />
					{:else}
						<div class="mt-5 grid gap-4">
							{#each widget.series as series (series.label)}
								<Card as="section" variant="inset" class="min-w-0 p-3 sm:p-4" aria-label={$t('{series} series', { series: series.label })}>
							<div class="flex flex-wrap items-baseline justify-between gap-2"><p class="text-sm font-semibold text-ink">{series.label}</p><p class="text-xs text-ink-muted">{$t("Total")} <span class="font-semibold tabular-nums text-ink-secondary">{displayedValue(series.total, false)} {series.unit}</span></p></div>
									<div class="mt-3 min-w-0">
										<svg viewBox="0 0 720 210" preserveAspectRatio="none" class="h-44 w-full overflow-visible sm:h-48" role="img" aria-label={`${widget.title}, ${series.label}, ${$t('range')} ${analyticsRanges.find((range) => range.value === widget.range_key)?.label}`}>
											<line x1="28" y1="174" x2="692" y2="174" stroke="#334155" stroke-width="1" />
											{#if widget.chart_type === 'line'}
												{@const values = series.values.map((value) => Math.max(0, Number(value) || 0))}
												{@const maximum = Math.max(1, ...values)}
												{@const points = values.map((value, index) => `${values.length === 1 ? 360 : 34 + index * (652 / (values.length - 1))},${166 - (value / maximum) * 132}`).join(' ')}
												{#if values.length > 1}<polyline points={points} fill="none" stroke="#67e8f9" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />{/if}
												{#each values as value, index (index)}
													{@const x = values.length === 1 ? 360 : 34 + index * (652 / (values.length - 1))}
													{@const y = 166 - (value / maximum) * 132}
									<circle cx={x} cy={y} r="3.5" fill="#67e8f9" /><circle use:chartTip={`${widget.periods[index]}: ${displayedValue(series.values[index], false)} ${series.unit}`} cx={x} cy={y} r="12" fill="transparent" />
												{/each}
											{:else}
												{@const values = series.values.map((value) => Math.max(0, Number(value) || 0))}
												{@const maximum = Math.max(1, ...values)}
												{@const slot = 652 / Math.max(1, values.length)}
												{#each values as value, index (index)}
													{@const height = value === 0 ? 0 : Math.max(2, (value / maximum) * 132)}
									<rect use:chartTip={`${widget.periods[index]}: ${displayedValue(series.values[index], false)} ${series.unit}`} x={34 + index * slot + slot * 0.16} y={166 - height} width={Math.max(1, slot * 0.68)} height={height} rx="3" fill="#67e8f9" opacity="0.88" />
												{/each}
											{/if}
											<text x="30" y="198" fill="#94a3b8" font-size="11">{widget.periods.length ? periodLabel(widget.periods[0], widget.range_key) : ''}</text>
											<text x="690" y="198" text-anchor="end" fill="#94a3b8" font-size="11">{widget.periods.length ? periodLabel(widget.periods[widget.periods.length - 1], widget.range_key) : ''}</text>
										</svg>
									</div>
								</Card>
							{/each}
						</div>
					{/if}

					{#if editingId === widget.id}
						<Modal bind:open={editOpen} title={$t('Edit widget')}>
						<Card as="form" variant="inset" class="mt-4 grid gap-3 p-4 sm:grid-cols-2" onsubmit={(event) => { event.preventDefault(); void saveWidget(widget); }}>
							<label class="block text-xs font-medium text-ink-secondary">{$t("Widget title")}<Input variant="glass" bind:value={editTitle} maxlength={80} required class="mt-1.5 min-h-10 w-full rounded-[10px] border border-line-strong bg-page px-3 text-sm text-ink focus:border-accent-ink focus:outline-none max-sm:text-base" /></label>
							<label class="block text-xs font-medium text-ink-secondary">{$t("Time range")}<NativeSelect.Root variant="glass" bind:value={editRange} class="mt-1.5 w-full">{#each analyticsRanges as range (range.value)}<NativeSelect.Option value={range.value}>{$t(range.label)}</NativeSelect.Option>{/each}</NativeSelect.Root></label>
							<label class="block text-xs font-medium text-ink-secondary">{$t("Chart type")}<NativeSelect.Root variant="glass" bind:value={editChart} class="mt-1.5 w-full"><NativeSelect.Option value="line">{$t("Line")}</NativeSelect.Option><NativeSelect.Option value="bar">{$t("Bars")}</NativeSelect.Option></NativeSelect.Root></label>
			<label class="block text-xs font-medium text-ink-secondary">{$t('Measure column')}<NativeSelect.Root variant="glass" bind:value={editMeasure} class="mt-1.5 w-full"><NativeSelect.Option value="change">{$t('Change between readings')}</NativeSelect.Option><NativeSelect.Option value="value">{$t('Recorded value')}</NativeSelect.Option></NativeSelect.Root></label>
			<label class="block text-xs font-medium text-ink-secondary">{$t('Group column')}<NativeSelect.Root variant="glass" bind:value={editGroup} class="mt-1.5 w-full"><NativeSelect.Option value="unit">{$t('Unit')}</NativeSelect.Option><NativeSelect.Option value="record">{$t('Record name')}</NativeSelect.Option></NativeSelect.Root></label>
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
