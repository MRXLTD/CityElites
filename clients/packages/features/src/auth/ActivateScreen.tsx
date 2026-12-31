import { t } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useActivateCard } from '../session';
import { AuthHeading, AuthPage } from './AuthPage';
import { CardNumberField, cardNumber } from './CardNumberField';
import { OpenChoice, canOpenApp } from './OpenScreen';

/**
 * Activate your card: a newly approved creator enters the card number from
 * their welcome email and is signed in, once (user decision 2026-12-18).
 * The email's button lands here with the number (/activate/:number) and the
 * app's URL scheme: on an iPhone it asks whether to go on in the app;
 * anywhere else the number is filled in and one tap activates (never by
 * itself: mail scanners that open links must not spend it). Typed by hand, the
 * last digit is the button (user decision 2026-12-31).
 */
export function ActivateScreen({ initialNumber = '', app = null, onDone, onLogin }: { initialNumber?: string; app?: string | null; onDone: () => void; onLogin: () => void }) {
  const [number, setNumber] = useState(() => cardNumber(initialNumber));
  const activate = useActivateCard();
  const [toApp, setToApp] = useState(() => initialNumber !== '' && canOpenApp(app));

  const send = (typed: string) => activate.mutate({ card_number: typed.replace(/\D/g, '') }, { onSuccess: onDone });
  const submit = (e: FormEvent) => {
    e.preventDefault();
    if (!activate.isPending) send(number);
  };
  const type = (typed: string) => {
    if (activate.isPending || typed === number) return;
    setNumber(typed);
    activate.reset();
    if (typed.replace(/\D/g, '').length === 8) send(typed);
  };

  if (toApp) return <OpenChoice url={`${app}://activate/${encodeURIComponent(initialNumber.replace(/\D/g, ''))}`} onWeb={() => setToApp(false)} />;

  return (
    <AuthPage>
      <form onSubmit={submit} className="ch-step-in flex flex-col gap-8">
        <AuthHeading title={t('activate.title')}>{t('activate.subtitle')}</AuthHeading>
        {activate.error ? <Banner>{errorMessage(activate.error)}</Banner> : null}
        <CardNumberField label={t('activate.number')} required pattern="\d{4} ?\d{4}" value={number} onChange={type} />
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
