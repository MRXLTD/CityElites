import { t } from '@collabhub/i18n';
import { Banner, Button, EmptyState, Skeleton, TextField } from '@collabhub/ui';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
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

  if (invite.isPending) return <AuthPage><Skeleton className="h-64 rounded-xl" /></AuthPage>;
  if (invite.isError) {
    return (
      <AuthPage>
        <EmptyState icon="lock" title={t('welcome.invalidTitle')} body={t('welcome.invalidBody')} />
      </AuthPage>
    );
  }

  return (
    <AuthPage>
      <form onSubmit={send} className="flex flex-col gap-8">
        <AuthHeading title={t('welcome.title')}>
          {t('welcome.hello', { name: invite.data.name })} {t('welcome.subtitle')}
        </AuthHeading>
        {accept.isError ? <Banner>{errorMessage(accept.error)}</Banner> : null}
        <TextField label={t('welcome.password')} icon="lock" type="password" autoComplete="new-password" minLength={8} required hint={t('welcome.hint')} value={password} onChange={(e) => setPassword(e.target.value)} />
        <Button type="submit" size="lg" disabled={accept.isPending || password.length < 8}>
          {accept.isPending ? t('welcome.activating') : t('welcome.activate')}
        </Button>
      </form>
    </AuthPage>
  );
}
