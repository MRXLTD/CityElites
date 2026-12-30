import { t } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { AuthHeading, AuthPage } from './AuthPage';

/** Between the login and the app, once: our team has approved them (user decision 2026-12-30). What is left of the first setup follows. */
export function WelcomeScreen() {
  const me = useMe().data;
  const left = (me?.setup.length ?? 0) > 0;
  const brand = me?.account_type === 'brand';
  const name = brand ? me.display_name : ((me?.name ?? '').split(' ')[0] ?? '');
  return (
    <Greeting title={t('welcome.title')} action={t(left ? 'welcome.setup' : 'welcome.action')}>
      {t(brand ? (left ? 'welcome.brand' : 'welcome.brandDone') : left ? 'welcome.creator' : 'welcome.creatorDone', { name })}
    </Greeting>
  );
}

/** Between the login and the app, once: logging in ended their pause (user decision 2026-12-25). */
export function WelcomeBackScreen() {
  const me = useMe();
  return (
    <Greeting title={t('welcomeBack.title')} action={t('welcomeBack.action')}>
      {t(me.data?.account_type === 'brand' ? 'welcomeBack.brand' : 'welcomeBack.creator')}
    </Greeting>
  );
}

function Greeting({ title, action, children }: { title: string; action: string; children: ReactNode }) {
  const api = useApi();
  const qc = useQueryClient();
  // The app opens where they were heading as soon as the account says they have been welcomed.
  const go = useMutation({
    mutationFn: async () => unwrap(await api.POST('/me/welcomed')),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });

  return (
    <AuthPage logo={false}>
      <div className="ch-step-in flex flex-col gap-8">
        <AuthHeading title={title}>{children}</AuthHeading>
        {go.error ? <Banner>{errorMessage(go.error)}</Banner> : null}
        <Button size="lg" disabled={go.isPending} onClick={() => go.mutate()}>{action}</Button>
      </div>
    </AuthPage>
  );
}
