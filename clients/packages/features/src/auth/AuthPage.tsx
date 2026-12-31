import { wordmarkParts } from '@collabhub/i18n';
import { Film, Wordmark, cx } from '@collabhub/ui';
import type { ReactNode } from 'react';
import { Link } from 'react-router';
import { FILM } from './FilmPage';

/**
 * The one frame for every signed-out screen (log in, password forgot/reset,
 * join, request received, welcome): the plain backdrop (black and two glows), the wordmark
 * top left, and a single centred column with no box around it. Short screens
 * sit in the middle of the page; long ones (join) start at the top. The pages between
 * the login and the app (suspended, welcome back) have no logo (user decision 2026-12-25).
 * `film`: the login and the forgotten password stand on the login's film, at the left on wide
 * screens and at the foot on phones, dark for everybody (user decision 2026-12-31).
 */
export function AuthPage({ children, long = false, logo = true, corner, film = false }: { children: ReactNode; long?: boolean; film?: boolean; logo?: boolean; /** In the logo's place at the top left. */ corner?: ReactNode }) {
  if (film) {
    return (
      <main className="on-dark ch-film-top relative isolate flex min-h-dvh flex-col overflow-hidden px-6 pt-safe pb-safe md:px-12 lg:px-20">
        <Film {...FILM} />
        <div className="flex h-16 items-center lg:h-20">
          <Link to="/" className="outline-focus focus-visible:outline-2">
            <Wordmark {...wordmarkParts()} />
          </Link>
        </div>
        <div className="flex flex-1 items-end py-10 lg:items-center">
          <div className="ch-film-words w-full max-w-md">{children}</div>
        </div>
      </main>
    );
  }
  return (
    <main className="bg-auth flex min-h-dvh flex-col pt-safe pb-safe">
      {logo ? (
        <div className="flex h-16 items-center px-5 md:px-8 lg:h-20 lg:px-10">
          <Link to="/" className="outline-focus focus-visible:outline-2">
            <Wordmark {...wordmarkParts()} />
          </Link>
        </div>
      ) : corner !== undefined ? <div className="flex h-16 items-center px-5 md:px-8 lg:h-20 lg:px-10">{corner}</div> : null}
      <div className={cx('flex flex-1 px-5 py-10 md:px-8 lg:px-10', long ? 'items-start' : 'items-center')}>
        <div className="mx-auto w-full max-w-md">{children}</div>
      </div>
    </main>
  );
}

/** The large title and lead line every signed-out screen opens with. */
export function AuthHeading({ title, children, small }: { title: string; children?: ReactNode; /** In a window over a page. */ small?: boolean }) {
  return (
    <div>
      {small ? <h2 className="pr-12 font-display text-3xl ch-head tracking-tight">{title}</h2> : <h1 className="font-display text-5xl ch-head leading-none tracking-tight lg:text-6xl">{title}</h1>}
      {children ? <p className={cx(small ? 'mt-2' : 'mt-4', 'text-base text-fg-muted')}>{children}</p> : null}
    </div>
  );
}
