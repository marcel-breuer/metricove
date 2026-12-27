<script lang="ts">
	import type { Snippet } from 'svelte';
	import ThemePicker from './ThemePicker.svelte';
	import BrandMark from './BrandMark.svelte';
	import { t } from '#lib/i18n';

	let {
		title,
		description,
		note,
		wide = false,
		children
	}: {
		title: string;
		description?: string;
		note?: string;
		wide?: boolean;
		children: Snippet;
	} = $props();
</script>

<main class="min-h-svh bg-page text-ink">
	<div class="mx-auto grid min-h-svh max-w-[96rem] grid-cols-1 px-5 py-5 sm:px-8 sm:py-8 lg:grid-cols-[minmax(22rem,0.86fr)_minmax(0,1.14fr)] lg:gap-6 lg:px-[clamp(2rem,7vw,7.5rem)]">
		<div class="flex min-h-[calc(100svh-2.5rem)] flex-col max-lg:min-h-[calc(100svh-4rem)] max-lg:justify-center">
			<header class="flex min-h-10 items-center">
				<a
					href="/"
					class="inline-flex items-center gap-3 text-base font-semibold text-ink no-underline focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-ink"
					aria-label={$t('Metricove home')}
				>
					<span class="grid size-9 place-items-center rounded-[0.7rem] bg-accent text-on-accent">
						<BrandMark class="size-[1.375rem]" />
					</span>
					<span>Metricove</span>
				</a>
			</header>

			<section class="flex flex-1 items-center py-8 max-lg:flex-none max-lg:py-8 lg:py-10" aria-labelledby="auth-title">
				<div class="w-full {wide ? 'max-w-[30rem]' : 'max-w-[26rem]'}">
					<h1 id="auth-title" class="max-w-[22ch] text-[clamp(2rem,4vw,2.5rem)] leading-[1.12] font-semibold tracking-[-0.035em] text-ink [overflow-wrap:anywhere]">{$t(title)}</h1>
					{#if description}
						<p class="mt-3 max-w-[34rem] text-[0.9375rem] leading-[1.6] text-ink-muted">{$t(description)}</p>
					{/if}
					{@render children()}
					{#if note}<p class="mt-6 max-w-[36rem] text-xs leading-[1.6] text-ink-subtle">{$t(note)}</p>{/if}
				</div>
			</section>

			<footer class="mt-2 flex items-center pt-2 pb-1 lg:mt-0">
				<ThemePicker class="w-52 max-w-full" />
			</footer>
		</div>

		<aside class="hidden min-h-0 items-center justify-center lg:flex" aria-hidden="true">
			<svg class="h-auto w-full max-w-[46rem]" viewBox="0 0 640 560" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false">
				<g stroke="var(--color-line-strong)" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round">
					<circle cx="84" cy="142" r="17" fill="var(--color-surface-subtle)" />
					<path d="M84 112v8m0 44v8M54 142h8m44 0h8m-55-21 6 6m31 31 6 6m0-43-6 6m-31 31-6 6" />
					<path d="M72 500H600" />
					<path d="M126 249 335 115 552 249V480H126V249Z" fill="var(--color-surface)" />
					<path d="m107 250 228-147 217 146" fill="var(--color-surface-subtle)" />
					<path d="m335 103 245 162-28-16-217-146Z" fill="var(--color-surface-raised)" />
					<path d="M552 249 580 265V480l-28 0Z" fill="var(--color-surface-subtle)" />
					<path d="M151 250 335 130l190 120m-18 0h18m-408 0h18" />
					<path d="M126 480h426v15H126z" fill="var(--color-surface-subtle)" />
					<path d="M140 365h412M340 365v115" />
					<path d="M164 340h142v9H164z" fill="var(--color-surface-subtle)" />
					<path d="M176 291h49v40h-49z" fill="var(--color-area-kitchen-tint)" />
					<path d="M238 283h59v57h-59z" fill="var(--color-surface-subtle)" />
					<path d="M252 297h31m-31 12h31m-31 12h20" />
					<path d="M458 283h54v77h-54z" fill="var(--color-area-electricity-tint)" />
					<circle cx="485" cy="302" r="12" fill="var(--color-surface)" />
					<path d="m485 302 7-5m-15-2h1m13 0h1m-13 14h1m13 0h1" />
					<path d="M474 329h22v12h-22z" fill="var(--color-surface)" />
					<path d="M365 392h48l8 9v54h-56z" fill="var(--color-area-data-tint)" />
					<path d="M413 392v10h8" />
					<path d="M373 414h30m-30 13h30m-30 13h21" />
					<path d="M464 458h53l-5 24h-43z" fill="var(--color-area-water-tint)" />
					<path d="M490 458v-31m0 13c-15 0-20-10-19-20 12 1 19 7 19 20Zm1-3c2-15 11-22 23-22 0 12-6 21-23 22Zm-2-9c-12-3-17-11-16-20 10 2 16 8 16 20Z" fill="var(--color-area-water-tint)" />
					<path d="M166 429h139l-11-28a17 17 0 0 0-16-11h-74a17 17 0 0 0-16 11l-11 28Z" fill="var(--color-surface-subtle)" />
					<path d="m190 400-8 21h97l-8-21a7 7 0 0 0-7-5h-67a7 7 0 0 0-7 5Z" fill="var(--color-area-home-mobility-tint)" />
					<path d="M166 429v12h17m122-12v12h-17" />
					<circle cx="194" cy="436" r="9" fill="var(--color-surface)" />
					<circle cx="276" cy="436" r="9" fill="var(--color-surface)" />
				</g>

				<path d="M22 347C71 346 84 319 102 297C120 275 125 253 146 245" stroke="var(--color-area-electricity)" stroke-width="2.25" stroke-linecap="round" />
				<path d="M183 302h22m-22 14h22m45-27h17" stroke="var(--color-area-kitchen)" stroke-width="2.25" stroke-linecap="round" />
				<path d="m485 302 7-5" stroke="var(--color-area-electricity)" stroke-width="2.25" stroke-linecap="round" />
				<path d="M373 414h30m-30 13h30m-30 13h21" stroke="var(--color-area-data)" stroke-width="2.25" stroke-linecap="round" />
				<path d="M490 458v-31m0 13c-15 0-20-10-19-20 12 1 19 7 19 20Zm1-3c2-15 11-22 23-22 0 12-6 21-23 22Zm-2-9c-12-3-17-11-16-20 10 2 16 8 16 20Z" stroke="var(--color-area-water)" stroke-width="2.25" />
			</svg>
		</aside>
	</div>
</main>
