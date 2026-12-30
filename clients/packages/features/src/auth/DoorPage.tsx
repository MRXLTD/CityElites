import type { ReactNode } from 'react';
import { AuthHeading } from './AuthPage';

/**
 * The one look of every page that stands alone (user decision 2026-12-30, picture 7C): black,
 * no logo and no photo; everything in the middle of the screen, its words on the left.
 */
export function DoorPage({ title, body, children }: { /** None when what stands inside brings its own. */ title?: string; body?: ReactNode; children?: ReactNode }) {
  return (
    <main className="on-dark flex min-h-dvh items-center justify-center bg-stage px-6 py-12 pt-safe pb-safe">
      <div className="ch-step-in flex w-full max-w-md flex-col gap-8">
        {title ? <AuthHeading title={title}>{body}</AuthHeading> : null}
        {children}
      </div>
    </main>
  );
}
