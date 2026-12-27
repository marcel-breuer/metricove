<script lang="ts">
	import AuthShell from '#lib/ui/AuthShell.svelte';
	import Button from '#lib/ui/Button.svelte';
	import TextField from '#lib/ui/TextField.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { goto } from '$app/navigation';
	import { t } from '#lib/i18n';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';

	let invitationToken = '';
	let name = '';
	let password = '';
	let confirmation = '';
	let message = '';
	let error = '';
	let busy = false;

	onMount(() => {
		invitationToken = new URLSearchParams(window.location.hash.slice(1)).get('token') ?? '';
		window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
		if (!invitationToken) error = 'This invitation link is invalid or expired. Ask your household administrator for a new one.';
		void fetch('/api/auth/session', { headers: { Accept: 'application/json' } }).catch(() => {});
	});

	async function claimInvitation(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		if (!invitationToken) {
			error = 'This invitation link is invalid or expired. Ask your household administrator for a new one.';
			return;
		}
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch('/api/invitations/claim', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({
					token: invitationToken,
					name,
					password,
					password_confirmation: confirmation
				})
			});
			const result = (await response.json()) as ApiResponse;
			if (response.status === 429) {
				error = 'Too many attempts. Wait a minute and try again.';
			} else if (!response.ok) {
				error = result.errors ? firstError(result) : (result.message ?? 'This invitation could not be claimed.');
			} else {
				password = '';
				confirmation = '';
				invitationToken = '';
				message = result.message ?? 'Your account is ready. You are signed in.';
				void goto('/');
			}
		} catch {
			error = 'The invitation could not be claimed. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>{$t("Accept invitation")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Choose your name and password to join a Metricove household.")} />
</svelte:head>

<AuthShell
	title="Create your account"
	description="Choose your name and password."
	note="The invitation link expires according to this household's settings and cannot be reused."
	wide
>
	<form class="mt-6 grid gap-4" onsubmit={claimInvitation} aria-labelledby="auth-title" aria-busy={busy}>
		<TextField id="name" name="name" label="Your name" autocomplete="name" bind:value={name} required maxlength={255} />
		<div>
			<TextField id="password" name="password" label="Password" type="password" autocomplete="new-password" aria-describedby="invitation-password-guidance" bind:value={password} minlength={12} required />
			<p id="invitation-password-guidance" class="mt-2 text-xs leading-[1.5] text-ink-muted">{$t("Use at least 12 characters.")}</p>
		</div>
		<TextField id="password_confirmation" name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" aria-describedby="invitation-password-guidance" bind:value={confirmation} required />
		{#if message}
			<Notice tone="success" message={message} />
		{/if}
		{#if error}
			<Notice tone="error" message={error} />
		{/if}
		<Button type="submit" disabled={busy || Boolean(message) || !invitationToken} fullWidth size="large" class="disabled:cursor-wait disabled:opacity-60">
			{$t(busy ? 'Creating account…' : 'Accept invitation')}
		</Button>
	</form>

	{#if message}
		<a href="/" class="mt-5 inline-flex text-sm font-semibold text-accent-ink hover:text-ink focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-ink">{$t("Open dashboard")}</a>
	{:else}
		<a href="/login" class="mt-5 inline-flex text-sm font-semibold text-accent-ink hover:text-ink focus-visible:rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent-ink">{$t("Return to sign in")}</a>
	{/if}
</AuthShell>
