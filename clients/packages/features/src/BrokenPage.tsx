import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { Component, type ReactNode } from 'react';
import { reportError } from './errorReports';

const RELOADED = 'reloaded-for-a-new-build';
/** After a publish, a page opened before it asks for files that are gone: the new page has the new ones. */
const isOldBuild = (error: unknown) => /dynamically imported module|Importing a module script failed|error loading dynamically/i.test(String(error));

type State = { state: 'fine' | 'reloading' | 'broken' };

/** Once a minute at most: when the new page breaks as well, it is something else. */
const reloads = (error: unknown): boolean => {
  if (!isOldBuild(error)) return false;
  try {
    return Date.now() - Number(window.sessionStorage.getItem(RELOADED) ?? 0) > 60_000;
  } catch {
    // Nothing can be remembered here: the page's own button reloads.
    return false;
  }
};

/** Around everything: a page that breaks says so and offers a way out, instead of going blank. */
export class BrokenPage extends Component<{ children: ReactNode }, State> {
  state: State = { state: 'fine' };

  // While it reloads by itself there is nothing to read or to tap: the words and the button
  // flashed up after a login (2026-12-30).
  static getDerivedStateFromError(error: unknown): State {
    return { state: reloads(error) ? 'reloading' : 'broken' };
  }

  componentDidCatch(error: unknown) {
    if (!reloads(error)) return reportError(error);
    window.sessionStorage.setItem(RELOADED, String(Date.now()));
    window.location.reload();
  }

  render() {
    const { state } = this.state;
    if (state === 'fine') return this.props.children;
    if (state === 'reloading') return <div className="bg-backdrop min-h-dvh" />;

    return (
      <main role="alert" className="bg-backdrop flex min-h-dvh flex-col items-center justify-center gap-6 p-5 text-center">
        <div className="max-w-md">
          <h1 className="font-display text-4xl ch-head leading-tight tracking-tight text-fg">{t('broken.title')}</h1>
          <p className="mt-3 text-base text-fg-muted">{t('broken.body')}</p>
        </div>
        <Button size="lg" arrow={false} onClick={() => window.location.reload()}>{t('broken.again')}</Button>
      </main>
    );
  }
}
