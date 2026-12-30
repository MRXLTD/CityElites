import { useSyncExternalStore } from 'react';

/** As in `.ch-columns` (styles.css): room for two columns beside the menu. */
const WIDE = '(width >= 72rem)';
const query = () => (typeof window === 'undefined' ? undefined : window.matchMedia?.(WIDE));

/** Whether pages stand in columns, for what has another place there. */
export function useWide(): boolean {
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
