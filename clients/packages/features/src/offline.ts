import { onlineManager, useQueryClient, type Query, type QueryClient } from '@tanstack/react-query';
import { useEffect, useState, useSyncExternalStore } from 'react';
import type { Me } from './brand';

/**
 * The app without internet (user decision 2026-12-25): what was loaded last
 * can still be read, and My Card always opens. Three parts:
 *   - every answer is kept in this browser (IndexedDB), for this member alone
 *     and for two weeks; Log out takes everything away;
 *   - the page itself and its files are put away for the service worker
 *     (public/push-sw.js), which hands them out when the server is silent;
 *   - while the server does not answer, pages show what is kept and ask
 *     nothing. We knock from time to time; when it answers, they load anew.
 */

const DAYS = 14;
const DAY = 86_400_000;
const MOST = 400;

/** Not worth keeping, or nobody's business on a phone that is lying around. */
const NOT_KEPT = ['sign-ins', 'join', 'plans', 'page', 'me'];
const SEARCHES = ['location-search', 'city-search', 'suggestions'];

export interface Kept {
  id: string;
  key: readonly unknown[];
  data: unknown;
  at: number;
  /** The brand it was loaded for; null for a creator. */
  brand: string | null;
}

interface Owner {
  me: Me;
  build: string;
  at: number;
}

// ---------------------------------------------------------------- the drawer

let opened: Promise<IDBDatabase> | null = null;

function drawer(): Promise<IDBDatabase> {
  opened ??= new Promise<IDBDatabase>((resolve, reject) => {
    const ask = indexedDB.open('offline', 1);
    ask.onupgradeneeded = () => {
      ask.result.createObjectStore('answers', { keyPath: 'id' });
      ask.result.createObjectStore('owner');
    };
    ask.onsuccess = () => resolve(ask.result);
    ask.onerror = () => reject(ask.error ?? new Error('offline'));
  });
  return opened;
}

async function inDrawer<T>(store: 'answers' | 'owner', mode: IDBTransactionMode, work: (s: IDBObjectStore) => IDBRequest<T>): Promise<T> {
  const db = await drawer();
  return new Promise<T>((resolve, reject) => {
    const ask = work(db.transaction(store, mode).objectStore(store));
    ask.onsuccess = () => resolve(ask.result);
    ask.onerror = () => reject(ask.error ?? new Error('offline'));
  });
}

/** A browser without storage (a private window) simply has nothing without internet. */
const quietly = (work: Promise<unknown>): void => void work.catch(() => undefined);

const hasDrawers = () => typeof indexedDB !== 'undefined';

// ---------------------------------------------------------------- answers

export const isKept = (key: readonly unknown[]): boolean => !NOT_KEPT.includes(String(key[0])) && !key.some((part) => typeof part === 'string' && SEARCHES.includes(part));

let owner: string | null = null;

/** The build this page comes from: answers kept by another one may have another shape. */
let build = '';
/** Where its files lie: /app/ on the live site. */
let base = '/app/';
export const setBuild = (version: string, files: string): void => {
  build = version;
  base = files;
};

/** Puts every answer away as it arrives. */
function watch(qc: QueryClient, brand: () => string | null): () => void {
  const waiting = new Map<string, Query>();
  let timer = 0;
  const put = () => {
    timer = 0;
    for (const [id, query] of waiting) {
      if (query.state.data !== undefined) quietly(inDrawer('answers', 'readwrite', (s) => s.put({ id: `${brand() ?? ''}${id}`, key: query.queryKey, data: query.state.data, at: query.state.dataUpdatedAt, brand: brand() } satisfies Kept)));
    }
    waiting.clear();
  };
  const stop = qc.getQueryCache().subscribe((event) => {
    if (event.type !== 'updated' || event.action.type !== 'success' || !isKept(event.query.queryKey)) return;
    waiting.set(event.query.queryHash, event.query);
    // A chat asks every few seconds: one write for all that came in between.
    timer ||= window.setTimeout(put, 1500);
  });
  // Leaving or closing the page: what is still waiting is put away now.
  window.addEventListener('pagehide', put);
  return () => {
    stop();
    window.removeEventListener('pagehide', put);
    window.clearTimeout(timer);
  };
}

/** The member who used this browser last, and their answers back in place. */
export async function lastMember(qc: QueryClient): Promise<Me | null> {
  if (!hasDrawers()) return null;
  const last = await inDrawer<Owner | undefined>('owner', 'readonly', (s) => s.get('last')).catch(() => undefined);
  if (!last || last.build !== build || Date.now() - last.at > DAYS * DAY) return null;
  await putBack(qc, last.me.brands.find((b) => b.current)?.code ?? null);
  return last.me;
}

/** What is kept for them and not loaded on this page yet. */
async function putBack(qc: QueryClient, brand: string | null): Promise<void> {
  const rows = await inDrawer<Kept[]>('answers', 'readonly', (s) => s.getAll() as IDBRequest<Kept[]>).catch(() => []);
  for (const row of rows) {
    if (row.brand === brand && Date.now() - row.at < DAYS * DAY && qc.getQueryData(row.key) === undefined) qc.setQueryData(row.key, row.data, { updatedAt: row.at });
  }
}

/** What is too old, too much, or of an app that has changed since. */
async function tidy(): Promise<void> {
  const rows = (await inDrawer<Kept[]>('answers', 'readonly', (s) => s.getAll() as IDBRequest<Kept[]>)).sort((a, b) => b.at - a.at);
  for (const [i, row] of rows.entries()) {
    if (i >= MOST || Date.now() - row.at > DAYS * DAY) await inDrawer('answers', 'readwrite', (s) => s.delete(row.id));
  }
}

/** Nobody is signed in here any more: nothing of theirs stays. */
export async function takeAway(): Promise<void> {
  owner = null;
  if (hasDrawers()) {
    await inDrawer('answers', 'readwrite', (s) => s.clear()).catch(() => undefined);
    await inDrawer('owner', 'readwrite', (s) => s.clear()).catch(() => undefined);
  }
  if (typeof caches !== 'undefined') await Promise.all([caches.delete('shell'), caches.delete('photos')]).catch(() => undefined);
}

// ---------------------------------------------------------------- the page itself

/** The page, its files and the member's photo, for the service worker. One build at a time. */
async function putAwayPage(photo: string | null | undefined): Promise<void> {
  if (typeof caches === 'undefined' || !('serviceWorker' in navigator)) return;
  const files = await fetch(`${base}assets/offline.json`, { cache: 'no-store' });
  if (!files.ok) return;
  const wanted = ((await files.json()) as string[]).map((file) => `${base}${file}`);
  const shell = await caches.open('shell');
  const there = (await shell.keys()).map((r) => new URL(r.url).pathname);
  const missing = wanted.filter((file) => !there.includes(file));
  if (missing.length > 0 || !there.includes('/__shell')) {
    await shell.addAll(missing);
    const page = await fetch('/', { cache: 'no-store', credentials: 'include' });
    // Logged out meanwhile.
    if (!page.ok || page.redirected || owner === null) return void caches.delete('shell');
    await shell.put('/__shell', page);
    await Promise.all(there.filter((path) => path !== '/__shell' && !wanted.includes(path)).map((path) => shell.delete(path)));
  }
  await navigator.serviceWorker.register('/push-sw.js', { scope: '/' });
  // Their own photo, and those already on the screen: the worker only sees what comes after it.
  const seen = [photo, ...Array.from(document.images, (img) => img.currentSrc)].filter((src): src is string => !!src && !/\.(mp4|svg)$/.test(src) && new URL(src, location.href).origin === location.origin);
  const photos = await caches.open('photos');
  await Promise.all([...new Set(seen)].map(async (src) => (await photos.match(src)) ?? photos.add(src).catch(() => undefined)));
}

// ---------------------------------------------------------------- does the server answer?

let knocks = 0;
let timer = 0;
let knock: () => void = () => undefined;

/** Every request says whether it was answered. The first silence stops all others; from then on only we knock. */
export function reached(answered: boolean): void {
  if (answered) {
    knocks = 0;
    window.clearTimeout(timer);
    timer = 0;
    onlineManager.setOnline(true);
  } else {
    onlineManager.setOnline(false);
    if (!timer) {
      timer = window.setTimeout(() => {
        timer = 0;
        knock();
      }, Math.min(30_000, 1_500 * 2 ** knocks++));
    }
  }
}

export const useOnline = (): boolean =>
  useSyncExternalStore(
    (changed) => onlineManager.subscribe(changed),
    () => onlineManager.isOnline(),
    () => true,
  );

/** Whether a page on the screen waits for something that was never loaded here: its grey blocks still stand. */
export function useMissing(): boolean {
  const qc = useQueryClient();
  const online = useOnline();
  const [missing, setMissing] = useState(false);
  useEffect(() => {
    const cache = qc.getQueryCache();
    const look = () => setMissing(!onlineManager.isOnline() && cache.getAll().some((q) => q.isActive() && q.state.data === undefined && q.state.fetchStatus === 'paused') && document.querySelector('[data-skeleton]') !== null);
    look();
    // Never while something is being drawn: pages tell the cache about themselves then.
    const stop = cache.subscribe(() => queueMicrotask(look));
    const again = window.setInterval(look, 1000);
    return () => {
      stop();
      window.clearInterval(again);
    };
  }, [qc, online]);
  return !online && missing;
}

/** Keeps what the signed-in member loads, for later without internet; `ask` asks the server who this is. */
export function useKeepForOffline(me: Me | null | undefined, ask: () => void): void {
  const qc = useQueryClient();
  const online = useOnline();
  const brand = me?.brands.find((b) => b.current)?.code ?? null;

  // The internet went away while the app was open: earlier visits' answers help this one too.
  useEffect(() => {
    if (!online && me && owner === me.code && hasDrawers()) quietly(putBack(qc, brand));
  }, [online]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    knock = ask;
  }, [ask]);

  useEffect(() => {
    if (!me || !hasDrawers()) return;
    return watch(qc, () => brand);
  }, [qc, me?.code, brand]); // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (me === null) {
      quietly(takeAway());
    } else if (me && onlineManager.isOnline() && hasDrawers()) {
      // Somebody else on the same browser: nothing of the member before stays.
      const change = owner !== null && owner !== me.code ? takeAway() : Promise.resolve();
      owner = me.code;
      quietly(change.then(() => inDrawer('owner', 'readwrite', (s) => s.put({ me, build, at: Date.now() } satisfies Owner, 'last'))));
    }
  }, [me]);

  useEffect(() => {
    if (!me) return;
    // Once the first page stands.
    const later = window.setTimeout(() => quietly(putAwayPage(me.image_url).then(tidy)), 4000);
    return () => window.clearTimeout(later);
  }, [me?.code]); // eslint-disable-line react-hooks/exhaustive-deps
}

let leaving = false;

/** Our team has closed the club for a moment: the server's own page says so, and opens this one again by itself. */
export function closed(): void {
  // The way in for our team stays open.
  if (leaving || /^\/(login|password)(\/|$)/.test(window.location.pathname)) return;
  leaving = true;
  window.location.reload();
}
