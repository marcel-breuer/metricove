<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import Button from '#lib/ui/Button.svelte';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import Notice from '#lib/ui/Notice.svelte';
	import { t } from '#lib/i18n';
	import { formatDateTime } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import SettingsGroup from '#lib/ui/SettingsGroup.svelte';
	import SettingsRow from '#lib/ui/SettingsRow.svelte';

	type Invitation = {
		id: number;
		email: string;
		created_at: string;
		updated_at: string;
		expires_at: string;
		is_expired: boolean;
	};

	type InvitationResponse = ApiResponse & {
		invitations?: Invitation[];
		invitation?: Invitation;
	};

	let email = $state('');
	let invitations = $state<Invitation[]>([]);
	let loading = $state(true);
	let busy = $state(false);
	let message = $state('');
	let loadError = $state('');
	let error = $state('');
	let createOpen = $state(false);
	let revokeOpen = $state(false);
	let invitationToRevoke = $state<Invitation | null>(null);

	onMount(() => {
		void loadInvitations();
	});

	async function loadInvitations(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const response = await fetch('/api/admin/invitations', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (response.status === 403) throw new Error('Only an active household administrator can manage invitations.');
			if (!response.ok) throw new Error('Invitations are unavailable. Check your connection and try again.');

			const result = (await response.json()) as InvitationResponse;
			invitations = result.invitations ?? [];
		} catch (cause) {
			loadError = cause instanceof Error ? cause.message : 'Invitations are unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function createInvitation(event: SubmitEvent): Promise<void> {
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
			const response = await fetch('/api/admin/invitations', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({ email })
			});
			const result = (await response.json()) as InvitationResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (response.status === 429) {
				error = 'Too many invitation emails were requested. Wait a minute and try again.';
				return;
			}
			if (!response.ok) {
				error = firstError(result) || result.message || 'The invitation could not be sent.';
				await loadInvitations();
				return;
			}

			email = '';
			createOpen = false;
			message = result.message ?? 'Invitation email sent.';
			await loadInvitations();
		} catch {
			error = 'The invitation could not be sent. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}

	async function updateInvitation(invitation: Invitation, action: 'resend' | 'revoke'): Promise<void> {
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch(
				action === 'resend'
					? `/api/admin/invitations/${invitation.id}/resend`
					: `/api/admin/invitations/${invitation.id}`,
				{
					method: action === 'resend' ? 'POST' : 'DELETE',
					credentials: 'same-origin',
					headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }
				}
			);
			const result = (await response.json()) as InvitationResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (response.status === 429) {
				error = 'Too many invitation emails were requested. Wait a minute and try again.';
				return;
			}
			if (!response.ok) {
				error = result.message || 'The invitation could not be updated.';
				return;
			}

			message = result.message ?? (action === 'resend' ? 'Invitation email sent again.' : 'Invitation revoked.');
			await loadInvitations();
			if (action === 'revoke') {
				revokeOpen = false;
				invitationToRevoke = null;
			}
		} catch {
			error = 'The invitation could not be updated. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}
</script>

<svelte:head>
	<title>{$t("Invitations")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Invite members to your Metricove household.")} />
</svelte:head>

<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		{#if message}<Notice tone="success" message={message} class="mt-8" />{/if}
		{#if error}<Notice tone="error" message={error} class="mt-8" />{/if}

		<SettingsGroup id="new-invitation" title={$t('Invite a member')} description={$t('Send an invitation using only their email address. They will choose their own name and password.')} class="mt-8">
			<SettingsRow label={$t('Send an invitation')} description={$t('The invitation link works once and expires according to household settings.')}>
				<Button size="medium" variant="primary" type="button" onclick={() => (createOpen = true)}>{$t(ACTION_LABELS.create)}</Button>
			</SettingsRow>
		</SettingsGroup>
		<Modal bind:open={createOpen} title={$t('Send an invitation')} description={$t('Send an invitation using only their email address. They will choose their own name and password.')}>
			<form class="space-y-5" onsubmit={createInvitation}>
				<div>
					<Label variant="field" for="email" class="mb-2 block text-sm font-medium text-ink-secondary">{$t('Recipient email')}</Label>
					<Input variant="soft" id="email" name="email" type="email" autocomplete="email" bind:value={email} required maxlength={255} />
				</div>
				{#if error}<Notice tone="error" message={error} />{/if}
				<Button size="medium" variant="primary" type="submit" disabled={busy} fullWidth class="disabled:cursor-wait disabled:opacity-60">
					{$t(busy ? 'Sending…' : ACTION_LABELS.create)}
				</Button>
			</form>
		</Modal>

		<div class="mt-8 flex justify-end">
			<Button type="button" onclick={() => void loadInvitations()} variant="ghost" size="small" disabled={busy}>{$t('Refresh')}</Button>
		</div>
		<SettingsGroup id="pending-invitations" title={$t('Pending invitations')} description={$t('Each invitation shows its expiry date and works once.')} class="mt-2">
			{#if loading}
				<Skeleton variant="list" label={$t('Loading invitations…')} class="m-4" />
			{:else if loadError}
				<ErrorState class="m-4 w-auto" message={loadError} retry={() => void loadInvitations()} />
			{:else if invitations.length === 0}
				<EmptyState class="m-4 w-auto" variant="compact" title={$t('There are no pending invitations.')} />
			{:else}
				{#each invitations as invitation (invitation.id)}
					<SettingsRow
						label={invitation.email}
						description={$t(invitation.is_expired ? 'Expired' : 'Expires') + ' ' + formatDateTime(invitation.expires_at)}
						controlFullWidth
					>
						<div class="flex flex-wrap gap-2 sm:justify-end">
							<Button type="button" disabled={busy} onclick={() => void updateInvitation(invitation, 'resend')} aria-label={$t('Resend invitation to {email}', { email: invitation.email })} variant="secondary" size="small">{$t('Resend')}</Button>
							<Button type="button" disabled={busy} onclick={() => { invitationToRevoke = invitation; revokeOpen = true; }} aria-label={$t('Revoke invitation to {email}', { email: invitation.email })} variant="danger" size="small">{$t('Revoke')}</Button>
						</div>
					</SettingsRow>
				{/each}
			{/if}
		</SettingsGroup>
		{#if invitationToRevoke}<ConfirmModal bind:open={revokeOpen} title={$t('Revoke invitation?')} message={$t('Revoke the invitation sent to {email}?', { email: invitationToRevoke.email })} confirmLabel={$t('Revoke')} busy={busy} onConfirm={() => void updateInvitation(invitationToRevoke!, 'revoke')} />{/if}
	</div>
</section>
