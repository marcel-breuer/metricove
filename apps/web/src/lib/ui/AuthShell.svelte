<script lang="ts">
	import type { Snippet } from 'svelte';
	import ThemePicker from './ThemePicker.svelte';
	import BrandMark from './BrandMark.svelte';
	import ModuleIcon from './ModuleIcon.svelte';
	import { t } from '#lib/i18n';

	let {
		eyebrow,
		title,
		description,
		note,
		wide = false,
		children
	}: {
		eyebrow: string;
		title: string;
		description: string;
		note?: string;
		wide?: boolean;
		children: Snippet;
	} = $props();
</script>

<main class="grid min-h-svh grid-cols-1 place-items-center bg-page px-[clamp(0.75rem,3vw,2.5rem)] py-[clamp(1rem,4vh,2.5rem)] max-[760px]:items-start max-[760px]:p-3">
	<div class="min-h-[min(46rem,calc(100svh-3rem))] w-full min-w-0 max-w-[70rem] overflow-hidden rounded-[20px] surface-card max-[760px]:min-h-0 max-[760px]:max-w-[32rem]">
		<header class="flex items-center justify-between gap-6 border-b border-line px-[clamp(1.5rem,4vw,3rem)] py-5 max-[760px]:flex-wrap max-[760px]:gap-x-4 max-[760px]:gap-y-3.5 max-[760px]:px-5 max-[760px]:py-4 max-[360px]:px-4">
			<a href="/" class="inline-flex items-center gap-3 text-base font-semibold text-ink no-underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-ink" aria-label={$t('Metricove home')}>
				<span class="grid size-10 place-items-center rounded-xl bg-accent text-on-accent"><BrandMark class="size-6" /></span>
				<span>Metricove</span>
			</a>
			<ThemePicker class="w-60 max-[760px]:w-full max-[760px]:max-w-64" />
		</header>

		<div class="grid min-h-[40rem] grid-cols-[minmax(0,0.94fr)_minmax(0,1.06fr)] max-[900px]:grid-cols-[minmax(0,0.88fr)_minmax(0,1.12fr)] max-[760px]:min-h-0 max-[760px]:grid-cols-1">
			<aside class="relative flex min-w-0 flex-col justify-between overflow-hidden bg-surface-subtle p-[clamp(2.5rem,5vw,4.25rem)] text-ink max-[900px]:px-8 max-[900px]:py-10 max-[760px]:hidden" aria-label={$t('About Metricove')}>
				<div class="relative z-10">
					<p class="text-xs font-semibold text-accent-ink">{$t('Your household, in focus')}</p>
					<h2 class="mt-4 max-w-[23rem] text-[clamp(2rem,3.8vw,3rem)] leading-[1.08] font-semibold tracking-[-0.035em]">{$t('One private place for your household.')}</h2>
					<p class="mt-5 max-w-[21rem] text-base leading-[1.7] text-ink-secondary">{$t('A simpler way to keep the things that matter close at hand.')}</p>
				</div>

				<div class="relative z-0 -mx-5 mt-5 grid min-h-56 place-items-center max-[900px]:-mx-2" aria-hidden="true">
					<div class="w-full max-w-[25rem] rounded-2xl border border-line bg-surface p-2 shadow-sm">
						<div class="mb-1 flex min-h-9 items-center gap-3 px-3 text-xs font-semibold text-ink-muted">
							<span class="h-4 w-1 rounded-full bg-accent" aria-hidden="true"></span>
							<span>{$t('Your modules')}</span>
						</div>
						{@render artRow(true, 'Recipes', 'recipes')}
						{@render artRow(false, 'Utilities', 'utilities')}
						{@render artRow(false, 'Vehicles', 'vehicles')}
					</div>
				</div>

				<p class="relative z-10 mt-6 flex items-center gap-2.5 text-[0.6875rem] text-ink-muted"><span class="size-[0.45rem] shrink-0 rounded-full bg-accent"></span>{$t('One household · your space')}</p>
			</aside>

			<section class="flex min-w-0 items-center justify-center bg-transparent p-[clamp(2.5rem,6vw,5rem)] max-[900px]:px-10 max-[760px]:px-6 max-[760px]:pt-10 max-[760px]:pb-8 max-[360px]:px-5 {wide ? 'py-[clamp(1.75rem,4vh,3rem)] max-[760px]:pt-5 max-[760px]:pb-6' : ''}" aria-labelledby="auth-title">
				<div class="w-full {wide ? 'max-w-[29rem]' : 'max-w-[25rem]'}">
					<p class="text-xs font-medium text-accent-ink">{$t(eyebrow)}</p>
					<h1 id="auth-title" class="mt-3 text-[clamp(1.75rem,4vw,2.25rem)] leading-[1.12] font-[650] tracking-[-0.03em] text-ink [overflow-wrap:anywhere]">{$t(title)}</h1>
					<p class="mt-4 text-[0.9375rem] leading-[1.7] text-ink-muted">{$t(description)}</p>
					{@render children()}
					{#if note}<p class="mt-8 flex items-center gap-[0.7rem] text-xs leading-normal text-ink-subtle max-[760px]:mt-6"><span class="size-[0.4rem] shrink-0 rounded-full bg-accent-ink"></span>{$t(note)}</p>{/if}
				</div>
			</section>
		</div>
	</div>
</main>

{#snippet artRow(active: boolean, label: string, icon: string)}
	<div class="flex min-h-10 items-center gap-3 border-t border-line px-3 text-[0.8125rem] {active ? 'rounded-lg bg-surface-subtle text-ink' : 'text-ink-secondary'}">
		<ModuleIcon name={icon} class="size-[1.125rem]" />
		<span>{$t(label)}</span><span class="ml-auto size-1.5 rotate-45 border-t border-r border-current opacity-55" aria-hidden="true"></span>
	</div>
{/snippet}
