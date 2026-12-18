import { t } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { AuthHeading, AuthPage } from './AuthPage';
import { useLoginWithLink, useMe } from '../session';

/** iPhones and iPads (iPadOS reports itself as a Mac with touch). */
export function isAppleMobile(): boolean {
  const ua = navigator.userAgent;
  return /iPhone|iPad|iPod/.test(ua) || (ua.includes('Macintosh') && navigator.maxTouchPoints > 1);
}

/**
 * The emailed sign-in link (/login/link/:token). It only signs in once the
 * page runs (a POST), so mail scanners that open links do not spend it. When
 * the app asked for the email (`app` = its URL scheme) and this is an
 * iPhone, the link hands the token to the app instead; the browser can still
 * log in itself.
 */
export function LoginLinkScreen({ token, app, onDone, onLogin }: { token: string; app: string | null; onDone: () => void; onLogin: () => void }) {
  const login = useLoginWithLink();
  // Sign in only once the page's own session check has answered: a check
  // still in flight would answer after the sign-in and put back the old
  // (signed-out) session cookie.
  const me = useMe();
  const started = useRef(false);
  const [toApp] = useState(() => Boolean(app && /^[a-z][a-z0-9.+-]*$/i.test(app) && isAppleMobile()));

  useEffect(() => {
    if (started.current || me.isLoading) return;
    started.current = true;
    if (toApp) {
      window.location.href = `${app}://login/${encodeURIComponent(token)}`;
    } else {
      login.mutate({ token }, { onSuccess: onDone });
    }
  }, [toApp, app, token, login, onDone, me.isLoading]);

  const web = () => login.mutate({ token }, { onSuccess: onDone });

  return (
    <AuthPage>
      <div className="flex flex-col gap-8">
        <AuthHeading title={t('auth.linkTitle')}>{toApp && !login.isPending && !login.error ? t('auth.linkOpening') : null}</AuthHeading>
        {login.error ? <Banner>{t('auth.linkFailed')}</Banner> : null}
        {toApp && !login.error ? (
          <Button variant="secondary" size="lg" arrow={false} disabled={login.isPending} onClick={web}>
            {t('auth.linkWeb')}
          </Button>
        ) : null}
        {login.error ? (
          <Button size="lg" onClick={onLogin}>
            {t('auth.backToLogin')}
          </Button>
        ) : null}
      </div>
    </AuthPage>
  );
}
