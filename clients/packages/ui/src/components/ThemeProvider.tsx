import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { accents, defaultAccent, defaultTheme, rawtracks, rawtracksLight, themes, type Accent, type Theme } from '@collabhub/tokens';

export type AppearanceMode = 'auto' | 'light' | 'dark';

interface ThemeContextValue {
  theme: Theme;
  themes: readonly Theme[];
  /** Pin one theme by name (gallery, ?theme=). Clears the appearance mode. */
  setTheme: (name: string) => void;
  mode: AppearanceMode;
  setMode: (mode: AppearanceMode) => void;
  accent: Accent;
  accents: readonly Accent[];
  setAccent: (name: string) => void;
}

const ThemeContext = createContext<ThemeContextValue | null>(null);
// Bumped when the default changes, so an older saved choice does not hide it.
const STORAGE_KEY = 'collabhub.appearance.v3';

interface Saved {
  mode: AppearanceMode;
  accent: string;
  pinned: string | null;
}

function load(): Saved {
  const fallback: Saved = { mode: 'dark', accent: defaultAccent.name, pinned: null };
  try {
    const fromUrl = new URLSearchParams(window.location.search).get('theme');
    const saved = JSON.parse(window.localStorage.getItem(STORAGE_KEY) ?? 'null') as Partial<Saved> | null;
    const base = { ...fallback, ...(saved ?? {}) };
    if (fromUrl && themes.some((t) => t.name === fromUrl)) return { ...base, pinned: fromUrl };
    return base;
  } catch {
    return fallback;
  }
}

function prefersDark(): boolean {
  try {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
  } catch {
    return true;
  }
}

/**
 * Applies the theme (data-theme on <html>) and the accent swatch (CSS
 * variable overrides). Mode "auto" follows the device. Themes and swatches
 * themselves live in @collabhub/tokens.
 */
export function ThemeProvider({ children }: { children: ReactNode }) {
  const [saved, setSaved] = useState<Saved>(load);
  const [systemDark, setSystemDark] = useState(prefersDark);

  useEffect(() => {
    let mq: MediaQueryList | null = null;
    try {
      mq = window.matchMedia('(prefers-color-scheme: dark)');
    } catch {
      return;
    }
    const on = (e: MediaQueryListEvent) => setSystemDark(e.matches);
    mq.addEventListener('change', on);
    return () => mq?.removeEventListener('change', on);
  }, []);

  const theme =
    (saved.pinned ? themes.find((t) => t.name === saved.pinned) : undefined) ??
    (saved.mode === 'light' || (saved.mode === 'auto' && !systemDark) ? rawtracksLight : saved.mode === 'auto' || saved.mode === 'dark' ? rawtracks : defaultTheme);
  const accent = accents.find((a) => a.name === saved.accent) ?? defaultAccent;
  // Accent swatches recolour the Rawtracks themes only; pinned design themes keep their own.
  const recolour = theme === rawtracks || theme === rawtracksLight;

  useEffect(() => {
    const root = document.documentElement;
    root.dataset.theme = theme.name;
    root.dataset.scheme = theme.colorScheme;
    const v = theme.colorScheme === 'dark' ? accent.dark : accent.light;
    const set: [string, string][] = recolour
      ? [
          ['--ch-color-action', v.fill],
          ['--ch-color-action-fg', v.onFill],
          ['--ch-color-accent', v.text],
          ['--ch-color-focus', v.text],
          ['--ch-color-accent-soft', v.soft],
          ['--ch-gradient-action', `linear-gradient(${v.fill},${v.fill})`],
        ]
      : [];
    const keys = ['--ch-color-action', '--ch-color-action-fg', '--ch-color-accent', '--ch-color-focus', '--ch-color-accent-soft', '--ch-gradient-action'];
    for (const k of keys) root.style.removeProperty(k);
    for (const [k, val] of set) root.style.setProperty(k, val);
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', theme.color.bg);
    document.querySelector('meta[name="color-scheme"]')?.setAttribute('content', theme.colorScheme);
  }, [theme, accent, recolour]);

  const persist = useCallback((next: Saved) => {
    setSaved(next);
    try {
      window.localStorage.setItem(STORAGE_KEY, JSON.stringify({ mode: next.mode, accent: next.accent, pinned: null }));
    } catch {
      /* storage can be blocked */
    }
  }, []);

  const value = useMemo<ThemeContextValue>(
    () => ({
      theme,
      themes,
      setTheme: (name) => setSaved((s) => ({ ...s, pinned: name })),
      mode: saved.mode,
      setMode: (mode) => persist({ ...saved, mode, pinned: null }),
      accent,
      accents,
      setAccent: (name) => persist({ ...saved, accent: name }),
    }),
    [theme, saved, accent, persist],
  );
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeContextValue {
  const ctx = useContext(ThemeContext);
  if (!ctx) throw new Error('useTheme must be used inside <ThemeProvider>');
  return ctx;
}
