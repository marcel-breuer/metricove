/** A toast with an optional undo. Without `undo` it only reports a message. */
export type UndoAction = { message: string; undo?: () => void | Promise<void> };

let current: UndoAction | null = null;
let timer: ReturnType<typeof setTimeout> | null = null;
let expiresAt = 0;
let remaining = 0;
const listeners = new Set<(action: UndoAction | null) => void>();

function publish(): void {
	for (const listener of listeners) listener(current);
}

function clearTimer(): void {
	if (timer !== null) clearTimeout(timer);
	timer = null;
}

export function subscribeUndo(listener: (action: UndoAction | null) => void): () => void {
	listeners.add(listener);
	listener(current);
	return () => listeners.delete(listener);
}

export function showUndo(action: UndoAction, duration = 6000): void {
	clearTimer();
	current = action;
	remaining = duration;
	expiresAt = Date.now() + duration;
	publish();
	startTimer();
}

function startTimer(): void {
	clearTimer();
	expiresAt = Date.now() + remaining;
	timer = setTimeout(() => dismissUndo(), remaining);
}

export function pauseUndo(): void {
	if (timer === null) return;
	remaining = Math.max(0, expiresAt - Date.now());
	clearTimer();
}

export function resumeUndo(): void {
	if (current && timer === null) startTimer();
}

export function dismissUndo(): void {
	clearTimer();
	current = null;
	publish();
}

export async function runUndo(): Promise<void> {
	const action = current;
	if (!action?.undo) return;
	dismissUndo();
	try {
		await action.undo();
	} catch {
		// The record may have changed meanwhile; undo goes through the normal API with its permission and version checks.
		showUndo({ message: 'The change could not be undone.' });
	}
}
