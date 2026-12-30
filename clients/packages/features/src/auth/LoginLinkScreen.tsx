import { t } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { useEffect, useRef, useState } from 'react';
import { AuthHeading, AuthPage } from './AuthPage';
import { OpenChoice, canOpenApp } from './OpenScreen';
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
 * iPhone, it asks first whether to go on in the app or here.
 */
export function LoginLinkScreen({ token, app, onDone, onLogin }: { token: string; app: string | null; onDone: () => void; onLogin: () => void }) {
  const login = useLoginWithLink();
  // Sign in only once the page's own session check has answered: a check
  // still in flight would answer after the sign-in and put back the old
  // (signed-out) session cookie.
  const me = useMe();
  const started = useRef(false);
  const [toApp, setToApp] = useState(() => canOpenApp(app));

  useEffect(() => {
    if (toApp || started.current || me.isLoading) return;
    started.current = true;
    login.mutate({ token }, { onSuccess: onDone });
  }, [toApp, token, login, onDone, me.isLoading]);

  // The link signs in once: whoever takes the app leaves it to the app.
  if (toApp) return <OpenChoice url={`${app}://login/${encodeURIComponent(token)}`} onWeb={() => setToApp(false)} />;

  return (
    <AuthPage>
      <div className="flex flex-col gap-8">
        <AuthHeading title={t('auth.linkTitle')} />
        {login.error ? <Banner>{t('auth.linkFailed')}</Banner> : null}
        {login.error ? (
          <Button size="lg" onClick={onLogin}>
            {t('auth.backToLogin')}
          </Button>
        ) : null}
      </div>
    </AuthPage>
  );
}
