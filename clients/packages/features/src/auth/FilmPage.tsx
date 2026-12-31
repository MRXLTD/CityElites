import { Film } from '@collabhub/ui';
import type { ReactNode } from 'react';

/** The login's film, the iPhone app's own (user decision 2026-12-30). */
export const FILM = { src: '/gfx/video/welcome.mp4', poster: '/gfx/video/welcome.webp' };

/** The film, full screen, the words at its foot: the welcome after an approval, and Under review before it (user decision 2026-12-31). */
export function FilmPage({ children }: { children: ReactNode }) {
  return (
    <main className="on-dark relative isolate flex min-h-dvh flex-col justify-end px-6 lg:justify-center pt-safe pb-safe md:px-12 lg:px-20">
      <Film {...FILM} />
      <div className="ch-step-in flex w-full max-w-xl flex-col gap-8 py-12 lg:py-20">{children}</div>
    </main>
  );
}
