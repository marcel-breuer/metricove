<script lang="ts">
	import { page } from '$app/state';
	import { t } from '#lib/i18n';
	import type { LayoutProps } from './$types';
	let { children }: LayoutProps = $props();
	const tabs = [
		{ href: '/admin/settings', label: 'General' },
		{ href: '/admin/members', label: 'Members' },
		{ href: '/admin/invitations', label: 'Invitations' },
		{ href: '/admin/modules', label: 'Modules' }
	];
	const path = $derived(page.url.pathname);
	function active(href: string): boolean {
		return href === '/admin/members' ? path.startsWith(href) : path === href;
	}
</script>

<svelte:head><title>{$t('Settings')} {$t('· Metricove')}</title></svelte:head>
<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		<h1 class="text-2xl font-semibold tracking-tight text-ink">{$t('Settings')}</h1>
		<nav aria-label={$t('Household settings')} class="no-scrollbar mt-5 flex gap-2 overflow-x-auto border-b border-line">
			{#each tabs as tab}
				<a href={tab.href} aria-current={active(tab.href) ? 'page' : undefined} class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm font-medium {active(tab.href) ? 'border-accent-ink text-accent-ink' : 'border-transparent text-ink-muted hover:text-ink'}">{$t(tab.label)}</a>
			{/each}
		</nav>
		<div class="pt-6">{@render children()}</div>
	</div>
</section>
