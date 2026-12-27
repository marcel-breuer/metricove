<script lang="ts">
	import { Card } from '#lib/components/ui/card/index.js';
	import { t } from '#lib/i18n';

	let { label = 'Gathering your household for today…' }: { label?: string } = $props();
</script>

<div role="status" aria-busy="true" aria-label={$t(label)} class="mt-6 grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
	<span class="sr-only">{$t(label)}</span>
	<Card variant="surface" class="min-w-0 p-4 sm:p-5 md:col-span-2" aria-hidden="true">
		<div class="mb-5 h-5 w-28 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		{#each [1, 2, 3] as row (row)}
			<div class="flex items-start gap-3 border-t border-line py-4 first:border-0">
				<div class="size-11 shrink-0 animate-pulse rounded-full bg-surface-subtle motion-reduce:animate-none"></div>
				<div class="min-w-0 flex-1 space-y-3">
					<div class="h-4 w-3/4 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
					<div class="h-3 w-1/3 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
				</div>
			</div>
		{/each}
	</Card>
	<Card variant="surface" class="min-w-0 p-4 sm:p-5" aria-hidden="true">
		<div class="mb-5 h-5 w-28 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		<div class="space-y-4">
			<div class="h-4 w-4/5 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
			<div class="h-4 w-2/3 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		</div>
	</Card>
	<Card variant="surface" class="min-w-0 p-4 sm:p-5" aria-hidden="true">
		<div class="mb-5 h-5 w-24 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		<div class="mb-4 h-8 w-16 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		<div class="space-y-3">
			<div class="h-4 w-full animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
			<div class="h-4 w-5/6 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		</div>
	</Card>
	<Card variant="surface" class="min-w-0 p-4 sm:p-5" aria-hidden="true">
		<div class="mb-5 h-5 w-24 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		<div class="space-y-4">
			<div class="h-4 w-3/4 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
			<div class="h-4 w-1/2 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		</div>
	</Card>
	<Card variant="surface" class="min-w-0 p-4 sm:p-5 md:col-span-2" aria-hidden="true">
		<div class="mb-5 h-5 w-32 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		<div class="grid gap-4 sm:grid-cols-2">
			{#each [1, 2] as row (row)}
				<div class="space-y-3 border-t border-line pt-4 first:border-0">
					<div class="h-4 w-2/3 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
					<div class="h-7 w-1/2 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
					<div class="h-7 w-full animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
				</div>
			{/each}
		</div>
	</Card>
	<Card variant="surface" class="min-w-0 p-4 sm:p-5 md:col-span-2 xl:col-span-2" aria-hidden="true">
		<div class="flex items-center justify-between gap-4">
			<div class="h-5 w-32 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
			<div class="h-8 w-20 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
		</div>
		<div class="mt-4 grid gap-4 sm:grid-cols-2">
			{#each [1, 2] as chart (chart)}
				<div class="space-y-3 border-t border-line pt-4 first:border-0">
					<div class="h-4 w-2/3 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
					<div class="h-3 w-1/2 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
					<div class="h-7 w-full animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
				</div>
			{/each}
		</div>
	</Card>
</div>
