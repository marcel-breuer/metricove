import { csrfToken } from '#lib/auth';
import {
	discardChange,
	enqueueChange,
	listChanges,
	replayChanges,
	retryChange,
	type OfflineChange,
	type OfflineChangeInput,
	type OfflineStore,
	type ReplayResult
} from '#lib/offline-queue';

export type { OfflineChange, OfflineChangeInput, ReplayResult } from '#lib/offline-queue';

/**
 * Browser-side offline storage. Only shopping lists, open tasks, the app shell and a queue of simple
 * changes live here, always scoped to one account, and everything is wiped on sign-out or account switch.
 */
const DATABASE = 'metricove-offline-v1';
const PRIVATE_CACHE_PREFIX = 'metricove-private-';
export const OFFLINE_SYNCED_EVENT = 'metricove:offline-synced';

type SnapshotKey = 'shell' | 'shopping:lists' | `shopping:list:${number}` | 'tasks';

function openDatabase(): Promise<IDBDatabase> {
	return new Promise((resolve, reject) => {
		const request = indexedDB.open(DATABASE, 1);
		request.onupgradeneeded = () => {
			request.result.createObjectStore('changes', { keyPath: 'id' });
			request.result.createObjectStore('snapshots', { keyPath: 'key' });
			request.result.createObjectStore('meta', { keyPath: 'key' });
		};
		request.onsuccess = () => resolve(request.result);
		request.onerror = () => reject(request.error);
	});
}

async function run<T>(storeName: string, mode: IDBTransactionMode, action: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
	const database = await openDatabase();
	try {
		return await new Promise<T>((resolve, reject) => {
			const request = action(database.transaction(storeName, mode).objectStore(storeName));
			request.onsuccess = () => resolve(request.result);
			request.onerror = () => reject(request.error);
		});
	} finally {
		database.close();
	}
}

const changeStore: OfflineStore = {
	all: () => run<OfflineChange[]>('changes', 'readonly', (store) => store.getAll()),
	put: async (change) => void (await run('changes', 'readwrite', (store) => store.put(change))),
	remove: async (id) => void (await run('changes', 'readwrite', (store) => store.delete(id)))
};

/** True when a request failed because the device could not reach the server, as opposed to a server answer. */
export function isNetworkFailure(cause: unknown): boolean {
	return cause instanceof TypeError || (typeof navigator !== 'undefined' && navigator.onLine === false);
}

export const queueChange = (input: OfflineChangeInput): Promise<OfflineChange> => enqueueChange(changeStore, input);
export const pendingChanges = (accountId: number): Promise<OfflineChange[]> => listChanges(changeStore, accountId);

export async function listConflicts(accountId: number): Promise<OfflineChange[]> {
	return (await listChanges(changeStore, accountId)).filter((change) => change.status === 'conflict');
}

/**
 * Best effort: a snapshot is only a convenience, so a storage failure must never break the screen that saved it.
 * Svelte state proxies cannot be structured-cloned by IndexedDB, hence the JSON round trip (the data is JSON anyway).
 */
export async function saveSnapshot(accountId: number, key: SnapshotKey, value: unknown): Promise<void> {
	try {
		const plain = JSON.parse(JSON.stringify(value)) as unknown;
		await run('snapshots', 'readwrite', (store) => store.put({ key: `${accountId}:${key}`, value: plain }));
	} catch {
		// Offline copy unavailable; the live data is unaffected.
	}
}

export async function readSnapshot<T>(accountId: number, key: SnapshotKey): Promise<T | undefined> {
	const row = await run<{ value: T } | undefined>('snapshots', 'readonly', (store) => store.get(`${accountId}:${key}`));
	return row?.value;
}

/** Removes every offline copy of household data from this browser. */
export async function clearOffline(): Promise<void> {
	const database = await openDatabase();
	try {
		await new Promise<void>((resolve, reject) => {
			const transaction = database.transaction(['changes', 'snapshots', 'meta'], 'readwrite');
			for (const name of ['changes', 'snapshots', 'meta']) transaction.objectStore(name).clear();
			transaction.oncomplete = () => resolve();
			transaction.onerror = () => reject(transaction.error);
		});
	} finally {
		database.close();
	}
	for (const key of await caches.keys()) {
		if (key.startsWith(PRIVATE_CACHE_PREFIX)) await caches.delete(key);
	}
}

/** Another member signed in on this browser: their predecessor's offline data must not stay readable. */
export async function clearForAccount(accountId: number): Promise<void> {
	const owner = await run<{ accountId: number } | undefined>('meta', 'readonly', (store) => store.get('owner'));
	if (owner && owner.accountId !== accountId) await clearOffline();
	await run('meta', 'readwrite', (store) => store.put({ key: 'owner', accountId }));
}

async function sendChange(change: OfflineChange): Promise<{ status: number; version?: number }> {
	const token = csrfToken();
	if (!token) throw new TypeError('Missing CSRF token');
	const response = await fetch(change.path, {
		method: change.method,
		credentials: 'same-origin',
		headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
		body: JSON.stringify(change.body)
	});
	if (!response.ok) return { status: response.status };
	const payload = (await response.json().catch(() => ({}))) as { item?: { version?: number }; task?: { version?: number } };
	return { status: response.status, version: payload.item?.version ?? payload.task?.version };
}

let syncing: Promise<ReplayResult> | null = null;

/** Replays the queue for one account. Concurrent calls share one run; pages reload when something was applied. */
export function syncOffline(accountId: number): Promise<ReplayResult> {
	syncing ??= replayChanges(changeStore, sendChange, accountId)
		.then((result) => {
			if ((result.sent > 0 || result.conflicts > 0) && typeof window !== 'undefined') window.dispatchEvent(new Event(OFFLINE_SYNCED_EVENT));
			return result;
		})
		.finally(() => {
			syncing = null;
		});
	return syncing;
}

async function currentVersion(change: OfflineChange): Promise<number | null> {
	const path = change.kind === 'shopping-check' ? `/api/shopping/lists/${change.parentId}` : '/api/tasks';
	const response = await fetch(path, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
	if (!response.ok) return null;
	const payload = (await response.json()) as { items?: { id: number; version: number }[]; tasks?: { id: number; version: number }[] };
	return (payload.items ?? payload.tasks ?? []).find((row) => row.id === change.entityId)?.version ?? null;
}

/** Re-applies a conflicted change on top of the record's current server version. */
export async function retryConflict(change: OfflineChange): Promise<boolean> {
	const version = await currentVersion(change);
	if (version === null) return false;
	await retryChange(changeStore, change.id, version);
	return true;
}

export const discardConflict = (id: string): Promise<void> => discardChange(changeStore, id);

/** Account that last used this browser's offline storage, or null when nothing is stored. */
export async function offlineOwner(): Promise<number | null> {
	const owner = await run<{ accountId: number } | undefined>('meta', 'readonly', (store) => store.get('owner'));
	return owner?.accountId ?? null;
}
