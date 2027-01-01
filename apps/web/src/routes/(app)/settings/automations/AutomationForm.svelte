<script lang="ts">
	import { untrack } from 'svelte';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import TextField from '#lib/ui/TextField.svelte';
	import { t } from '#lib/i18n';
	import {
		actionLabels, fetchDestinations, fetchSubjects, saveRule, triggerLabels,
		type OwnedRule, type RuleForm
	} from '#lib/automations';

	let { rule, onSaved, onCancel }: { rule?: OwnedRule; onSaved: (value: OwnedRule) => void; onCancel: () => void } = $props();

	function initialForm(value?: OwnedRule): RuleForm {
		return {
			name: value?.name ?? '', visibility: value?.visibility ?? 'private', trigger: value?.trigger ?? 'pantry_low',
			subject_id: value?.subject_id ?? null, trigger_threshold: value?.trigger_threshold ?? null,
			action: value?.action ?? 'create_notification', shopping_list_id: value?.shopping_list_id ?? null,
			action_text: value?.action_text ?? ''
		};
	}

	let form = $state(untrack(() => initialForm(rule)));
	let visibilityChosen = $state(false);
	let subjects = $state<Awaited<ReturnType<typeof fetchSubjects>>>([]);
	let destinations = $state<Awaited<ReturnType<typeof fetchDestinations>>>([]);
	let loadingSubjects = $state(true);
	let loadingDestinations = $state(false);
	let subjectsError = $state(false);
	let destinationsError = $state(false);
	let reloadSubjects = $state(0);
	let reloadDestinations = $state(0);
	let saving = $state(false);
	let saveError = $state(false);

	const source = $derived(subjects.find((item) => item.id === form.subject_id));
	const lists = $derived(destinations.filter((list) => source?.visibility !== 'private' || list.is_private));
	const list = $derived(lists.find((item) => item.id === form.shopping_list_id));
	const shopping = $derived(form.action === 'add_shopping_item');
	const pantryRefill = $derived(shopping && form.trigger === 'pantry_low');
	const meter = $derived(form.trigger === 'meter_overdue');
	const vehicle = $derived(form.trigger === 'vehicle_service');

	$effect(() => {
		if (rule || visibilityChosen) return;
		form.visibility = source?.visibility === 'private' || (shopping && list?.is_private) ? 'private' : 'household';
	});

	$effect(() => {
		const trigger = form.trigger;
		void reloadSubjects;
		let current = true;
		loadingSubjects = true;
		subjectsError = false;
		subjects = [];
		void fetchSubjects(trigger).then((value) => {
			if (current) subjects = value;
		}).catch(() => {
			if (current) subjectsError = true;
		}).finally(() => {
			if (current) loadingSubjects = false;
		});
		return () => { current = false; };
	});

	$effect(() => {
		if (!shopping) return;
		void reloadDestinations;
		let current = true;
		loadingDestinations = true;
		destinationsError = false;
		destinations = [];
		void fetchDestinations().then((value) => {
			if (current) destinations = value;
		}).catch(() => {
			if (current) destinationsError = true;
		}).finally(() => {
			if (current) loadingDestinations = false;
		});
		return () => { current = false; };
	});

	async function submit(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (saving || !source || (shopping && !list)) return;
		saving = true;
		saveError = false;
		try {
			const { rule: saved } = await saveRule(form, rule?.id);
			onSaved(saved);
		} catch {
			saveError = true;
		} finally {
			saving = false;
		}
	}
</script>

<form class="space-y-5" onsubmit={submit}>
	{#if saveError}
		<Notice tone="error" message={$t('Could not save the automation. Check module access and the selected records.')} />
	{/if}
	<TextField id="automation-name" label={$t('Rule name')} bind:value={form.name} required maxlength={120} />
	<label class="grid gap-1.5 text-sm text-ink-secondary">
		{$t('Visibility')}
		<NativeSelect.Root variant="soft" bind:value={form.visibility} onchange={() => (visibilityChosen = true)}>
			<NativeSelect.Option value="private">{$t('Private')}</NativeSelect.Option>
			<NativeSelect.Option value="household">{$t('Shared')}</NativeSelect.Option>
		</NativeSelect.Root>
	</label>
	{#if form.visibility === 'household'}
		<p class="text-sm text-ink-muted">{$t('Household members can see the rule name, trigger and action type.')}</p>
	{/if}
	<div class="grid gap-4 sm:grid-cols-2">
		<label class="grid gap-1.5 text-sm text-ink-secondary">
			{$t('Trigger')}
			<NativeSelect.Root variant="soft" bind:value={form.trigger} onchange={() => {
				form.subject_id = null;
				form.trigger_threshold = null;
			}}>
				{#each Object.entries(triggerLabels) as [value, label] (value)}
					<NativeSelect.Option {value}>{$t(label)}</NativeSelect.Option>
				{/each}
			</NativeSelect.Root>
		</label>
		{#if loadingSubjects}
			<Skeleton variant="line" count={2} label={$t('Loading trigger records')} />
		{:else if subjectsError}
			<ErrorState message={$t('Trigger records are unavailable. Check module access.')} retry={() => reloadSubjects++} />
		{:else}
			<label class="grid gap-1.5 text-sm text-ink-secondary">
				{$t('Trigger record')}
				<NativeSelect.Root required variant="soft" bind:value={form.subject_id} disabled={subjects.length === 0}>
					<NativeSelect.Option value={null}>{$t(subjects.length ? 'Select a record' : 'No eligible records')}</NativeSelect.Option>
					{#each subjects as item (item.id)}
						<NativeSelect.Option value={item.id}>{item.name}</NativeSelect.Option>
					{/each}
				</NativeSelect.Root>
			</label>
		{/if}
	</div>
	{#if meter || vehicle}
		<TextField
			id="automation-threshold" type="number" min={1} max={meter ? 365 : 1000000} step={1} required
			label={meter ? $t('Days without a reading') : $t('Service distance ({unit})', { unit: source?.unit ?? $t('odometer units') })}
			value={form.trigger_threshold?.toString() ?? ''}
			oninput={(event) => { form.trigger_threshold = event.currentTarget.valueAsNumber || null; }}
		/>
	{/if}
	<label class="grid gap-1.5 text-sm text-ink-secondary">
		{$t('Action')}
		<NativeSelect.Root variant="soft" bind:value={form.action}>
			{#each Object.entries(actionLabels) as [value, label] (value)}
				<NativeSelect.Option {value}>{$t(label)}</NativeSelect.Option>
			{/each}
		</NativeSelect.Root>
	</label>
	{#if shopping}
		{#if loadingDestinations}
			<Skeleton variant="line" count={2} label={$t('Loading shopping lists')} />
		{:else if destinationsError}
			<ErrorState message={$t('Shopping lists are unavailable. Check module access.')} retry={() => reloadDestinations++} />
		{:else}
			<label class="grid gap-1.5 text-sm text-ink-secondary">
				{$t('Shopping list')}
				<NativeSelect.Root required variant="soft" bind:value={form.shopping_list_id} disabled={lists.length === 0}>
					<NativeSelect.Option value={null}>{$t(lists.length ? 'Select a shopping list' : 'No eligible shopping lists')}</NativeSelect.Option>
					{#each lists as destination (destination.id)}
						<NativeSelect.Option value={destination.id}>{destination.name}</NativeSelect.Option>
					{/each}
				</NativeSelect.Root>
			</label>
		{/if}
	{/if}
	<TextField
		id="automation-text" label={$t(shopping ? 'Shopping item name' : 'Action title')}
		value={form.action_text ?? ''} required={!pantryRefill} maxlength={180}
		oninput={(event) => { form.action_text = event.currentTarget.value; }}
	/>
	{#if pantryRefill}
		<p class="text-sm text-ink-muted">{$t('Leave the name blank to add the missing quantity of the pantry item.')}</p>
	{/if}
	<div class="flex flex-wrap justify-end gap-2">
		<Button type="button" variant="secondary" disabled={saving} onclick={onCancel}>{$t('Cancel')}</Button>
		<Button type="submit" disabled={saving || !source || (shopping && !list)}>{$t(saving ? 'Saving…' : 'Save rule')}</Button>
	</div>
</form>
