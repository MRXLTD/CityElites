import '@fontsource-variable/space-grotesk';
import '@fontsource-variable/inter';
import '@fontsource-variable/plus-jakarta-sans';
import { ApiProvider } from '@collabhub/features';
import { appName, setAppName } from '@collabhub/i18n';
import { ThemeProvider, ToastProvider } from '@collabhub/ui';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router';
import { App } from './App';
import './app.css';

// The served page carries APP_NAME (SpaController); dev and preview builds read it from the .env.
if (!appName()) setAppName(import.meta.env.VITE_APP_NAME ?? '');
if (document.title.includes('%')) document.title = appName();

const root = document.getElementById('root');
if (!root) throw new Error('Missing #root');

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 30_000, retry: (count, error) => count < 2 && !(error as { status?: number }).status } },
});

createRoot(root).render(
  <StrictMode>
    <ThemeProvider>
      <ToastProvider>
      <QueryClientProvider client={queryClient}>
        <ApiProvider baseUrl="/api/v1">
          <BrowserRouter basename={(import.meta.env.VITE_ROUTER_BASE ?? import.meta.env.BASE_URL).replace(/\/$/, '')}>
            <App />
          </BrowserRouter>
        </ApiProvider>
      </QueryClientProvider>
      </ToastProvider>
    </ThemeProvider>
  </StrictMode>,
);
