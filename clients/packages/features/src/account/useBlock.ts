import { useEffect, useRef, useState } from 'react';

const same = (a: unknown, b: unknown) => JSON.stringify(a) === JSON.stringify(b);

/**
 * A block of fields with one Save (user decision 2026-12-30): what is typed
 * stays here until it is saved. An answer that comes meanwhile fills in only
 * what nobody has touched.
 */
export function useBlock<T extends object>(saved: T, save: (value: T) => Promise<unknown>) {
  const [draft, setDraft] = useState(saved);
  const [state, setState] = useState<'idle' | 'saving' | 'saved'>('idle');
  const [error, setError] = useState<unknown>(null);
  const before = useRef(saved);
  const sent = useRef<T | null>(null);
  const [round, setRound] = useState(0);
  const key = JSON.stringify(saved);

  useEffect(() => {
    const now = JSON.parse(key) as T;
    const was = before.current;
    const gone = sent.current;
    before.current = now;
    setDraft((d) => {
      if (Array.isArray(now)) return same(d, was) || same(d, gone) ? now : d;
      const next = { ...d };
      for (const k of Object.keys(now) as (keyof T)[]) if (same(d[k], was[k]) || (gone && same(d[k], gone[k]))) next[k] = now[k];
      return next;
    });
  }, [key, round]);

  const dirty = !same(draft, saved);
  return {
    draft,
    set: (part: Partial<T>) => { setState((s) => (s === 'saved' ? 'idle' : s)); setDraft((d) => ({ ...d, ...part })); },
    replace: (value: T) => { setState((s) => (s === 'saved' ? 'idle' : s)); setDraft(value); },
    dirty,
    state,
    error,
    submit: () => {
      if (!dirty || state === 'saving') return;
      setState('saving');
      setError(null);
      sent.current = draft;
      void save(draft).then(
        () => { setState('saved'); setRound((n) => n + 1); },
        (e: unknown) => { sent.current = null; setError(e); setState('idle'); },
      );
    },
  };
}
