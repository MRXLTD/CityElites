import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { useAskAgain, useLogout, useMe } from '../session';
import { DoorPage } from './DoorPage';

/** Under review, at every login until our team has answered; the app opens from here by itself (user decision 2026-12-30). */
export function PendingScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  const logout = useLogout();
  useAskAgain();
  return (
    <DoorPage title={t('pending.title')} body={t('pending.body', { email: me.data?.email ?? '' })}>
      <Button size="lg" arrow={false} disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</Button>
    </DoorPage>
  );
}
