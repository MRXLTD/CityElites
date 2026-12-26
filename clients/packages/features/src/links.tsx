import { createContext, useContext, type ReactNode } from 'react';

type Go = (path: string) => void;

/** Outside the app (a test, the gallery) a plain page change. */
const GoContext = createContext<Go>((path) => window.location.assign(path));

/** Lets a small part deep in a page lead to another page of the app, without handing a callback through all of them. */
export function LinksProvider({ go, children }: { go: Go; children: ReactNode }) {
  return <GoContext.Provider value={go}>{children}</GoContext.Provider>;
}

export const useGo = (): Go => useContext(GoContext);
