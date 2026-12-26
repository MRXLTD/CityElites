import type { ApiError, components } from '@collabhub/api';
import type { QueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';

export type Me = components['schemas']['UserResource'];

/**
 * Which of their brands this window shows (user decision 2026-12-25: one login,
 * several brands). Its code goes along with every request, so that two windows
 * never mix their brands; the tab remembers it over a reload.
 */
const KEY = 'brand';
const stored = (): string | null => {
  try {
    return sessionStorage.getItem(KEY);
  } catch {
    return null;
  }
};
let shown = stored();

export const shownBrand = () => shown;

function show(code: string | null) {
  shown = code;
  try {
    if (code) sessionStorage.setItem(KEY, code);
    else sessionStorage.removeItem(KEY);
  } catch {
    // A browser without storage only loses it on a reload: the server then shows the brand used last.
  }
}

/**
 * Everything that learns who is signed in passes it on here. What was loaded
 * for another brand goes before the pages ask again.
 */
export function signedIn(qc: QueryClient, user: Me | null): Me | null {
  const next = user?.brands.find((b) => b.current)?.code ?? null;
  const changed = next !== shown;
  show(next);
  if (changed) forget(qc);
  return user;
}

/** Everything but who is signed in. */
export function forget(qc: QueryClient) {
  qc.removeQueries({ predicate: (q) => q.queryKey[0] !== 'me' });
}

const listeners = new Set<(error: ApiError) => void>();

/** The API refused because of the brand shown (see `onOtherBrand`). */
export const refused = (error: ApiError) => listeners.forEach((l) => l(error));

export function useRefused(listener: (error: ApiError) => void) {
  useEffect(() => {
    listeners.add(listener);
    return () => {
      listeners.delete(listener);
    };
  }, [listener]);
}
