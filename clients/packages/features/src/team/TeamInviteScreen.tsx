import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, EmptyState, Skeleton, TextField } from '@collabhub/ui';
import { useState, type FormEvent } from 'react';
import { ApiFailure } from '../api';
import { AuthHeading, AuthPage } from '../auth/AuthPage';
import { errorMessage, fieldError } from '../errors';
import { LegalNote } from '../site/LegalNote';
import { useJoinTeam, useTeamInvite } from './queries';

/** Behind the emailed link: join a brand's team, with the login the address has or a new one. Also who is logged in as somebody else. */
export function TeamInviteScreen({ token, onDone }: { token: string; onDone: () => void }) {
  const invite = useTeamInvite(token);
  const join = useJoinTeam();
  const [name, setName] = useState('');

  if (invite.isPending) return <AuthPage><Skeleton className="h-64 rounded-xl" /></AuthPage>;
  if (invite.isError) {
    const gone = invite.error instanceof ApiFailure && invite.error.status === 404;
    return (
      <AuthPage>
        {gone ? <EmptyState icon="lock" title={t('team.invalidTitle')} body={t('team.invalidBody')} /> : <Banner>{errorMessage(invite.error)}</Banner>}
      </AuthPage>
    );
  }

  const i = invite.data;
  const ready = i.known || name.trim().length >= 2;
  const send = (e: FormEvent) => {
    e.preventDefault();
    if (ready && !join.isPending) join.mutate({ token, ...(i.known ? {} : { name: name.trim() }) }, { onSuccess: onDone });
  };
  const nameError = fieldError(join.error, 'name');

  return (
    <AuthPage>
      <form onSubmit={send} className="flex flex-col gap-8">
        <div className="flex flex-col gap-6">
          <Avatar name={i.brand} src={i.image_url ?? undefined} size="md" />
          <AuthHeading title={t('team.joinTitle', { brand: i.brand })}>
            {i.by ? t('team.joinBy', { name: i.by }) : t('team.joinNobody')} {t('team.joinBody')}
          </AuthHeading>
        </div>
        {i.known ? null : <TextField label={t('team.joinName')} icon="user" autoComplete="name" required minLength={2} maxLength={120} value={name} onChange={(e) => setName(e.target.value)} error={nameError} />}
        <p className="text-sm text-fg-muted">{t(i.known ? 'team.joinKnown' : 'team.joinNew', { email: i.email })}</p>
        {join.error && !nameError ? <Banner>{errorMessage(join.error)}</Banner> : null}
        <div className="flex flex-col gap-4">
          {i.known ? null : <LegalNote text="team.joinAgree" />}
          <Button type="submit" size="lg" disabled={!ready || join.isPending}>{t('team.joinDo')}</Button>
        </div>
      </form>
    </AuthPage>
  );
}
