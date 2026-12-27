<script lang="ts">
	import type { Snippet } from 'svelte';
	import ThemePicker from './ThemePicker.svelte';
	import AuthScene from './AuthScene.svelte';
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
	<div class="mx-auto grid min-h-svh max-w-[110rem] grid-cols-1 px-5 py-5 sm:px-8 sm:py-8 lg:grid-cols-[minmax(22rem,0.86fr)_minmax(0,1.14fr)] lg:gap-[clamp(2rem,6vw,6rem)] lg:pr-8 lg:pl-[clamp(2rem,6vw,6rem)]">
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

			{#if !wide}
				<AuthScene viewBox="0 296 800 420" class="mt-5 hidden h-[11.5rem] w-full rounded-[20px] max-lg:[@media(min-height:780px)]:block" />
			{/if}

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

		<aside class="hidden py-0 lg:block" aria-hidden="true">
			<AuthScene class="sticky top-8 block h-[calc(100svh-4rem)] min-h-[34rem] w-full rounded-[28px]" />
		</aside>
	</div>
</main>
