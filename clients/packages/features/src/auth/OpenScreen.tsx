import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { DoorPage } from './DoorPage';
import { isAppleMobile } from './LoginLinkScreen';
import { useLoginWithLink, useMe } from '../session';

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

/**
 * /open?to=/bookings/CXXXX&app=scheme&login=token: on an iPhone it asks, everywhere else it goes
 * straight on. The button of an email logs whoever tapped it in (user decision 2026-12-31), only once
 * the page runs, so that mail scanners don't spend it; a login that is spent leads to the page all the
 * same, which then asks them to log in. Whoever is logged in stays who they are.
 */
export function OpenScreen({ to, app, login, onWeb }: { to: string; app: string | null; login: string | null; onWeb: () => void }) {
  const [asks, setAsks] = useState(() => canOpenApp(app));
  const me = useMe();
  const enter = useLoginWithLink();
  const { mutate } = enter;
  const started = useRef(false);
  useEffect(() => {
    // A session check still on its way would put back the signed-out cookie.
    if (asks || started.current || (login !== null && me.isLoading)) return;
    started.current = true;
    if (login === null || me.data) onWeb();
    else mutate({ token: login }, { onSettled: onWeb });
  }, [asks, login, me.isLoading, me.data, mutate, onWeb]);
  if (asks) return <OpenChoice url={`${app}://open${to}${login === null ? '' : `${to.includes('?') ? '&' : '?'}login=${encodeURIComponent(login)}`}`} onWeb={() => setAsks(false)} />;
  return login === null ? null : <DoorPage title={t('auth.linkTitle')} />;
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
