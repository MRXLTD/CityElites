import { t } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { errorMessage } from '../errors';
import { useMe } from '../session';
import { AuthHeading, AuthPage } from './AuthPage';

/** Between the login and the app, once: logging in ended their pause (user decision 2026-12-25). */
export function WelcomeBackScreen() {
  const api = useApi();
  const qc = useQueryClient();
  const me = useMe();
  // The app opens where they were heading as soon as the account says they have been welcomed.
  const go = useMutation({
    mutationFn: async () => unwrap(await api.POST('/me/welcomed')),
    onSuccess: (user) => qc.setQueryData(['me'], user),
  });

  return (
    <AuthPage logo={false}>
      <div className="ch-step-in flex flex-col gap-8">
        <AuthHeading title={t('welcomeBack.title')}>
          {t(me.data?.account_type === 'brand' ? 'welcomeBack.brand' : 'welcomeBack.creator')}
        </AuthHeading>
        {go.error ? <Banner>{errorMessage(go.error)}</Banner> : null}
        <Button size="lg" disabled={go.isPending} onClick={() => go.mutate()}>{t('welcomeBack.action')}</Button>
      </div>
    </AuthPage>
  );
}
