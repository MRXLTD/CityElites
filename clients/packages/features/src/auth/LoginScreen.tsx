import { t } from '@collabhub/i18n';
import { Banner, Button, Card, TextField } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useLogin } from '../session';

export function LoginScreen({ onDone, onJoin }: { onDone: () => void; onJoin?: () => void }) {
  const login = useLogin();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const failure = login.error ? errorMessage(login.error) : null;

  const submit = (e: FormEvent) => {
    e.preventDefault();
    login.mutate({ email, password }, { onSuccess: onDone });
  };

  return (
    <main className="bg-backdrop flex min-h-dvh items-center justify-center px-5 py-10">
      <Card tone="glass" padding="lg" className="w-full max-w-md">
        <form onSubmit={submit} className="flex flex-col gap-5">
          <div>
            <p className="font-display text-lg font-extrabold">{t('app.name')}</p>
            <h1 className="mt-6 font-display text-4xl font-extrabold leading-none tracking-tight">{t('auth.title')}</h1>
            <p className="mt-2 text-sm text-fg-muted">{t('auth.subtitle')}</p>
          </div>
          {failure ? <Banner>{failure}</Banner> : null}
          <TextField label={t('auth.email')} icon="mail" type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
          <TextField
            label={t('auth.password')}
            icon="lock"
            type="password"
            autoComplete="current-password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
          />
          <Button type="submit" size="lg" disabled={login.isPending}>
            {login.isPending ? t('auth.signingIn') : t('auth.submit')}
          </Button>
        </form>
        {onJoin ? (
          <p className="mt-6 text-center text-sm text-fg-muted">
            {t('auth.newHere')}{' '}
            <button type="button" onClick={onJoin} className="font-semibold text-accent outline-focus focus-visible:outline-2">
              {t('auth.requestMembership')}
            </button>
          </p>
        ) : null}
      </Card>
    </main>
  );
}
