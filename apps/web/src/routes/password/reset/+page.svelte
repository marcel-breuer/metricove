<script lang="ts">
	import AuthShell from '#lib/ui/AuthShell.svelte';
	import TextField from '#lib/ui/TextField.svelte';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { t } from '#lib/i18n';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';

	let resetToken = '';
	let email = '';
	let password = '';
	let confirmation = '';
	let message = '';
	let error = '';
	let busy = false;

	onMount(() => {
		resetToken = new URLSearchParams(window.location.hash.slice(1)).get('token') ?? '';
		window.history.replaceState(
			window.history.state,
			'',
			window.location.pathname + window.location.search
		);
		if (!resetToken) error = 'This reset link is invalid or has expired. Request a new one.';
		void fetch('/api/auth/session', { headers: { Accept: 'application/json' } }).catch(() => {});
	});

	async function resetPassword(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		if (!resetToken) {
			error = 'This reset link is invalid or has expired. Request a new one.';
			return;
		}
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch('/api/auth/password/reset', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({
					token: resetToken,
					email,
					password,
					password_confirmation: confirmation
				})
			});
			const result = (await response.json()) as ApiResponse;

			if (response.status === 429) {
				error = 'Too many requests. Wait a minute and try again.';
			} else if (response.status === 422) {
				error = firstError(result) || 'This reset link is invalid or has expired.';
			} else if (!response.ok) {
				error = 'Password reset is unavailable. Try again later.';
			} else {
				password = '';
				confirmation = '';
				message = result.message ?? 'Your password has been reset.';
			}
		} catch {
			error = 'Password reset is unavailable. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>{$t("Choose a new password")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Choose a new password for your Metricove account.")} />
</svelte:head>

<AuthShell
	title="Choose a new password"
	note="The reset link expires and cannot be reused after a successful reset."
	wide
>
	<form class="mt-6 grid gap-4" onsubmit={resetPassword} aria-labelledby="auth-title" aria-busy={busy}>
		<div>
			<TextField id="email" name="email" label="Email address" type="email" autocomplete="email" bind:value={email} required maxlength={255} aria-describedby="email-help" />
			<p id="email-help" class="mt-2 text-xs leading-[1.5] text-ink-muted">{$t("Enter the email address that received the reset link.")}</p>
		</div>
		<div>
			<TextField id="password" name="password" label="New password" type="password" autocomplete="new-password" bind:value={password} minlength={12} required />
			<p class="mt-2 text-xs leading-[1.5] text-ink-muted">{$t("Use at least 12 characters.")}</p>
		</div>
		<TextField id="password_confirmation" name="password_confirmation" label="Confirm new password" type="password" autocomplete="new-password" bind:value={confirmation} required />
		{#if message}
			<Notice tone="success" message={message} />
		{/if}
		{#if error}
			<Notice tone="error" message={error} />
		{/if}
		<Button fullWidth size="large" disabled={busy || Boolean(message) || !resetToken} class="disabled:cursor-wait disabled:opacity-60">
			{$t(busy ? 'Saving…' : 'Set new password')}
		</Button>
	</form>

	<a href="/login" class="mt-5 inline-flex text-sm font-semibold text-accent-ink hover:text-ink focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-ink">{$t("Return to sign in")}</a>
</AuthShell>
