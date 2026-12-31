import { words } from '@collabhub/i18n';

/**
 * A new version was published while this page was open (user decision
 * 2026-12-30: pages update by themselves). Every answer of the server names the
 * build and the texts it has now; ours are those this page began with. The
 * next page a member goes to is then loaded anew instead of drawn by the old
 * files: never in the middle of a page, where something may be half written.
 */
const RENEWED = 'renewed-for-build';
/** A page that opens right after something was saved still has to say so. */
const JUST_SAVED = 4000;

const nameOf = (src: string | null | undefined) => src?.split('/').pop() ?? null;
let script: string | null | undefined;
/** `index-abc.js~en.4`: the script, the language and how often its texts were published (Admin → Texts). */
export const ownBuild = (script: string | null) => (script === null ? null : `${script}~${words().language}.${words().version}`);
const ours = () => ownBuild((script ??= nameOf(document.querySelector<HTMLScriptElement>('script[type="module"][src*="/assets/index-"]')?.src)));

let published: string | null = null;
export const heardBuild = (build: string): void => {
  published = build;
};

/** A drawer over the list is still the same page. */
const page = (path: string) => path.replace(/^\/discover\/[^/]+$/, '/discover');

export function shouldRenew(s: { ours: string | null; published: string | null; triedFor: string | null; from: string; to: string; action: string; lastSaved: number; now: number }): boolean {
  return s.ours !== null && s.published !== null && s.published !== s.ours && s.triedFor !== s.published
    && s.action === 'PUSH' && page(s.from) !== page(s.to) && s.now - s.lastSaved > JUST_SAVED;
}

/** Asked at every page change, with the new address already in the bar. True: the page is being loaded anew, draw nothing. */
export function renewed(from: string, to: string, action: string, lastSaved: number): boolean {
  try {
    if (!shouldRenew({ ours: ours() ?? null, published, triedFor: window.sessionStorage.getItem(RENEWED), from, to, action, lastSaved, now: Date.now() })) return false;
    // Once for each build: should the old page come back all the same, it stays.
    window.sessionStorage.setItem(RENEWED, published ?? '');
  } catch {
    return false;
  }
  window.location.reload();
  return true;
}
