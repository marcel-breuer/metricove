import { afterEach, describe, expect, it, mock } from 'bun:test';
import { dismissUndo, runUndo, showUndo, subscribeUndo } from './undo';

afterEach(() => dismissUndo());

describe('undo toast store', () => {
	it('expires after its duration', async () => {
		const listener = mock(() => {});
		const unsubscribe = subscribeUndo(listener);
		showUndo({ message: 'Done', undo: () => {} }, 5);
		await new Promise((resolve) => setTimeout(resolve, 15));
		expect(listener).toHaveBeenLastCalledWith(null);
		unsubscribe();
	});

	it('replaces an active action and runs only the latest undo', async () => {
		const first = mock(() => {});
		const second = mock(() => {});
		showUndo({ message: 'First', undo: first });
		showUndo({ message: 'Second', undo: second });
		await runUndo();
		expect(first).not.toHaveBeenCalled();
		expect(second).toHaveBeenCalledTimes(1);
	});

	it('reports a failed undo instead of throwing', async () => {
		const listener = mock((_action: unknown) => {});
		const unsubscribe = subscribeUndo(listener);
		showUndo({ message: 'Done', undo: () => Promise.reject(new Error('conflict')) });
		await runUndo();
		expect(listener).toHaveBeenLastCalledWith({ message: 'The change could not be undone.' });
		unsubscribe();
	});

	it('expires and ignores undo after dismissal', async () => {
		const undo = mock(() => {});
		showUndo({ message: 'Done', undo });
		dismissUndo();
		await runUndo();
		expect(undo).not.toHaveBeenCalled();
	});
});
