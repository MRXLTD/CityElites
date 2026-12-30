import type { ReactNode } from 'react';
import { AuthHeading } from './AuthPage';

/**
 * The one look of every page that stands alone (user decision 2026-12-30, picture 7C): plain black, or
 * white in light mode, no logo, no photo and no icons; everything at the bottom left, as the login's words stand.
 */
export function DoorPage({ title, body, children }: { /** None when what stands inside brings its own. */ title?: string; body?: ReactNode; children?: ReactNode }) {
  return (
    <main className="flex min-h-dvh flex-col justify-end bg-bg px-6 text-fg pt-safe pb-safe md:px-12 lg:px-20">
      <div className="ch-step-in flex w-full max-w-md flex-col gap-8 py-12 lg:py-20">
        {title ? <AuthHeading title={title}>{body}</AuthHeading> : null}
        {children}
      </div>
    </main>
  );
}
