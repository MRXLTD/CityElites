import type { ReactNode } from 'react';
import { AuthHeading } from './AuthPage';

/**
 * The one look of every page that stands alone (user decision 2026-12-30, picture 7C): plain black, or
 * white in light mode, no logo, no photo and no icons; one column in the middle of the page, as on the login
 * (on the iPhone the same pages stand at the bottom left).
 */
export function DoorPage({ title, body, children }: { /** None when what stands inside brings its own. */ title?: string; body?: ReactNode; children?: ReactNode }) {
  return (
    <main className="ch-door flex min-h-dvh flex-col justify-center bg-bg px-5 text-fg pt-safe pb-safe md:px-8 lg:px-10">
      <div className="ch-step-in mx-auto flex w-full max-w-md flex-col gap-8 py-10">
        {title ? <AuthHeading title={title}>{body}</AuthHeading> : null}
        {children}
      </div>
    </main>
  );
}
