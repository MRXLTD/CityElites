import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { DoorPage } from './DoorPage';
import { isAppleMobile } from './LoginLinkScreen';

/** May the app be opened from here: an iPhone, and a scheme the email named. */
export const canOpenApp = (app: string | null): app is string => Boolean(app && /^[a-z][a-z0-9.+-]*$/i.test(app) && isAppleMobile());

/** Where a link of an email leads to: the app, or on with the website (user decision 2026-12-30). */
export function OpenChoice({ url, busy, onWeb }: { /** The very screen, in the app. */ url: string; busy?: boolean; onWeb: () => void }) {
  return (
    <DoorPage title={t('open.title')} body={t('open.body')}>
      <div className="flex flex-col gap-3">
        <Button size="lg" arrow={false} onClick={() => { window.location.href = url; }}>{t('open.app')}</Button>
        <Button size="lg" variant="secondary" arrow={false} disabled={busy} onClick={onWeb}>{t('open.web')}</Button>
      </div>
    </DoorPage>
  );
}

/** /open?to=/bookings/CXXXX&app=scheme: on an iPhone it asks, everywhere else it goes straight on. */
export function OpenScreen({ to, app, onWeb }: { to: string; app: string | null; onWeb: () => void }) {
  const [asks] = useState(() => canOpenApp(app));
  useEffect(() => {
    if (!asks) onWeb();
  }, [asks, onWeb]);
  return asks ? <OpenChoice url={`${app}://open${to}`} onWeb={onWeb} /> : null;
}

const FROM_APP = 'from-app';

/** The app sent them to one of our pages: remembered for this window, also while they pay. */
export function keepApp(app: string) {
  if (canOpenApp(app)) sessionStorage.setItem(FROM_APP, app);
}

const IN_DRAWER = 'in-drawer';

/** The page stands in a drawer over the iPhone app, which has the X: no menu and no way back here (user decision 2026-12-31). Remembered for this window, also while they pay. */
export const keepDrawer = () => sessionStorage.setItem(IN_DRAWER, '1');
export const inDrawer = () => sessionStorage.getItem(IN_DRAWER) !== null;

/** The way back to the page of the app they came from. */
export function cameFromApp(): (() => void) | undefined {
  const app = sessionStorage.getItem(FROM_APP);
  return canOpenApp(app) ? () => { window.location.href = `${app}://open/settings/plan`; } : undefined;
}
