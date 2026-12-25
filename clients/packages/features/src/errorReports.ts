/**
 * What breaks in a browser goes to the team (Admin → Errors), once for each
 * kind and a few times a visit at most. Never what a member typed, and no
 * address with a one-time token in it.
 */
const MOST = 10;
const seen = new Set<string>();
let version: string | undefined;

/** One-time links carry their token in the path: /login/link/…. */
export const withoutTokens = (path: string): string => path.replace(/\/[^/]{20,}/g, '/…');

/** An answer the server gave (a refusal, a missing page) is no fault of the page. */
const isAnswer = (error: unknown) => typeof error === 'object' && error !== null && ('status' in error || 'error' in error);

export function reportError(error: unknown): void {
  if (error === null || error === undefined || isAnswer(error)) return;
  const message = (error instanceof Error ? `${error.name}: ${error.message}` : String(error)).slice(0, 1000);
  if (message === '' || seen.size >= MOST || seen.has(message)) return;
  seen.add(message);
  void fetch('/api/v1/errors', {
    method: 'POST',
    // Still sent when the page is left right away.
    keepalive: true,
    credentials: 'include',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
    body: JSON.stringify({
      source: 'web',
      message,
      stack: error instanceof Error ? (error.stack ?? '').slice(0, 8000) : null,
      page: withoutTokens(window.location.pathname).slice(0, 300),
      version,
      device: navigator.userAgent.slice(0, 200),
    }),
  }).catch(() => undefined);
}

/** Once, before the first page: errors nobody caught. */
export function watchErrors(build?: string): void {
  version = build;
  window.addEventListener('error', (e) => reportError(e.error ?? e.message));
  window.addEventListener('unhandledrejection', (e) => reportError(e.reason));
}
