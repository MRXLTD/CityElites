import { readFileSync } from 'node:fs';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

export default defineConfig({
  // Served from /app/ on the live domain (see bin/publish-app); dev and tests use /.
  base: process.env.VITE_BASE ?? '/',
  // The Laravel .env: VITE_APP_NAME (= APP_NAME) names the app in dev and
  // preview. Served pages get the live APP_NAME from SpaController instead.
  envDir: '../../..',
  // The one number in VERSION: error reports say which build they came from.
  define: { 'import.meta.env.VITE_APP_VERSION': JSON.stringify(readFileSync(new URL('../../../VERSION', import.meta.url), 'utf8').trim()) },
  plugins: [react(), tailwindcss()],
  server: { port: 5173 },
});
