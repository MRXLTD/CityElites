import { createContext, useCallback, useContext, useMemo, useRef, useState, type ReactNode } from 'react';
import { cx } from '../cx';
import { Icon } from './Icon';

/** `waiting`: sent, the other side has to answer. */
type Tone = 'success' | 'error' | 'info' | 'waiting';
interface Item {
  id: number;
  tone: Tone;
  text: string;
}
interface ToastApi {
  show: (text: string, tone?: Tone) => void;
}

const ToastContext = createContext<ToastApi | null>(null);

/** Top-positioned banners (the app's one feedback pattern), auto-dismissed. */
export function ToastProvider({ children }: { children: ReactNode }) {
  const [items, setItems] = useState<Item[]>([]);
  const seq = useRef(0);
  const show = useCallback((text: string, tone: Tone = 'success') => {
    const id = ++seq.current;
    setItems((xs) => [...xs.slice(-2), { id, tone, text }]);
    window.setTimeout(() => setItems((xs) => xs.filter((x) => x.id !== id)), 3600);
  }, []);
  const api = useMemo(() => ({ show }), [show]);

  return (
    <ToastContext.Provider value={api}>
      {children}
      <div aria-live="polite" className="pointer-events-none fixed inset-x-0 top-0 z-60 flex flex-col items-center gap-2 px-3 pt-safe">
        <div className="h-2" />
        {items.map((t) => (
          <div
            key={t.id}
            role={t.tone === 'error' ? 'alert' : 'status'}
            className="ch-toast glass pointer-events-auto flex w-full max-w-md items-center gap-3 rounded-lg px-4 py-3 text-sm text-fg shadow-lg ring-1 ring-border"
          >
            <span
              className={cx(
                'flex size-7 shrink-0 items-center justify-center rounded-round',
                t.tone === 'error' ? 'ch-tint text-negative' : t.tone === 'info' ? 'bg-surface-raised text-fg' : t.tone === 'waiting' ? 'ch-tint text-warning' : 'ch-elite-bubble',
              )}
            >
              <Icon name={t.tone === 'error' ? 'close' : t.tone === 'info' ? 'bell' : t.tone === 'waiting' ? 'time' : 'check'} size="sm" />
            </span>
            <span className="min-w-0 flex-1">{t.text}</span>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast(): ToastApi {
  return useContext(ToastContext) ?? { show: () => undefined };
}
