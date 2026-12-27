<script lang="ts">
	import { page } from '$app/state';
	import AuthShell from '#lib/ui/AuthShell.svelte';
	import Button from '#lib/ui/Button.svelte';
	import { t } from '#lib/i18n';

	const title = $derived(page.status === 404 ? 'Page not found.' : 'Something went wrong.');
</script>

<svelte:head>
	<title>{$t(title)} {$t('· Metricove')}</title>
</svelte:head>

<AuthShell {title}>
	<Button href="/" size="large" class="mt-6">{$t('Back to home')}</Button>
</AuthShell>
