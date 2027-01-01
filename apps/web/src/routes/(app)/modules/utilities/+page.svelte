<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import Sparkline from '#lib/ui/Sparkline.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { formatDate, t, visibilityLabel } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext, onMount } from 'svelte';
	import { Droplets, Flame, RotateCw, Zap } from '@lucide/svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import Modal from '#lib/ui/Modal.svelte';
	import QuickRecordPicker from '#lib/ui/QuickRecordPicker.svelte';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Button from '#lib/ui/Button.svelte';
	import { canonicalizeDecimalInput, formatMeasurement } from '#lib/number-format';
	import { defaultVisibility } from '#lib/visibility-default';
	import { numberLocale } from '#lib/i18n';
	import { utilityMeterTypes, type UtilityMeter, type UtilityMeterType, type UtilitiesResponse, type UtilityVisibility } from '#lib/utilities';

	type UtilityMeterSummary = UtilityMeter & {
		latest_reading?: { value: string; date: string } | null;
		trend?: Array<{ end_date: string; consumption: string }>;
	};
	type UtilityListResponse = UtilitiesResponse & { meters?: UtilityMeterSummary[] };

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'utilities'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreatePrivate = $derived(access?.capabilities.create ?? false);
	const canCreateShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const readingPickerRequested = $derived(page.url.searchParams.get('new') === 'reading');

	let meters = $state<UtilityMeterSummary[]>([]);
	let loading = $state(true);
	let saving = $state(false);
	let createOpen = $state(false);
	let readingPickerOpen = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let name = $state('');
	let meterType = $state<'electricity' | 'gas' | 'water'>('electricity');
	let visibility = $state<UtilityVisibility>('private');
	let description = $state('');
	let alertThreshold = $state('');

	$effect(() => {
		if (readingPickerRequested && !shell.loading && !loading && canCreatePrivate) {
			readingPickerOpen = true;
			void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
		}
	});

	let visibilityChosen = $state(false);
	$effect(() => {
		if (createOpen && !visibilityChosen) visibility = defaultVisibility(canCreateShared);
	});

	onMount(() => { void loadMeters(); });

	async function loadMeters(): Promise<void> {
		loading = true;
		loadError = '';
		if (!canView) {
			meters = [];
			loading = false;
			return;
		}
		try {
			const response = await fetch('/api/utilities/meters', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { await goto('/login'); return; }
			const result = (await response.json()) as UtilityListResponse;
			if (!response.ok) throw new Error(result.message ?? 'Meters are unavailable. Check your access and try again.');
			meters = result.meters ?? [];
		} catch {
			loadError = 'Meters are unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function createMeter(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		if ((visibility === 'private' && !canCreatePrivate) || (visibility === 'household' && !canCreateShared)) {
			error = 'Your account does not have permission to create this meter.';
			return;
		}
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		saving = true;
		try {
			const response = await fetch('/api/utilities/meters', {
				method: 'POST', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ name, meter_type: meterType, visibility, description, alert_threshold: alertThreshold ? canonicalizeDecimalInput(alertThreshold, $numberLocale) : null })
			});
			const result = (await response.json()) as UtilitiesResponse & ApiResponse;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok || !result.meter) { error = firstError(result) || result.message || 'The meter could not be created.'; return; }
			name = ''; description = ''; alertThreshold = '';
			createOpen = false;
			message = visibility === 'household' ? 'Household meter created.' : 'Private meter created.';
			if (canView) { await goto(`/modules/utilities/${result.meter.id}`); return; }
		} catch {
			error = 'The meter could not be created. Check your connection and try again.';
		} finally {
			saving = false;
		}
	}

	function meterTileClass(type: UtilityMeterType): string {
		return {
			electricity: 'bg-area-electricity-tint text-area-electricity',
			gas: 'bg-area-gas-tint text-area-gas',
			water: 'bg-area-water-tint text-area-water'
		}[type];
	}

	function intervalChangeKey(meter: UtilityMeterSummary): string {
		const trend = meter.trend ?? [];
		if (trend.length < 2) return 'First interval recorded';
		const current = Number(trend[trend.length - 1].consumption);
		const previous = Number(trend[trend.length - 2].consumption);
		if (!Number.isFinite(current) || !Number.isFinite(previous)) return 'First interval recorded';
		if (current > previous) return 'More than previous interval';
		if (current < previous) return 'Less than previous interval';
		return 'Same as previous interval';
	}

	function trendValues(meter: UtilityMeterSummary): Array<number | null> {
		return (meter.trend ?? []).map(({ consumption }) => {
			const value = Number(consumption);
			return Number.isFinite(value) ? value : null;
		});
	}
</script>

<svelte:head>
	<title>{$t("Utilities")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Record household electricity, gas and water meter readings.")} />
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading area="Home & mobility" title="Utilities">
		{#snippet actions()}
			{#if canCreatePrivate && meters.length > 0}
				<Button size="medium" variant="primary" type="button" onclick={() => (readingPickerOpen = true)}>{$t('Record reading')}</Button>
			{/if}
			{#if canCreatePrivate || canCreateShared}
				<Button size="medium" variant={canCreatePrivate && meters.length > 0 ? 'secondary' : 'primary'} type="button" onclick={() => { visibilityChosen = false; visibility = defaultVisibility(canCreateShared); createOpen = true; }}>{$t('Add a meter')}</Button>
			{/if}
		{/snippet}
	</PageHeading>
	{#if message}<Notice tone="success" message={message} class="mt-6" />{/if}
	{#if error}<Notice tone="error" message={error} class="mt-6" />{/if}

	{#if canView}
		<section class="mt-8" aria-labelledby="meters-heading">
			<div class="flex items-start justify-between gap-3"><div class="min-w-0"><h2 id="meters-heading" class="text-xl font-semibold text-ink">{$t("Meters")}</h2><p class="mt-1 max-w-2xl text-sm leading-5 text-ink-muted">{$t("Private meters are visible to their owner. Shared meters are visible to members with read-only permission for Utilities.")}</p></div><Button size="small" variant="ghost" type="button" aria-label={$t('Refresh')} title={$t('Refresh')} onclick={() => void loadMeters()} disabled={loading} class="size-11 min-h-11 min-w-11 shrink-0 p-0"><RotateCw class="size-4" aria-hidden="true" /><span class="sr-only">{$t('Refresh')}</span></Button></div>
			{#if loading}
				<Skeleton variant="list" label={$t("Loading meters…")} class="mt-5" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadMeters()} class="mt-5" />
			{:else if meters.length === 0}
				<EmptyState title={$t('No meters yet.')} description="Add a private meter for your own records, or ask an active administrator to create one shared across the household." class="mt-5" />
			{:else}
				<ul class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
					{#each meters as meter (meter.id)}
						<li><Card as="a" variant="surface" href={`/modules/utilities/${meter.id}${meter.latest_reading || !canCreatePrivate ? '' : '?new=reading'}`} class="group flex min-h-52 min-w-0 flex-col p-4 transition-colors hover:border-line-strong hover:bg-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink sm:p-5">
							<span class="flex min-w-0 items-start gap-3">
								<span aria-hidden="true" class={`grid size-11 shrink-0 place-items-center rounded-[14px] ${meterTileClass(meter.meter_type)}`}>
									{#if meter.meter_type === 'electricity'}<Zap class="size-5" strokeWidth={1.7} />{:else if meter.meter_type === 'gas'}<Flame class="size-5" strokeWidth={1.7} />{:else}<Droplets class="size-5" strokeWidth={1.7} />{/if}
								</span>
								<span class="min-w-0 flex-1">
									<span class="flex flex-wrap items-center justify-between gap-x-2 gap-y-1"><span class="break-words font-semibold text-ink">{meter.name}</span><Badge class="shrink-0">{$t(visibilityLabel(meter.visibility))}</Badge></span>
									<span class="mt-1 block text-sm text-ink-muted">{$t(meter.meter_label)} · {meter.unit}</span>
								</span>
							</span>
							{#if meter.trend?.length}
								<span class="mt-5 block">
									<span class="block text-xs text-ink-muted">{$t('Latest interval')}</span>
									<span class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1 tabular-nums text-3xl font-semibold text-ink"><span>{formatMeasurement(meter.trend[meter.trend.length - 1].consumption, meter.unit, $numberLocale)}</span><span class="text-base font-normal text-ink-secondary">{meter.unit}</span></span>
									<span class="mt-1 block text-sm text-ink-secondary">{$t(intervalChangeKey(meter))}</span>
									<Sparkline values={trendValues(meter)} area={meter.meter_type} label={$t('Recent interval consumption for {meter}', { meter: meter.name })} class="mt-3 h-8" />
								</span>
							{:else}
								<span class="mt-5 block"><span class="block text-xs text-ink-muted">{$t('Latest interval')}</span><span class="mt-1 block text-lg font-medium text-ink-secondary">{$t(meter.latest_reading ? 'One reading so far' : 'No reading yet')}</span>{#if canCreatePrivate && !meter.latest_reading}<span class="mt-1 block text-sm text-accent-ink">{$t('Record the first reading')}</span>{/if}</span>
							{/if}
							{#if meter.latest_reading}<span class="mt-auto block pt-4 text-xs tabular-nums text-ink-muted">{$t('Reading')}: {formatMeasurement(meter.latest_reading.value, meter.unit, $numberLocale)} {meter.unit} · {formatDate(meter.latest_reading.date, { day: 'numeric', month: 'short', year: 'numeric' })}</span>{/if}
						</Card></li>
					{/each}
				</ul>
			{/if}
		</section>
	{:else}
		<Alert variant="warning" role="none" class="mt-8 rounded-2xl border-warning/20 bg-warning/5 p-5 leading-6"><p class="font-semibold">{$t("Read-only access is not enabled.")}</p><p class="mt-1 text-warning/75">{$t("You can create a private meter if you have permission to add records, but reading records requires explicit permission.")}</p></Alert>
	{/if}

	{#if canCreatePrivate || canCreateShared}
		<Modal bind:open={createOpen} size="wide" title={$t('Add a meter.')} description={$t('Register a meter and its units for future readings.')}>{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
		<div>
			<p class="mb-6 max-w-2xl text-sm leading-6 text-ink-muted">{$t("Register units are fixed by type to prevent accidental conversions: electricity uses kWh; gas and water use m³. Enter cumulative readings from the meter display.")}</p>
			<form id="meter-create-form" class="grid gap-x-6 gap-y-5 sm:grid-cols-2 lg:grid-cols-4" onsubmit={createMeter}>
				<label class="block text-sm font-medium text-ink-secondary">{$t("Meter name")}<Input variant="soft" bind:value={name} required maxlength={120} class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Main electricity")} /></label>
				<label class="block text-sm font-medium text-ink-secondary">{$t("Meter type")}<NativeSelect.Root variant="soft" bind:value={meterType} class="mt-2 w-full">{#each utilityMeterTypes as type}<NativeSelect.Option value={type.value}>{$t(type.label)} · {type.unit}</NativeSelect.Option>{/each}</NativeSelect.Root></label>
				<label class="block text-sm font-medium text-ink-secondary">{$t("Visibility")}<NativeSelect.Root variant="soft" bind:value={visibility} onchange={() => (visibilityChosen = true)} class="mt-2 w-full">{#if canCreatePrivate}<NativeSelect.Option value="private">{$t("Private to me")}</NativeSelect.Option>{/if}{#if canCreateShared}<NativeSelect.Option value="household">{$t("Shared household meter")}</NativeSelect.Option>{/if}</NativeSelect.Root></label>
				<label class="block text-sm font-medium text-ink-secondary">{$t("Alert threshold")} <span class="font-normal text-ink-subtle">{$t("(optional,")} {utilityMeterTypes.find((type) => type.value === meterType)?.unit ?? ''} {$t("per interval)")}</span><Input variant="soft" bind:value={alertThreshold} inputmode="decimal" class="mt-2 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("No alert")} /></label>
				<div class="block text-sm font-medium text-ink-secondary sm:col-span-2"><label for="markdown-field-2">{$t("Description")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span></label><MarkdownEditor id="markdown-field-2" bind:value={description} maxlength={2000} rows={2} class="mt-2 w-full rounded-xl border border-line-strong bg-page px-3 py-2.5 text-sm leading-6 text-ink outline-none placeholder:text-ink-subtle focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" placeholder={$t("Location or meter details")} /></div>
				<div class="sm:col-span-2 lg:col-span-4"><p class="text-xs leading-5 text-ink-subtle">{$t("Private readings and meter photos remain hidden from administrators unless their owner grants access.")}</p></div>
			</form>
		</div>
			{#snippet footer()}
				<Button size="medium" variant="ghost" type="button" onclick={() => (createOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
				<Button size="medium" variant="primary" type="submit" form="meter-create-form" disabled={saving}>{$t(saving ? 'Creating…' : ACTION_LABELS.create)}</Button>
			{/snippet}
		</Modal>
	{:else}
		<Card as="p" variant="surface" class="mt-8  px-4 py-5 text-sm leading-6 text-ink-muted">{$t("Your account does not have permission to create a meter. Ask an administrator to grant it.")}</Card>
	{/if}
	<QuickRecordPicker bind:open={readingPickerOpen} title={$t('Choose a meter')} description={$t('Choose a meter you can access to add a reading.')} emptyMessage={$t('No meters are available to read. Create one or ask for read-only access.')} busy={loading} {loadError} onRetry={() => void loadMeters()} records={meters.map((meter) => ({ id: meter.id, label: meter.name }))} onSelect={(id) => void goto(`/modules/utilities/${id}?new=reading`)} />
</section>
