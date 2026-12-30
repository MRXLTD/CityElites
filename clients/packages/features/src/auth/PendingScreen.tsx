import { t } from '@collabhub/i18n';
import { Button, EmptyState } from '@collabhub/ui';
import { useAskAgain, useLogout } from '../session';
import { AuthPage } from './AuthPage';

/** Signed in, but not a member yet: the team still has to approve the account. */
export function PendingScreen({ onLoggedOut, onContact }: { onLoggedOut: () => void; onContact: () => void }) {
  const logout = useLogout();
  useAskAgain();
  return (
    <AuthPage>
      <EmptyState
        icon="time"
        title={t('pending.title')}
        body={t('pending.body')}
        action={
          <div className="flex flex-wrap justify-center gap-3">
            <Button variant="secondary" onClick={onContact}>{t('pending.contact')}</Button>
            <Button variant="secondary" disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</Button>
          </div>
        }
      />
    </AuthPage>
  );
}
