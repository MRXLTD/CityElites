import { t } from '@collabhub/i18n';
import { Banner, Button, TextField, Wordmark } from '@collabhub/ui';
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
    <main className="bg-backdrop flex min-h-dvh flex-col pt-safe pb-safe">
      <div className="flex h-16 items-center px-5 md:px-8 lg:h-20 lg:px-10">
        <Wordmark lead={t('app.wordmarkLead')} accent={t('app.wordmarkAccent')} />
      </div>
      <div className="flex flex-1 items-center px-5 md:px-8 py-10 lg:px-10">
        <form onSubmit={submit} className="mx-auto flex w-full max-w-md flex-col gap-8">
          <div>
            <h1 className="font-display text-5xl ch-head leading-none tracking-tight lg:text-6xl">{t('auth.title')}</h1>
            <p className="mt-4 text-base text-fg-muted">{t('auth.subtitle')}</p>
          </div>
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
      </div>
    </main>
  );
}
