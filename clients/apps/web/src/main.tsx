import '@fontsource-variable/inter';
import '@fontsource-variable/plus-jakarta-sans';
import { ApiFailure, ApiProvider, BrokenPage, setBuild, watchErrors } from '@collabhub/features';
import { appName, onWords, setAppName } from '@collabhub/i18n';
import { ThemeProvider, ToastProvider } from '@collabhub/ui';
import { MutationCache, QueryCache, QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { App } from './App';
import { AppRouter } from './AppRouter';
import './app.css';

// The served page carries APP_NAME (SpaController); dev and preview builds read it from the .env.
if (!appName()) setAppName(import.meta.env.VITE_APP_NAME ?? '');
if (document.title.includes('%')) document.title = appName();

watchErrors(import.meta.env.VITE_APP_VERSION);
setBuild(import.meta.env.VITE_APP_VERSION, import.meta.env.BASE_URL);

// Safari's own pinch, where it doesn't go by the styles. A Mac's trackpad may still zoom.
if (navigator.maxTouchPoints > 1) document.addEventListener('gesturestart', (e) => e.preventDefault(), { passive: false });

const root = document.getElementById('root');
if (!root) throw new Error('Missing #root');

/** Logged out or suspended meanwhile: ask again who is signed in, and RequireAuth shows the page for that. */
const askAgain = (error: unknown) => {
  if (error instanceof ApiFailure && (error.status === 401 || error.error.code === 'account_suspended')) void queryClient.invalidateQueries({ queryKey: ['me'] });
};

const queryClient: QueryClient = new QueryClient({
  queryCache: new QueryCache({ onError: askAgain }),
  mutationCache: new MutationCache({ onError: askAgain }),
  defaultOptions: {
    // Without internet a tap says so at once; it is never kept for later.
    mutations: { networkMode: 'always' },
    queries: { staleTime: 30_000, gcTime: 24 * 3_600_000, retry: (count, error) => count < 2 && !(error as { status?: number }).status },
  },
});

const page = createRoot(root);
/** With new elements from the top down everything is drawn once more, and keeps what it holds. */
const draw = () => page.render(
  <StrictMode>
    <ThemeProvider>
      <BrokenPage>
        <ToastProvider>
          <QueryClientProvider client={queryClient}>
            <ApiProvider baseUrl="/api/v1">
              <AppRouter basename={(import.meta.env.VITE_ROUTER_BASE ?? import.meta.env.BASE_URL).replace(/\/$/, '')}>
                <App />
              </AppRouter>
            </ApiProvider>
          </QueryClientProvider>
        </ToastProvider>
      </BrokenPage>
    </ThemeProvider>
  </StrictMode>,
);

draw();
// In another language everything the server had said is asked for again; until then it stays as it was.
onWords(() => {
  draw();
  void queryClient.invalidateQueries();
});
