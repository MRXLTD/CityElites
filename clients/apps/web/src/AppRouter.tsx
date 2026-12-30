import { LEGAL_PAGES, SITE_PAGES, renewed, useMe } from '@collabhub/features';
import { dissolve } from '@collabhub/ui';
import { useQueryClient } from '@tanstack/react-query';
import { startTransition, useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react';
import { Router, UNSAFE_createBrowserHistory as createBrowserHistory } from 'react-router';

/** The site's own pages, open to members as well (at / they have their Home). */
const isSitePage = (path: string) => path !== '/' && [...SITE_PAGES, ...LEGAL_PAGES].some((p) => p.path === path);

/**
 * React Router's BrowserRouter with one addition: one public page dissolves
 * into the next, which opens at its top. Everything a guest sees is public,
 * members have the site's pages; the app's own pages, logging in and logging
 * out change as they always did.
 */
export function AppRouter({ basename, children }: { basename: string; children: ReactNode }) {
  const [history] = useState(() => createBrowserHistory({ v5Compat: true }));
  const [shown, show] = useState(() => ({ action: history.action, location: history.location }));
  const qc = useQueryClient();
  const me = useMe();
  /** Whether the page on screen was drawn for a guest (who may be signed in a moment later). */
  const forGuest = useRef(false);
  useEffect(() => {
    forGuest.current = me.data === null;
  }, [me.data]);

  useLayoutEffect(() => {
    let path = history.location.pathname;
    // A browser that let someone swipe back has already moved the page itself.
    let swiped = false;
    const arrived = (e: PopStateEvent) => {
      swiped = e.hasUAVisualTransition;
    };
    window.addEventListener('popstate', arrived, true);
    const stop = history.listen(({ action, location }) => {
      const from = path;
      path = location.pathname;
      // A newer version is there: the page asked for comes from it.
      const lastSaved = Math.max(0, ...qc.getMutationCache().getAll().map((m) => m.state.submittedAt));
      if (renewed(from, path, action, lastSaved)) return;
      const guest = forGuest.current && qc.getQueryData(['me']) === null;
      const site = isSitePage(from) && (path === '/' || isSitePage(path));
      // Always to where the address is by then, should another change come in between.
      const update = () => show({ action: history.action, location: history.location });
      if (from !== path && (guest || site) && !(action === 'POP' && swiped)) dissolve(update);
      else startTransition(update);
    });
    return () => {
      stop();
      window.removeEventListener('popstate', arrived, true);
    };
  }, [history, qc]);

  // A public page opens at its top; Back keeps the place (the app's shell does the same for its own pages).
  const { pathname } = shown.location;
  const arrivedBy = useRef(shown.action);
  arrivedBy.current = shown.action;
  useLayoutEffect(() => {
    if (arrivedBy.current !== 'POP' && (forGuest.current || isSitePage(pathname))) window.scrollTo(0, 0);
  }, [pathname]);

  return (
    <Router basename={basename} location={shown.location} navigationType={shown.action} navigator={history}>
      {children}
    </Router>
  );
}
