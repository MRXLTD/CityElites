import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react';
import { defaultTheme, themes, type Theme } from '@collabhub/tokens';

interface ThemeContextValue {
  theme: Theme;
  themes: readonly Theme[];
  setTheme: (name: string) => void;
}

const ThemeContext = createContext<ThemeContextValue | null>(null);
const STORAGE_KEY = 'collabhub.theme';

function initialName(): string {
  try {
    const fromUrl = new URLSearchParams(window.location.search).get('theme');
    if (fromUrl && themes.some((t) => t.name === fromUrl)) return fromUrl;
    const saved = window.localStorage.getItem(STORAGE_KEY);
    if (saved && themes.some((t) => t.name === saved)) return saved;
  } catch {
    /* storage can be blocked; fall back to the default */
  }
  return defaultTheme.name;
}

/** Applies a theme by setting `data-theme` on the root element. Themes themselves live in @collabhub/tokens. */
export function ThemeProvider({ children }: { children: ReactNode }) {
  const [name, setName] = useState(initialName);
  const theme = themes.find((t) => t.name === name) ?? defaultTheme;

  useEffect(() => {
    document.documentElement.dataset.theme = theme.name;
  }, [theme.name]);

  const setTheme = useCallback((next: string) => {
    setName(next);
    try {
      window.localStorage.setItem(STORAGE_KEY, next);
    } catch {
      /* ignore */
    }
  }, []);

  const value = useMemo(() => ({ theme, themes, setTheme }), [theme, setTheme]);
  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>;
}

export function useTheme(): ThemeContextValue {
  const ctx = useContext(ThemeContext);
  if (!ctx) throw new Error('useTheme must be used inside <ThemeProvider>');
  return ctx;
}
