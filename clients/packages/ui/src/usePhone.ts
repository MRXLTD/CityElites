import { useSyncExternalStore } from 'react';

/** Below the tablet width: the bar at the foot of the screen is the menu. */
const PHONE = '(width < 48rem)';
const query = () => (typeof window === 'undefined' ? undefined : window.matchMedia?.(PHONE));

/** For what only behaves differently on a phone (a page that is in the menu everywhere else needs a Back there); looks belong in `md:` classes. */
export function usePhone(): boolean {
  return useSyncExternalStore(
    (told) => {
      const q = query();
      q?.addEventListener('change', told);
      return () => q?.removeEventListener('change', told);
    },
    () => query()?.matches ?? false,
    () => false,
  );
}
