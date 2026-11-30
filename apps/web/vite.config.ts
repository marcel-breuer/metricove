import adapter from '@sveltejs/adapter-bun';
import tailwindcss from '@tailwindcss/vite';
import { sveltekit } from '@sveltejs/kit/vite';
import { defineConfig } from 'vite';

export default defineConfig({
	// The runtime image ships only /app/build, so server code must not import packages from node_modules.
	ssr: { noExternal: ['markdown-it'] },
	plugins: [tailwindcss(), sveltekit({ adapter: adapter() })]
});
