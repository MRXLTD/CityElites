import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { Component, type ReactNode } from 'react';
import { reportError } from './errorReports';

const RELOADED = 'reloaded-for-a-new-build';
/** After a publish, a page opened before it asks for files that are gone: the new page has the new ones. */
const isOldBuild = (error: unknown) => /dynamically imported module|Importing a module script failed|error loading dynamically/i.test(String(error));

/** Around everything: a page that breaks says so and offers a way out, instead of going blank. */
export class BrokenPage extends Component<{ children: ReactNode }, { broken: boolean }> {
  state = { broken: false };

  static getDerivedStateFromError() {
    return { broken: true };
  }

  componentDidCatch(error: unknown) {
    if (isOldBuild(error)) {
      try {
        const last = Number(window.sessionStorage.getItem(RELOADED) ?? 0);
        if (Date.now() - last > 60_000) {
          window.sessionStorage.setItem(RELOADED, String(Date.now()));
          window.location.reload();
          return;
        }
      } catch {
        // Nothing can be remembered here: the page's own button reloads.
      }
    }
    reportError(error);
  }

  render() {
    if (!this.state.broken) return this.props.children;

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
