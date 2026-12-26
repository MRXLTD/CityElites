import { readFileSync } from 'node:fs';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig, type Plugin } from 'vite';

/**
 * assets/offline.json: the files a member needs without internet. Not the
 * gallery, not the scanner's reader (a check-in needs the server) and not the
 * alphabets our texts don't use.
 */
const offlineFiles = (): Plugin => ({
  name: 'offline-files',
  generateBundle(_, bundle) {
    const files = Object.keys(bundle).filter((f) => /\.(js|css|woff2)$/.test(f) && !/(Gallery|jsQR|cyrillic|greek|vietnamese)/.test(f));
    this.emitFile({ type: 'asset', fileName: 'assets/offline.json', source: JSON.stringify(files) });
  },
});

export default defineConfig({
  // Served from /app/ on the live domain (see bin/publish-app); dev and tests use /.
  base: process.env.VITE_BASE ?? '/',
  // The Laravel .env: VITE_APP_NAME (= APP_NAME) names the app in dev and
  // preview. Served pages get the live APP_NAME from SpaController instead.
  envDir: '../../..',
  // The one number in VERSION: error reports say which build they came from.
  define: { 'import.meta.env.VITE_APP_VERSION': JSON.stringify(readFileSync(new URL('../../../VERSION', import.meta.url), 'utf8').trim()) },
  plugins: [react(), tailwindcss(), offlineFiles()],
  server: { port: 5173 },
});
