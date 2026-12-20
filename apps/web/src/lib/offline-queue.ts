/**
 * Offline change queue. It is storage- and network-agnostic so the replay, version-chain and
 * conflict rules can be tested without a browser; `offline.ts` wires it to IndexedDB and fetch.
 */
export type OfflineKind = 'shopping-check' | 'task-complete';
export type ConflictReason = 'version' | 'permission' | 'missing' | 'invalid';

export type OfflineChange = {
	id: string;
	accountId: number;
	kind: OfflineKind;
	entityId: number;
	/** Context needed to resolve a conflict later, e.g. the shopping list id. */
	parentId: number | null;
	label: string;
	path: string;
	method: 'PATCH' | 'POST';
	body: Record<string, unknown> & { expected_version: number };
	createdAt: number;
	status: 'queued' | 'conflict';
	reason?: ConflictReason;
};

export type OfflineChangeInput = Omit<OfflineChange, 'id' | 'createdAt' | 'status' | 'reason'>;

export interface OfflineStore {
	all(): Promise<OfflineChange[]>;
	put(change: OfflineChange): Promise<void>;
	remove(id: string): Promise<void>;
}

export type SendResult = { status: number; version?: number };
export type Sender = (change: OfflineChange) => Promise<SendResult>;
export type ReplayResult = { sent: number; conflicts: number; stopped: 'offline' | 'unauthenticated' | null };

const entityKey = (change: Pick<OfflineChange, 'kind' | 'entityId'>): string => `${change.kind}:${change.entityId}`;
const ordered = (changes: OfflineChange[]): OfflineChange[] => [...changes].sort((a, b) => a.createdAt - b.createdAt);

export async function listChanges(store: OfflineStore, accountId?: number): Promise<OfflineChange[]> {
	const all = ordered(await store.all());
	return accountId === undefined ? all : all.filter((change) => change.accountId === accountId);
}

export async function enqueueChange(store: OfflineStore, input: OfflineChangeInput, now: number = Date.now()): Promise<OfflineChange> {
	const existing = ordered(await store.all());
	const key = entityKey(input);
	const pending = existing.find((change) => change.status === 'queued' && change.accountId === input.accountId && entityKey(change) === key);
	if (pending) {
		// Repeated taps on the same record collapse into the final intent, keeping the version first observed on the device.
		const merged: OfflineChange = { ...pending, body: { ...input.body, expected_version: pending.body.expected_version } };
		await store.put(merged);
		return merged;
	}
	const latest = existing.reduce((max, change) => Math.max(max, change.createdAt), 0);
	const change: OfflineChange = { ...input, id: crypto.randomUUID(), createdAt: Math.max(now, latest + 1), status: 'queued' };
	await store.put(change);
	return change;
}

function reasonFor(status: number): ConflictReason | null {
	if (status === 409) return 'version';
	if (status === 403) return 'permission';
	if (status === 404) return 'missing';
	if (status === 422) return 'invalid';
	return null;
}

/**
 * Replays queued changes oldest first. The server stays authoritative: a rejected change is kept as a
 * visible conflict and never retried automatically or force-applied. Later changes to the same record
 * wait behind an unresolved conflict so they cannot be applied out of order.
 */
export async function replayChanges(store: OfflineStore, send: Sender, accountId: number): Promise<ReplayResult> {
	const result: ReplayResult = { sent: 0, conflicts: 0, stopped: null };
	const blocked = new Set<string>();
	for (const change of await listChanges(store, accountId)) {
		if (change.status === 'conflict') blocked.add(entityKey(change));
	}

	for (const listed of await listChanges(store, accountId)) {
		if (listed.status !== 'queued' || blocked.has(entityKey(listed))) continue;
		// Re-read: an earlier success may have moved this change onto a newer server version.
		const change = (await store.all()).find((candidate) => candidate.id === listed.id) ?? listed;

		let response: SendResult;
		try {
			response = await send(change);
		} catch {
			result.stopped = 'offline';
			break;
		}

		if (response.status >= 200 && response.status < 300) {
			await store.remove(change.id);
			result.sent++;
			if (response.version !== undefined) await rebaseLater(store, change, response.version);
			continue;
		}
		if (response.status === 401) {
			result.stopped = 'unauthenticated';
			break;
		}
		const reason = reasonFor(response.status);
		if (reason === null) {
			// 5xx, 429 and similar are transient: keep the queue intact and try again later.
			result.stopped = 'offline';
			break;
		}
		await store.put({ ...change, status: 'conflict', reason });
		blocked.add(entityKey(change));
		result.conflicts++;
	}
	return result;
}

/** After a change succeeds, later queued changes to the same record continue from the version the server returned. */
async function rebaseLater(store: OfflineStore, done: OfflineChange, version: number): Promise<void> {
	for (const later of ordered(await store.all())) {
		if (later.status === 'queued' && later.accountId === done.accountId && later.createdAt > done.createdAt && entityKey(later) === entityKey(done)) {
			await store.put({ ...later, body: { ...later.body, expected_version: version } });
		}
	}
}

/** Re-queues a conflicted change on top of the version the member has now seen from the server. */
export async function retryChange(store: OfflineStore, id: string, serverVersion: number): Promise<void> {
	const change = (await store.all()).find((candidate) => candidate.id === id);
	if (!change || change.status !== 'conflict') return;
	const { reason: _reason, ...rest } = change;
	await store.put({ ...rest, status: 'queued', body: { ...change.body, expected_version: serverVersion } });
}

export async function discardChange(store: OfflineStore, id: string): Promise<void> {
	await store.remove(id);
}
