import { useCallback, useEffect, useRef, useState } from 'react';

/** How long "Saved" stays, in milliseconds. */
const SHOWN = 2500;

/**
 * What saves by itself says so for a moment, right where it was changed (user
 * decision 2026-12-25); what went wrong stays until the next try.
 */
export function useSaved() {
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<unknown>(null);
  const timer = useRef<ReturnType<typeof setTimeout>>(undefined);
  useEffect(() => () => clearTimeout(timer.current), []);

  const run = useCallback(async (work: () => Promise<unknown>) => {
    clearTimeout(timer.current);
    setSaved(false);
    setError(null);
    try {
      await work();
      setSaved(true);
      timer.current = setTimeout(() => setSaved(false), SHOWN);
      return true;
    } catch (e) {
      setError(e);
      return false;
    }
  }, []);

  return { saved, error, run };
}
