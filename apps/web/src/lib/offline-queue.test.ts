import { describe, expect, it } from 'bun:test';
import {
	discardChange,
	enqueueChange,
	listChanges,
	replayChanges,
	retryChange,
	type OfflineChange,
	type OfflineChangeInput,
	type OfflineStore,
	type SendResult
} from './offline-queue';

function memoryStore(): OfflineStore & { rows: Map<string, OfflineChange> } {
	const rows = new Map<string, OfflineChange>();
	return {
		rows,
		all: async () => [...rows.values()].map((row) => structuredClone(row)),
		put: async (change) => void rows.set(change.id, structuredClone(change)),
		remove: async (id) => void rows.delete(id)
	};
}

const shoppingCheck = (entityId: number, version: number, checked = true, accountId = 1): OfflineChangeInput => ({
	accountId,
	kind: 'shopping-check',
	entityId,
	parentId: 7,
	label: `Item ${entityId}`,
	path: `/api/shopping/items/${entityId}/checked`,
	method: 'PATCH',
	body: { expected_version: version, checked }
});

const ok = (version?: number): SendResult => ({ status: 200, version });

describe('offline queue', () => {
	it('replays queued changes oldest first and removes the ones the server accepted', async () => {
		const store = memoryStore();
		await enqueueChange(store, shoppingCheck(1, 3), 100);
		await enqueueChange(store, shoppingCheck(2, 5), 101);
		const sent: number[] = [];

		const result = await replayChanges(store, async (change) => (sent.push(change.entityId), ok()), 1);

		expect(sent).toEqual([1, 2]);
		expect(result).toEqual({ sent: 2, conflicts: 0, stopped: null });
		expect(await listChanges(store)).toEqual([]);
	});

	it('collapses repeated taps on one record into the final intent and the first observed version', async () => {
		const store = memoryStore();
		await enqueueChange(store, shoppingCheck(1, 3, true), 100);
		await enqueueChange(store, shoppingCheck(1, 3, false), 101);

		const rows = await listChanges(store);
		expect(rows).toHaveLength(1);
		expect(rows[0].body).toEqual({ expected_version: 3, checked: false });
	});

	it('chains versions: a later change to the same record continues from the version the server returned', async () => {
		const store = memoryStore();
		const first = await enqueueChange(store, { ...shoppingCheck(1, 3), kind: 'task-complete', body: { expected_version: 3 } }, 100);
		await store.put({ ...first, id: 'second', createdAt: 200, body: { expected_version: 3 } });
		const versions: number[] = [];

		await replayChanges(store, async (change) => (versions.push(change.body.expected_version), ok(change.body.expected_version + 1)), 1);

		expect(versions).toEqual([3, 4]);
	});

	it('keeps a version conflict visible, never overwrites, and holds later changes to the same record', async () => {
		const store = memoryStore();
		const first = await enqueueChange(store, shoppingCheck(1, 3), 100);
		await store.put({ ...first, id: 'later', createdAt: 200 });
		await enqueueChange(store, shoppingCheck(2, 5), 300);
		const sent: string[] = [];

		const result = await replayChanges(
			store,
			async (change) => (sent.push(change.id), change.entityId === 1 ? { status: 409 } : ok()),
			1
		);

		expect(result.conflicts).toBe(1);
		expect(sent).toHaveLength(2);
		const rows = await listChanges(store);
		expect(rows.find((row) => row.id === first.id)).toMatchObject({ status: 'conflict', reason: 'version' });
		expect(rows.find((row) => row.id === 'later')).toMatchObject({ status: 'queued' });
		expect(sent).not.toContain('later');
	});

	it('records permission, missing and invalid answers as conflicts', async () => {
		for (const [status, reason] of [[403, 'permission'], [404, 'missing'], [422, 'invalid']] as const) {
			const store = memoryStore();
			await enqueueChange(store, shoppingCheck(1, 3), 100);
			await replayChanges(store, async () => ({ status }), 1);
			expect((await listChanges(store))[0]).toMatchObject({ status: 'conflict', reason });
		}
	});

	it('stops and keeps everything queued when the network or server is unavailable', async () => {
		for (const send of [async () => { throw new TypeError('Failed to fetch'); }, async () => ({ status: 503 })]) {
			const store = memoryStore();
			await enqueueChange(store, shoppingCheck(1, 3), 100);
			await enqueueChange(store, shoppingCheck(2, 5), 101);
			const result = await replayChanges(store, send, 1);
			expect(result.stopped).toBe('offline');
			expect((await listChanges(store)).map((row) => row.status)).toEqual(['queued', 'queued']);
		}
	});

	it('stops on an expired session without discarding anything', async () => {
		const store = memoryStore();
		await enqueueChange(store, shoppingCheck(1, 3), 100);
		const result = await replayChanges(store, async () => ({ status: 401 }), 1);
		expect(result.stopped).toBe('unauthenticated');
		expect(await listChanges(store)).toHaveLength(1);
	});

	it('never replays another account\'s changes', async () => {
		const store = memoryStore();
		await enqueueChange(store, shoppingCheck(1, 3, true, 1), 100);
		await enqueueChange(store, shoppingCheck(9, 3, true, 2), 101);
		const sent: number[] = [];

		await replayChanges(store, async (change) => (sent.push(change.entityId), ok()), 2);

		expect(sent).toEqual([9]);
		expect((await listChanges(store, 1))).toHaveLength(1);
	});

	it('retries a conflict on top of the fresh server version, or discards it', async () => {
		const store = memoryStore();
		const change = await enqueueChange(store, shoppingCheck(1, 3), 100);
		await replayChanges(store, async () => ({ status: 409 }), 1);

		await retryChange(store, change.id, 8);
		expect((await listChanges(store))[0]).toMatchObject({ status: 'queued', body: { expected_version: 8, checked: true } });
		expect((await listChanges(store))[0].reason).toBeUndefined();

		await discardChange(store, change.id);
		expect(await listChanges(store)).toEqual([]);
	});
});
