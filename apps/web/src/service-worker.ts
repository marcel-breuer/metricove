/// <reference types="@sveltejs/kit" />
/// <reference no-default-lib="true" />
/// <reference lib="esnext" />
/// <reference lib="webworker" />

import { version } from '$app/env';
import { assets as staticFiles, immutable } from '$app/manifest';

const sw = self as unknown as ServiceWorkerGlobalScope;
const shell = `metricove-shell-${version}`;
// Page HTML is rendered without household data (everything private is fetched from /api by the client), so it is safe to keep.
const offlinePages = ['/', '/modules/shopping', '/modules/tasks'];
// Manifest paths are relative to the base path; normalise to absolute pathnames.
const toPath = (path: string): string => new URL(path, `${sw.location.origin}/`).pathname;
const assets = new Set([...immutable, ...staticFiles].map((entry) => toPath(entry.path)));

sw.addEventListener('install', (event) => {
	event.waitUntil((async () => {
		const cache = await caches.open(shell);
		await cache.addAll([...assets]);
		// One failing page must not block installation, so these are best effort.
		await Promise.all(offlinePages.map(async (path) => {
			try {
				const response = await fetch(path, { credentials: 'same-origin' });
				if (response.ok && !response.redirected) await cache.put(path, response);
			} catch {
				// Cached on the next successful visit instead.
			}
		}));
		await sw.skipWaiting();
	})());
});

sw.addEventListener('activate', (event) => {
	event.waitUntil((async () => {
		for (const key of await caches.keys()) {
			if (key.startsWith('metricove-shell-') && key !== shell) await caches.delete(key);
		}
		await sw.clients.claim();
	})());
});

sw.addEventListener('fetch', (event) => {
	const request = event.request;
	const url = new URL(request.url);
	if (request.method !== 'GET' || url.origin !== sw.location.origin) return;
	// API answers carry private data and the auth routes must always hit the server: never cached here.
	if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/login') || url.pathname.startsWith('/logout')) return;

	event.respondWith((async () => {
		const cache = await caches.open(shell);

		if (request.mode !== 'navigate') {
			if (assets.has(url.pathname)) return (await cache.match(url.pathname)) ?? fetch(request);
			return fetch(request);
		}

		try {
			const response = await fetch(request);
			if (response.ok && !response.redirected && offlinePages.includes(url.pathname)) await cache.put(url.pathname, response.clone());
			return response;
		} catch {
			return (await cache.match(url.pathname)) ?? Response.error();
		}
	})());
});
