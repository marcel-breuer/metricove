<script lang="ts">
	import AuthShell from '#lib/ui/AuthShell.svelte';
	import TextField from '#lib/ui/TextField.svelte';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { t } from '#lib/i18n';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';

	let email = '';
	let message = '';
	let error = '';
	let busy = false;

	onMount(() => {
		void fetch('/api/auth/session', { headers: { Accept: 'application/json' } }).catch(() => {});
	});

	async function requestReset(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch('/api/auth/password/email', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({ email })
			});
			const result = (await response.json()) as ApiResponse;

			if (response.status === 429) {
				error = 'Too many requests. Wait a minute and try again.';
			} else if (response.status === 422) {
				error = firstError(result) || 'Enter a valid email address.';
			} else if (!response.ok) {
				error = 'Password reset is unavailable. Try again later.';
			} else {
				message = result.message ?? 'If an account exists for that address, instructions have been sent.';
			}
		} catch {
			error = 'Password reset is unavailable. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>{$t("Reset password")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Request a password reset for your Metricove account.")} />
</svelte:head>

<AuthShell
	title="Reset your password"
	description="Enter your account email."
	note="Reset links are short-lived and can only be used once."
>
	<form class="mt-6 grid gap-4" onsubmit={requestReset} aria-labelledby="auth-title" aria-busy={busy}>
		<TextField id="email" name="email" label="Email address" type="email" autocomplete="email" bind:value={email} required maxlength={255} />
		{#if message}
			<Notice tone="success" message={message} />
		{/if}
		{#if error}
			<Notice tone="error" message={error} />
		{/if}
		<Button fullWidth size="large" disabled={busy} class="disabled:cursor-wait disabled:opacity-60">
			{$t(busy ? 'Sending…' : 'Send reset link')}
		</Button>
	</form>

	<a href="/login" class="mt-5 inline-flex text-sm font-semibold text-accent-ink hover:text-ink focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-ink">{$t("Return to sign in")}</a>
</AuthShell>
