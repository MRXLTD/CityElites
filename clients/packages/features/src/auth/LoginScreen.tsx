import { t } from '@collabhub/i18n';
import { Banner, Button, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from './AuthPage';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useLogin } from '../session';

export function LoginScreen({ onDone, onJoin, onForgot }: { onDone: () => void; onJoin?: () => void; onForgot?: () => void }) {
  const login = useLogin();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const failure = login.error ? errorMessage(login.error) : null;

  const submit = (e: FormEvent) => {
    e.preventDefault();
    login.mutate({ email, password }, { onSuccess: onDone });
  };

  return (
    <AuthPage>
        <form onSubmit={submit} className="flex flex-col gap-8">
          <AuthHeading title={t('auth.title')}>{t('auth.subtitle')}</AuthHeading>
          {failure ? <Banner>{failure}</Banner> : null}
          <TextField label={t('auth.email')} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
          <TextField
            label={t('auth.password')}
            type="password"
            autoComplete="current-password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
          {onForgot ? (
            <button type="button" onClick={onForgot} className="-mt-4 self-start text-sm text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
              {t('auth.forgot')}
            </button>
          ) : null}
          <Button type="submit" size="lg" disabled={login.isPending}>
            {login.isPending ? t('auth.signingIn') : t('auth.submit')}
          </Button>
          {onJoin ? (
            <p className="text-sm text-fg-muted">
              {t('auth.newHere')}{' '}
              <button type="button" onClick={onJoin} className="text-accent underline-offset-4 outline-focus hover:underline focus-visible:outline-2">
                {t('auth.requestMembership')}
              </button>
            </p>
          ) : null}
        </form>
    </AuthPage>
  );
}
