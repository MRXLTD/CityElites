import { t } from '@collabhub/i18n';
import { Banner, Button, TextField } from '@collabhub/ui';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useActivateCard, useMe } from '../session';
import { AuthHeading, AuthPage } from './AuthPage';
import { isAppleMobile } from './LoginLinkScreen';

/** "1234 5678": the card number as the card prints it, while typing. */
const blocks = (value: string) => {
  const digits = value.replace(/\D/g, '').slice(0, 8);
  return digits.length > 4 ? `${digits.slice(0, 4)} ${digits.slice(4)}` : digits;
};

/**
 * Activate your card: a newly approved creator enters the card number from
 * their welcome email and is signed in, once (user decision 2026-12-18).
 * The email's button lands here with the number (/activate/:number) and the
 * app's URL scheme: on an iPhone it opens the app, which activates by itself;
 * anywhere else the number is filled in and one tap activates (never by
 * itself: mail scanners that open links must not spend it).
 */
export function ActivateScreen({ initialNumber = '', app = null, onDone, onLogin }: { initialNumber?: string; app?: string | null; onDone: () => void; onLogin: () => void }) {
  const [number, setNumber] = useState(() => blocks(initialNumber));
  const activate = useActivateCard();
  const me = useMe();
  const [toApp, setToApp] = useState(() => Boolean(initialNumber && app && /^[a-z][a-z0-9.+-]*$/i.test(app) && isAppleMobile()));
  const opened = useRef(false);

  useEffect(() => {
    if (!toApp || opened.current || me.isLoading) return;
    opened.current = true;
    window.location.href = `${app}://activate/${encodeURIComponent(initialNumber.replace(/\D/g, ''))}`;
  }, [toApp, app, initialNumber, me.isLoading]);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    activate.mutate({ card_number: number.replace(/\D/g, '') }, { onSuccess: onDone });
  };

  if (toApp) {
    return (
      <AuthPage>
        <div className="flex flex-col gap-8">
          <AuthHeading title={t('activate.title')}>{t('auth.linkOpening')}</AuthHeading>
          <Button variant="secondary" size="lg" arrow={false} onClick={() => setToApp(false)}>
            {t('activate.onWeb')}
          </Button>
        </div>
      </AuthPage>
    );
  }

  return (
    <AuthPage>
      <form onSubmit={submit} className="ch-step-in flex flex-col gap-8">
        <AuthHeading title={t('activate.title')}>{t('activate.subtitle')}</AuthHeading>
        {activate.error ? <Banner>{errorMessage(activate.error)}</Banner> : null}
        <TextField
          label={t('activate.number')}
          inputMode="numeric"
          autoComplete="off"
          required
          pattern="\d{4} ?\d{4}"
          placeholder="0000 0000"
          value={number}
          onChange={(e) => setNumber(blocks(e.target.value))}
        />
        <Button type="submit" size="lg" disabled={activate.isPending || number.replace(/\D/g, '').length !== 8}>
          {activate.isPending ? t('activate.activating') : t('activate.submit')}
        </Button>
        <p className="text-sm text-fg-muted">
          {t('activate.already')}{' '}
          <button type="button" onClick={onLogin} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
            {t('auth.submit')}
          </button>
        </p>
      </form>
    </AuthPage>
  );
}
