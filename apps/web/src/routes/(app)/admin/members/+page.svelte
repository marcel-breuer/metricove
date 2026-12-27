<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import { Ellipsis } from '@lucide/svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import Button from '#lib/ui/Button.svelte';
	import SettingsGroup from '#lib/ui/SettingsGroup.svelte';
	import SettingsRow from '#lib/ui/SettingsRow.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import { t } from '#lib/i18n';
	import { formatDateTime } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { MCP_MODULE_LABELS } from '#lib/mcp-permissions';
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse, type AuthUser } from '#lib/auth';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';

	type Member = AuthUser & {
		is_active: boolean;
		created_at: string;
	};

	type AccessState = {
		is_admin: boolean;
		is_active: boolean;
	};

	type AuditEvent = {
		id: number;
		actor_user_id: number | null;
		subject_user_id: number;
		action: string;
		details: {
			before?: AccessState | Record<string, boolean>;
			after?: AccessState | Record<string, boolean>;
		source?: string;
		module_key?: string;
		} | null;
		created_at: string;
	};

	type MemberResponse = ApiResponse & { members?: Member[]; member?: Member };
	type AuditResponse = ApiResponse & { events?: AuditEvent[] };
	type AccessChanges = Partial<Pick<Member, 'is_admin' | 'is_active'>>;

	let me = $state<AuthUser | null>(null);
	let members = $state<Member[]>([]);
	let events = $state<AuditEvent[]>([]);
	let loading = $state(true);
	let busy = $state(false);
	const activeAdminCount = $derived(members.filter((member) => member.is_admin && member.is_active).length);
	let memberToRemove = $state<Member | null>(null);
	let removeModalOpen = $state(false);
	let message = $state('');
	let loadError = $state('');
	let error = $state('');

	onMount(() => {
		void loadMembers();
	});

	async function loadMembers(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const sessionResponse = await fetch('/api/auth/session', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (sessionResponse.status === 401) {
				await goto('/login');
				return;
			}
			if (!sessionResponse.ok) throw new Error('Member information is unavailable.');
			me = ((await sessionResponse.json()) as ApiResponse).user ?? null;

			const [memberResponse, auditResponse] = await Promise.all([
				fetch('/api/admin/members', { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
				fetch('/api/admin/member-audit', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			]);
			if (memberResponse.status === 401 || auditResponse.status === 401) {
				await goto('/login');
				return;
			}
			if (memberResponse.status === 403 || auditResponse.status === 403) {
				throw new Error('Only an active household administrator can manage members.');
			}
			if (!memberResponse.ok || !auditResponse.ok) throw new Error('Member information is unavailable. Check your connection and try again.');

			members = ((await memberResponse.json()) as MemberResponse).members ?? [];
			events = ((await auditResponse.json()) as AuditResponse).events ?? [];
			loadError = '';
		} catch (cause) {
			loadError = cause instanceof Error ? cause.message : 'Member information is unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function updateMember(member: Member, changes: AccessChanges): Promise<void> {
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch(`/api/admin/members/${member.id}`, {
				method: 'PATCH',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify(changes)
			});
			const result = (await response.json()) as MemberResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) {
				error = firstError(result) || result.message || 'Member access could not be updated.';
				return;
			}

			message = result.message ?? 'Member access updated.';
			await loadMembers();
		} catch {
			error = 'Member access could not be updated. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}

	async function removeMember(member: Member): Promise<void> {
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch(`/api/admin/members/${member.id}`, {
				method: 'DELETE',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token }
			});
			const result = (await response.json()) as ApiResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) {
				error = result.message || 'Member could not be removed.';
				return;
			}

			if (member.id === me?.id) {
				await goto('/login');
				return;
			}
			message = result.message ?? 'Member removed.';
			memberToRemove = null;
			removeModalOpen = false;
			await loadMembers();
		} catch {
			error = 'Member could not be removed. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}

	function eventLabel(action: string): string {
		const labels: Record<string, string> = {
			'member.promoted': 'Administrator access granted',
			'member.demoted': 'Administrator access removed',
			'member.activated': 'Member reactivated',
			'member.suspended': 'Member suspended',
			'member.access_changed': 'Member access changed',
			'member.module_permissions_changed': 'Module permissions changed',
			'member.removed': 'Member removed',
			'admin.recovered': 'Administrator access recovered'
		};
		return labels[action] ?? 'Member access updated';
	}

	function eventSummary(event: AuditEvent): string {
		const subject = $t('Member #{id}', { id: event.subject_user_id });
		if (event.action === 'member.removed') return subject;
		if (event.action === 'admin.recovered') return $t('Member #{id} was restored as an active administrator.', { id: event.subject_user_id });
		if (event.action === 'member.module_permissions_changed') {
			const moduleName = event.details?.module_key ?? 'Module';
			return `${subject} · ${$t(MCP_MODULE_LABELS[moduleName] ?? moduleName)} ${$t('capabilities updated')}`;
		}

		const before = event.details?.before;
		const after = event.details?.after;
		if (!before || !after) return subject;

		const changes: string[] = [];
		if (before.is_admin !== after.is_admin) changes.push($t(after.is_admin ? 'Administrator' : 'Member'));
		if (before.is_active !== after.is_active) changes.push($t(after.is_active ? 'Active' : 'Suspended'));
		return `${subject} · ${changes.join(', ')}`;
	}
</script>

<svelte:head>
	<title>{$t("Household members")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Manage member access for your Metricove household.")} />
</svelte:head>

<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		{#if message}<Notice tone="success" message={message} class="mt-8" />{/if}
		{#if error}<Notice tone="error" message={error} class="mt-8" />{/if}

		<div class="mt-8 flex justify-end">
			<Button variant="ghost" size="small" type="button" disabled={busy} onclick={() => void loadMembers()}>{$t('Refresh')}</Button>
		</div>
		<SettingsGroup id="household-members" title={$t('Household members')} description={$t('At least one active administrator must remain.')} class="mt-2">
			{#if loading}
				<Skeleton variant="list" label={$t('Loading members…')} class="m-4" />
			{:else if loadError}
				<ErrorState class="m-4 w-auto" message={loadError} retry={() => void loadMembers()} />
			{:else if members.length === 0}
				<EmptyState class="m-4 w-auto" variant="compact" title={$t('There are no household members to show.')} />
			{:else}
				{#each members as member (member.id)}
					<SettingsRow id={'member-' + member.id + '-name'} label={member.name + $t(member.id === me?.id ? ' · You' : '')} description={member.email} controlFullWidth>
						{#snippet leading()}
							<span class="grid size-10 shrink-0 place-items-center rounded-full bg-surface-subtle text-sm font-medium text-ink-secondary" aria-hidden="true">
								{member.name.trim().split(/\s+/).map((part) => part[0]).slice(0, 2).join('').toLocaleUpperCase()}
							</span>
						{/snippet}
						<div class="flex flex-wrap items-center gap-2 sm:justify-end">
							<Badge class="px-2.5 py-1 font-medium {member.is_admin ? 'border-accent-ink/30 bg-accent/10 text-accent-ink' : 'border-line-strong text-ink-secondary'} leading-4 whitespace-normal">{$t(member.is_admin ? 'Administrator' : 'Member')}</Badge>
							<Badge class="px-2.5 py-1 font-medium {member.is_active ? 'border-positive/30 bg-positive/10 text-positive' : 'border-warning/30 bg-warning/10 text-warning'} leading-4 whitespace-normal">{$t(member.is_active ? 'Active' : 'Suspended')}</Badge>
							<DropdownMenu.Root>
								<DropdownMenu.Trigger disabled={busy}>
									{#snippet child({ props })}
										<Button {...props} type="button" variant="secondary" size="small" aria-label={$t('Actions for {member}', { member: member.name })}>
											<Ellipsis class="size-4" aria-hidden="true" />
										</Button>
									{/snippet}
								</DropdownMenu.Trigger>
								<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
									<DropdownMenu.Item onSelect={() => void updateMember(member, { is_admin: !member.is_admin })}>{$t(member.is_admin ? 'Demote' : 'Promote')}</DropdownMenu.Item>
									<DropdownMenu.Item onSelect={() => void updateMember(member, { is_active: !member.is_active })}>{$t(member.is_active ? 'Suspend' : 'Reactivate')}</DropdownMenu.Item>
									<DropdownMenu.Item>
										{#snippet child({ props })}<a {...props} href={'/admin/members/' + member.id + '/modules'}>{$t('Module rights')}</a>{/snippet}
									</DropdownMenu.Item>
									<DropdownMenu.Separator />
									<DropdownMenu.Item variant="destructive" onSelect={() => { memberToRemove = member; removeModalOpen = true; }}>{$t(ACTION_LABELS.remove)}</DropdownMenu.Item>
								</DropdownMenu.Content>
							</DropdownMenu.Root>
						</div>
					</SettingsRow>
				{/each}
			{/if}
		</SettingsGroup>
		{#if memberToRemove}<ConfirmModal bind:open={removeModalOpen} title={$t('Remove household member?')} message={$t('Remove {name} from this household? This cannot be undone.', { name: memberToRemove.name })} confirmLabel={$t(ACTION_LABELS.remove)} busy={busy} onConfirm={() => void removeMember(memberToRemove!)} />{/if}

		<SettingsGroup id="member-access-history" title={$t('Recent access history')} description={$t('The latest 100 role and account status changes.')} class="mt-8">
			{#if loading}
				<Skeleton variant="list" label={$t('Loading access history…')} class="m-4" />
			{:else if !loadError && events.length === 0}
				<EmptyState class="m-4 w-auto" variant="compact" title={$t('No member changes have been recorded.')} />
			{:else if !loadError}
				{#each events as event (event.id)}
					<SettingsRow label={$t(eventLabel(event.action))} description={eventSummary(event) + ' · ' + (event.actor_user_id === null ? $t('System recovery') : $t('Administrator #{id}', { id: event.actor_user_id }))}>
						<time datetime={event.created_at} class="whitespace-nowrap text-xs text-ink-muted">{formatDateTime(event.created_at)}</time>
					</SettingsRow>
				{/each}
			{/if}
		</SettingsGroup>
	</div>
</section>
