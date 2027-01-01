<script lang="ts">
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import MarkdownEditor from '#lib/ui/MarkdownEditor.svelte';
	import IngredientCombobox from '#lib/ui/IngredientCombobox.svelte';
	import { control, field, fieldLabel, iconButton } from '#lib/ui/styles';
	import { untrack } from 'svelte';
	import Button from '#lib/ui/Button.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { numberLocale, t, uiLanguage } from '#lib/i18n';
	import { canonicalizeDecimalInput, formatQuantityInput } from '#lib/number-format';
	import { groupedMeasurementUnitOptions, MEASUREMENT_UNITS, unitLabel } from '#lib/measurement-units';
	import { emptyRecipeDraft, emptyRecipeIngredient, moveRecipeIngredient, recipeDraftFrom, type Recipe, type RecipeDraft, type RecipeResponse, type RecipeVisibility } from '#lib/recipes';
	import { recipeRequest } from '#lib/api-client';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import * as ToggleGroup from '#lib/components/ui/toggle-group/index.js';
	import { isIngredientAddKey, nextServingCount } from '#lib/recipe-editor';
	import ImagePlus from '@lucide/svelte/icons/image-plus';
	import Minus from '@lucide/svelte/icons/minus';
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import Plus from '@lucide/svelte/icons/plus';

	let {
		open = $bindable(false),
		recipe = null,
		draft = null,
		notices = [],
		visibilityOptions,
		unitOptions = [...MEASUREMENT_UNITS],
		visibilityHint = '',
		onSaved
	}: {
		open?: boolean;
		/** Recipe being edited; `null` creates a new recipe. */
		recipe?: Recipe | null;
		/** Prefilled values for a new recipe, for example from an import preview. */
		draft?: RecipeDraft | null;
		notices?: string[];
		visibilityOptions: RecipeVisibility[];
		unitOptions?: string[];
		/** Shown instead of the visibility select when only one option applies. */
		visibilityHint?: string;
		onSaved: (recipe: Recipe | null, created: boolean) => void | Promise<void>;
	} = $props();

	const formId = $props.id();
	let form = $state<RecipeDraft>(emptyRecipeDraft('private'));
	let photoFile = $state<File | null>(null);
	let photoPreviewUrl = $state('');
	let removePhoto = $state(false);
	let saving = $state(false);
	let error = $state('');
	let draggedIngredientIndex = $state<number | null>(null);
	let dragOverIngredientIndex = $state<number | null>(null);
	let ingredientOrderAnnouncement = $state('');
	let ingredientNotesVisible = $state(new Set<RecipeDraft['ingredients'][number]>());
	let ingredientList: HTMLOListElement;
	let fileInput: HTMLInputElement;
	const editing = $derived(recipe !== null);

	// Reset the form each time the dialog opens so stale edits never leak into the next recipe.
	$effect(() => {
		if (!open) return;
		untrack(() => {
			const next = recipe ? recipeDraftFrom(recipe) : draft ? $state.snapshot(draft) : emptyRecipeDraft(visibilityOptions[0] ?? 'private');
			form = { ...next, ingredients: next.ingredients.map((item) => ({ ...item, quantity: formatQuantityInput(item.quantity, $numberLocale) })) };
			ingredientNotesVisible = new Set(form.ingredients.filter((item) => item.note.trim().length > 0));
			photoFile = null;
			removePhoto = false;
			error = '';
			draggedIngredientIndex = null;
			dragOverIngredientIndex = null;
			ingredientOrderAnnouncement = '';
		});
	});

	$effect(() => {
		const file = photoFile;
		if (!open || !file || !file.type.startsWith('image/')) {
			photoPreviewUrl = '';
			return;
		}
		const url = URL.createObjectURL(file);
		photoPreviewUrl = url;
		return () => URL.revokeObjectURL(url);
	});

	function addIngredient(): void {
		if (form.ingredients.length >= 100) return;
		form.ingredients = [...form.ingredients, emptyRecipeIngredient()];
		requestAnimationFrame(() => ingredientList.lastElementChild?.querySelector<HTMLInputElement>('[data-ingredient-quantity]')?.focus());
	}

	function onIngredientFieldKeydown(event: KeyboardEvent): void {
		if (!isIngredientAddKey(event)) return;
		event.preventDefault();
		addIngredient();
	}

	function removeIngredient(index: number): void {
		form.ingredients = form.ingredients.filter((_, current) => current !== index);
		ingredientOrderAnnouncement = '';
	}

	function showIngredientNote(ingredient: RecipeDraft['ingredients'][number]): void {
		ingredientNotesVisible = new Set(ingredientNotesVisible).add(ingredient);
	}

	function moveIngredient(fromIndex: number, toIndex: number): void {
		const reordered = moveRecipeIngredient(form.ingredients, fromIndex, toIndex);
		if (reordered === form.ingredients) return;

		form.ingredients = reordered;
		dragOverIngredientIndex = null;
		ingredientOrderAnnouncement = $t('Moved ingredient to position {position}', { position: toIndex + 1 });
	}

	function startIngredientDrag(event: DragEvent, index: number): void {
		if (!event.dataTransfer) return;
		draggedIngredientIndex = index;
		event.dataTransfer.effectAllowed = 'move';
		event.dataTransfer.setData('text/plain', String(index));
	}

	function finishIngredientDrag(): void {
		draggedIngredientIndex = null;
		dragOverIngredientIndex = null;
	}

	function choosePhoto(event: Event): void {
		photoFile = (event.currentTarget as HTMLInputElement).files?.[0] ?? null;
		if (photoFile) removePhoto = false;
	}

	function dropPhoto(event: DragEvent): void {
		event.preventDefault();
		const file = event.dataTransfer?.files[0];
		if (!file) return;
		photoFile = file;
		removePhoto = false;
	}

	function clearChosenPhoto(): void {
		photoFile = null;
		if (fileInput) fileInput.value = '';
	}

	async function save(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		error = '';
		const body = new FormData();
		body.set('title', form.title);
		body.set('category', form.category);
		body.set('servings', form.servings || '');
		body.set('preparation_minutes', form.preparationMinutes);
		body.set('instructions', form.instructions);
		body.set('ingredients', JSON.stringify(form.ingredients.map((item) => ({
			name: item.name,
			ingredient_id: item.ingredientId,
			quantity: item.quantity.trim() ? canonicalizeDecimalInput(item.quantity, $numberLocale) : null,
			unit: item.unit.trim() || null,
			note: item.note
		}))));
		if (!recipe || recipe.can_change_visibility) body.set('visibility', form.visibility);
		if (photoFile) body.set('photo', photoFile);
		if (removePhoto) body.set('remove_photo', '1');
		if (recipe) body.set('_method', 'PATCH');
		saving = true;
		try {
			const result = await recipeRequest<RecipeResponse>(recipe ? `/api/recipes/${recipe.id}` : '/api/recipes', 'POST', body);
			open = false;
			await onSaved(result.recipe ?? null, !recipe);
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The recipe could not be saved.';
			requestAnimationFrame(() => document.getElementById(`${formId}-save-error`)?.focus());
		} finally {
			saving = false;
		}
	}

	// Multiple mode with a controlled one-item array keeps one option selected, as in ThemePicker.
	function updateVisibility(values: string[]): void {
		const next = values.find((value) => value !== form.visibility);
		if (next === 'private' || next === 'household') form.visibility = next;
	}
</script>

<Modal bind:open size="fullscreen" title={$t(editing ? 'Edit recipe' : 'Add a recipe')} description={editing ? recipe?.title : undefined}>
	{#if error}
		<div id="{formId}-save-error" tabindex="-1">
			<Notice tone="error" message={error} class="mb-5" />
		</div>
	{/if}
	{#if recipe?.needs_review}
		<Notice tone="warning" message={$t('This recipe has source details to review. Blank fields are kept as provided; fill in what you know.')} class="mb-5" />
	{/if}
	{#if notices.length}
		<Alert variant="warning" role="status" class="mb-5 pl-8">
			<ul class="list-disc space-y-1">
				{#each notices as notice}
					<li>{$t(notice)}</li>
				{/each}
			</ul>
		</Alert>
	{/if}

	<form id={formId} onsubmit={save} class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1.65fr)_minmax(18rem,1fr)] lg:items-start">
		<div class="min-w-0 space-y-4">
			<Card variant="surface" class="min-w-0 p-4 sm:p-5">
				<div class="space-y-4">
					<h2 class="text-sm font-semibold text-ink">{$t('Basics')}</h2>
					<Label variant="field">
						<span class="{fieldLabel}">{$t('Title')}</span>
						<Input variant="soft" bind:value={form.title} required maxlength={180} class="text-lg font-medium" />
					</Label>
					<div class="grid gap-3 sm:grid-cols-3">
						<Label variant="field">
							<span class="{fieldLabel}">{$t('Category')} <span class="text-xs font-normal text-ink-muted">{$t('optional')}</span></span>
							<Input variant="soft" bind:value={form.category} maxlength={80} placeholder={$t('Dinner')} />
						</Label>
						<Label variant="field">
							<span class="{fieldLabel}">{$t('Prep time')} <span class="text-xs font-normal text-ink-muted">{$t('minutes')}</span></span>
							<Input variant="soft" bind:value={() => form.preparationMinutes, (value) => (form.preparationMinutes = value == null ? '' : String(value))} type="number" min="1" max="1440" placeholder={$t('Optional')} />
						</Label>
						<div class={field}>
						<Label variant="field" for="{formId}-servings" class={fieldLabel}>{$t('People')}</Label>
						<div class="flex items-center gap-2">
							<Button type="button" variant="secondary" size="small" class={iconButton} aria-label={$t('Decrease servings')} onclick={() => (form.servings = nextServingCount(form.servings, -1))}>
								<Minus class="size-4" />
							</Button>
							<Input id="{formId}-servings" variant="soft" bind:value={() => form.servings, (value) => (form.servings = value == null ? '' : String(value))} type="number" min="1" max="1000" required={!editing} class="min-w-0 text-center tabular-nums" />
							<Button type="button" variant="secondary" size="small" class={iconButton} aria-label={$t('Increase servings')} onclick={() => (form.servings = nextServingCount(form.servings, 1))}>
								<Plus class="size-4" />
							</Button>
						</div>
						</div>
					</div>
				</div>
			</Card>

			<Card variant="surface" class="min-w-0 p-4 max-sm:p-3 sm:p-5">
				<fieldset class="min-w-0 border-0 p-0">
					<legend class="mb-4 text-sm font-semibold text-ink">{$t('Ingredients')}</legend>
					<div aria-hidden="true" class="mb-1 grid grid-cols-[3.75rem_4.5rem_minmax(0,1fr)_1.5rem] gap-1 text-xs font-medium text-ink-muted sm:grid-cols-[2rem_5.5rem_6.5rem_minmax(0,1fr)_2rem] sm:gap-2">
						<span class="hidden sm:block"></span>
						<span>{$t('Quantity')}</span>
						<span>{$t('Unit')}</span>
						<span>{$t('Ingredient')}</span>
						<span></span>
					</div>
					<ol bind:this={ingredientList} aria-label={$t('Reorder ingredients')} class="divide-y divide-line">
						{#each form.ingredients as ingredient, index (ingredient)}
							<li
								ondragover={(event) => {
									if (draggedIngredientIndex !== null) {
										event.preventDefault();
										if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
										dragOverIngredientIndex = index;
									}
								}}
								ondragleave={() => {
									if (dragOverIngredientIndex === index) dragOverIngredientIndex = null;
								}}
								ondrop={(event) => {
									event.preventDefault();
									if (draggedIngredientIndex !== null) moveIngredient(draggedIngredientIndex, index);
									finishIngredientDrag();
								}}
								class="grid min-w-0 grid-cols-[3.75rem_4.5rem_minmax(0,1fr)_1.5rem] items-center gap-x-1 gap-y-2 py-2 sm:gap-x-2 sm:grid-cols-[2rem_5.5rem_6.5rem_minmax(0,1fr)_2rem] {dragOverIngredientIndex === index ? 'bg-accent/5 outline outline-2 outline-accent-ink/45' : ''}"
							>
								<Button type="button" draggable="true" aria-label={$t('Drag ingredient {number} to reorder', { number: index + 1 })} ondragstart={(event) => startIngredientDrag(event, index)} ondragend={finishIngredientDrag} variant="ghost" class="{iconButton} hidden shrink-0 cursor-grab p-0 active:cursor-grabbing sm:flex sm:col-start-1 sm:row-start-1">
									<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" class="size-4">
										<path d="M8 5h.01M16 5h.01M8 12h.01M16 12h.01M8 19h.01M16 19h.01" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
									</svg>
								</Button>
								<Label variant="field" class="col-start-1 row-start-1 min-w-0 text-xs text-ink-muted sm:col-start-2">
									<span class="sr-only">{$t('Quantity')}</span>
									<Input data-ingredient-quantity variant="soft" class="max-sm:px-2" bind:value={ingredient.quantity} type="text" inputmode="decimal" onkeydown={onIngredientFieldKeydown} />
								</Label>
								<div class="col-start-2 row-start-1 grid min-w-0 gap-1 font-[550] sm:col-start-3">
									<Label variant="field" for="{formId}-ingredient-unit-{index}" class="sr-only">{$t('Unit')}</Label>
									<NativeSelect.Root variant="soft" class="max-sm:pl-2" id="{formId}-ingredient-unit-{index}" bind:value={ingredient.unit}>
										<NativeSelect.Option value="">—</NativeSelect.Option>
										{@const unitGroups = groupedMeasurementUnitOptions(ingredient.unit, unitOptions, $uiLanguage)}
										{#each unitGroups.common as unit (unit)}
											<NativeSelect.Option value={unit}>{unitLabel(unit, $uiLanguage)}</NativeSelect.Option>
										{/each}
										{#if unitGroups.other.length}
											<NativeSelect.OptGroup label={$t('Other units')}>
												{#each unitGroups.other as unit (unit)}
													<NativeSelect.Option value={unit}>{unitLabel(unit, $uiLanguage)}</NativeSelect.Option>
												{/each}
											</NativeSelect.OptGroup>
										{/if}
									</NativeSelect.Root>
								</div>
								<Label variant="field" class="col-start-3 row-start-1 min-w-0 text-xs text-ink-muted sm:col-start-4 max-sm:[&_input]:px-2">
									<span class="sr-only">{$t('Ingredient')}</span>
									<IngredientCombobox bind:value={ingredient.name} bind:ingredientId={ingredient.ingredientId} label={$t('Ingredient')} required maxlength={120} placeholder={$t('Pasta')} />
								</Label>
								<DropdownMenu.Root>
									<DropdownMenu.Trigger class="{iconButton} col-start-4 row-start-1 max-sm:w-6 sm:col-start-5" aria-label={$t('Ingredient actions')}>
										<MoreHorizontal class="size-4" />
									</DropdownMenu.Trigger>
									<DropdownMenu.Content align="end">
										<DropdownMenu.Item disabled={index === 0} onclick={() => moveIngredient(index, index - 1)}>{$t('Move up')}</DropdownMenu.Item>
										<DropdownMenu.Item disabled={index === form.ingredients.length - 1} onclick={() => moveIngredient(index, index + 1)}>{$t('Move down')}</DropdownMenu.Item>
										{#if !ingredientNotesVisible.has(ingredient)}
											<DropdownMenu.Separator />
											<DropdownMenu.Item onclick={() => showIngredientNote(ingredient)}>{$t('Add note')}</DropdownMenu.Item>
										{/if}
										<DropdownMenu.Separator />
										<DropdownMenu.Item variant="destructive" onclick={() => removeIngredient(index)}>{$t(ACTION_LABELS.remove)}</DropdownMenu.Item>
									</DropdownMenu.Content>
								</DropdownMenu.Root>
								{#if ingredientNotesVisible.has(ingredient)}
									<Label variant="field" class="col-start-3 row-start-2 min-w-0 text-xs text-ink-muted sm:col-start-4">
										<span class="sr-only">{$t('Note')}</span>
										<Input variant="soft" bind:value={ingredient.note} maxlength={255} placeholder={$t('Note')} onkeydown={onIngredientFieldKeydown} />
									</Label>
								{/if}
							</li>
						{/each}
					</ol>
					<p role="status" aria-live="polite" class="sr-only">{ingredientOrderAnnouncement}</p>
					<Button variant="secondary" size="small" type="button" onclick={addIngredient} disabled={form.ingredients.length >= 100} class="mt-3">{$t('Add ingredient')}</Button>
				</fieldset>
			</Card>

			<Card variant="surface" class="min-w-0 p-4 sm:p-5">
				<div class="space-y-4">
					<h2 class="text-sm font-semibold text-ink">{$t('Preparation')}</h2>
					<div class={field}>
						<Label variant="field" for="{formId}-instructions" class={fieldLabel}>{$t('Preparation instructions')}</Label>
						<MarkdownEditor id="{formId}-instructions" bind:value={form.instructions} maxlength={20000} rows={10} placeholder={$t('Write the steps in the order you follow them…')} class="{control} resize-y leading-6" />
					</div>
				</div>
			</Card>
		</div>

		<div class="min-w-0 space-y-4">
			<Card variant="surface" class="min-w-0 p-4 sm:p-5">
				<div class="space-y-4">
					<h2 class="text-sm font-semibold text-ink">{$t('Photo')}</h2>
					<div ondragover={(event) => event.preventDefault()} ondrop={dropPhoto} class="grid min-h-32 place-items-center rounded-xl border border-dashed border-line bg-surface-subtle p-4 text-center">
						{#if photoPreviewUrl}
							<img src={photoPreviewUrl} alt={$t('Selected recipe photo')} class="max-h-48 w-full rounded-lg object-cover" />
						{:else if photoFile}
							<p class="text-sm text-ink-secondary">{$t('Selected:')} {photoFile.name}</p>
						{:else if recipe?.photo_url && !removePhoto}
							{#if recipe.photo_is_pdf}
								<a href={recipe.photo_url} target="_blank" rel="noreferrer" class="rounded-lg border border-line px-3 py-2 text-sm text-ink-secondary hover:border-accent-ink">{$t('Open recipe PDF')}</a>
							{:else}
								<img src={recipe.photo_url} alt={$t('Current recipe')} class="max-h-48 w-full rounded-lg object-cover" />
							{/if}
						{:else if removePhoto}
							<p class="text-sm text-ink-muted">{$t('The current photo will be removed when you save.')}</p>
						{:else}
							<div class="space-y-2">
								<ImagePlus class="mx-auto size-6 text-ink-muted" />
								<p class="text-sm text-ink-secondary">{$t('Drop an image or choose a file')}</p>
							</div>
						{/if}
					</div>
					<input bind:this={fileInput} class="sr-only" type="file" accept="image/jpeg,image/png,image/webp,application/pdf,.pdf" onchange={choosePhoto} aria-label={$t('Recipe photo or PDF')} />
					<div class="flex flex-wrap gap-2">
						<Button variant="secondary" size="small" type="button" onclick={() => fileInput.click()}>{$t(photoFile || recipe?.photo_url ? 'Replace photo' : 'Choose photo')}</Button>
						{#if photoFile}
							<Button variant="ghost" size="small" type="button" onclick={clearChosenPhoto}>{$t('Remove photo')}</Button>
						{:else if recipe?.photo_url && !removePhoto}
							<Button variant="ghost" size="small" type="button" onclick={() => (removePhoto = true)}>{$t('Remove photo')}</Button>
						{/if}
					</div>
					<p class="text-xs leading-5 text-ink-muted">{$t('optional · JPEG, PNG or WebP up to 5 MB; PDF up to 10 MB')}</p>
				</div>
			</Card>

			<Card variant="surface" class="min-w-0 p-4 sm:p-5">
				<div class="space-y-3">
					<h2 class="text-sm font-semibold text-ink">{$t('Visibility')}</h2>
					{#if (!editing && visibilityOptions.length > 1) || (editing && recipe?.can_change_visibility)}
						<ToggleGroup.Root type="multiple" bind:value={() => [form.visibility], updateVisibility} rovingFocus={false} variant="theme-choice" class="grid w-full grid-cols-2 gap-1 rounded-xl bg-surface-subtle p-1">
							<ToggleGroup.Item value="private" class="min-w-0 px-2">{$t('Private')}</ToggleGroup.Item>
							<ToggleGroup.Item value="household" class="min-w-0 px-2">{$t('Household')}</ToggleGroup.Item>
						</ToggleGroup.Root>
					{:else}
						<p class="text-sm text-ink-secondary">{$t(editing ? 'Visibility: {visibility}' : visibilityHint, { visibility: $t(form.visibility === 'private' ? 'Private' : 'Household') })}</p>
					{/if}
					<p class="text-xs leading-5 text-ink-muted">{$t('Private recipes and photos remain hidden from administrators unless you grant access. Household recipes require an active admin with Recipes Manage.')}</p>
				</div>
			</Card>
		</div>
	</form>

	{#snippet footer()}
		<Button size="medium" variant="ghost" type="button" disabled={saving} onclick={() => (open = false)}>{$t(ACTION_LABELS.cancel)}</Button>
		<Button size="medium" variant="primary" type="submit" form={formId} disabled={saving}>{$t(saving ? 'Saving…' : ACTION_LABELS.save)}</Button>
	{/snippet}
</Modal>
