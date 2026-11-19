import { t } from '@collabhub/i18n';
import { Banner, Button, Card, EmptyState, Skeleton, TextField, Wordmark } from '@collabhub/ui';
import { useQueryClient } from '@tanstack/react-query';
import { useState, type FormEvent } from 'react';
import { errorMessage } from '../errors';
import { useAcceptInvitation, useInvitation } from './queries';

/** Opened from the approval email: choose a password, and you are in. */
export function WelcomeScreen({ token, onDone }: { token: string; onDone: () => void }) {
  const invite = useInvitation(token);
  const accept = useAcceptInvitation(token);
  const qc = useQueryClient();
  const [password, setPassword] = useState('');

  const send = (e: FormEvent) => {
    e.preventDefault();
    accept.mutate(password, {
      onSuccess: (data) => {
        qc.setQueryData(['me'], data.user);
        onDone();
      },
    });
  };

  if (invite.isPending) return <main className="bg-backdrop min-h-dvh p-5"><Skeleton className="mx-auto mt-20 h-64 max-w-md rounded-xl" /></main>;
  if (invite.isError) {
    return (
      <main className="bg-backdrop flex min-h-dvh items-center justify-center p-5">
        <EmptyState icon="lock" title={t('welcome.invalidTitle')} body={t('welcome.invalidBody')} />
      </main>
    );
  }

  return (
    <main className="bg-backdrop flex min-h-dvh items-center justify-center px-5 md:px-8 py-10">
      <Card tone="list" padding="none" className="w-full max-w-md border-y-0">
        <form onSubmit={send} className="flex flex-col gap-5">
          <div>
            <Wordmark lead={t('app.wordmarkLead')} accent={t('app.wordmarkAccent')} />
            <h1 className="mt-12 font-display text-5xl ch-head leading-none tracking-tight lg:text-6xl">{t('welcome.title')}</h1>
            <p className="mt-3 text-sm text-fg-muted">
              {t('welcome.hello', { name: invite.data.name })} {t('welcome.subtitle')}
            </p>
          </div>
          {accept.isError ? <Banner>{errorMessage(accept.error)}</Banner> : null}
          <TextField label={t('welcome.password')} icon="lock" type="password" autoComplete="new-password" minLength={8} required hint={t('welcome.hint')} value={password} onChange={(e) => setPassword(e.target.value)} />
          <Button type="submit" size="lg" disabled={accept.isPending || password.length < 8}>
            {accept.isPending ? t('welcome.activating') : t('welcome.activate')}
          </Button>
        </form>
      </Card>
    </main>
  );
}
