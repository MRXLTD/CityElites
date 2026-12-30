import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { accents, defaultAccent, defaultTheme, rawtracks, rawtracksLight, themes, type Accent, type Theme } from '@collabhub/tokens';
import { dissolve } from '../dissolve';

export type AppearanceMode = 'auto' | 'light' | 'dark';

/** A member's look: saved on their account, never in the browser. */
export interface Appearance {
  mode: AppearanceMode;
  accent: string;
}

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
  /** The signed-in account's appearance; null (signed out) restores the default look. */
  setAppearance: (next: Appearance | null) => void;
}

const ThemeContext = createContext<ThemeContextValue | null>(null);
const MODES: readonly AppearanceMode[] = ['auto', 'light', 'dark'];
const defaultAppearance: Appearance = { mode: 'dark', accent: defaultAccent.name };

/** Unknown values fall back to the default look. */
function normalise(next: Partial<Appearance> | null | undefined): Appearance {
  const mode = MODES.find((m) => m === next?.mode) ?? defaultAppearance.mode;
  const accent = accents.find((a) => a.name === next?.accent)?.name ?? defaultAppearance.accent;
  return { mode, accent };
}

/**
 * The page tells us who is looking: the server writes the signed-in member's
 * appearance into <meta name="appearance"> (SpaController), so their first
 * paint is already theirs; a guest's page has none and gets the default.
 */
function fromPage(): Appearance {
  try {
    const meta = document.querySelector('meta[name="appearance"]');
    return normalise({ mode: meta?.getAttribute('data-mode') as AppearanceMode | undefined, accent: meta?.getAttribute('data-accent') ?? undefined });
  } catch {
    return defaultAppearance;
  }
}

function pinnedFromUrl(): string | null {
  try {
    const name = new URLSearchParams(window.location.search).get('theme');
    return name && themes.some((t) => t.name === name) ? name : null;
  } catch {
    return null;
  }
}

/** Builds before 2026-12-18 kept the last member's look in the browser, where a guest would inherit it. */
function forgetStoredAppearance() {
  try {
    for (const key of Object.keys(window.localStorage)) {
      if (key.startsWith('collabhub.appearance')) window.localStorage.removeItem(key);
    }
  } catch {
    /* storage can be blocked */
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
  const [appearance, setAppearanceState] = useState<Appearance>(fromPage);
  const [pinned, setPinned] = useState<string | null>(pinnedFromUrl);
  const [systemDark, setSystemDark] = useState(prefersDark);

  useEffect(forgetStoredAppearance, []);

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

  const { mode } = appearance;
  const theme =
    (pinned ? themes.find((t) => t.name === pinned) : undefined) ??
    (mode === 'light' || (mode === 'auto' && !systemDark) ? rawtracksLight : mode === 'auto' || mode === 'dark' ? rawtracks : defaultTheme);
  const accent = accents.find((a) => a.name === appearance.accent) ?? defaultAccent;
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

  // Updates are functional: the account's mode and accent arrive together.
  const setAppearance = useCallback((next: Appearance | null) => setAppearanceState(normalise(next)), []);
  const setMode = useCallback((m: AppearanceMode) => {
    dissolve(() => {
      setPinned(null);
      setAppearanceState((a) => normalise({ ...a, mode: m }));
    });
  }, []);
  // Chosen by the member, the page fades from the one colour into the other (user decision 2026-12-30).
  const setAccent = useCallback((name: string) => dissolve(() => setAppearanceState((a) => normalise({ ...a, accent: name }))), []);

  const value = useMemo<ThemeContextValue>(
    () => ({ theme, themes, setTheme: setPinned, mode, setMode, accent, accents, setAccent, setAppearance }),
    [theme, mode, setMode, accent, setAccent, setAppearance],
  );
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeContextValue {
  const ctx = useContext(ThemeContext);
  if (!ctx) throw new Error('useTheme must be used inside <ThemeProvider>');
  return ctx;
}
