import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { useAskAgain, useLogout, useMe } from '../session';
import { OtherBrands } from '../team/BrandSheet';
import { AuthHeading } from './AuthPage';
import { FilmPage } from './FilmPage';

/** Under review, at every login until our team has answered; the app opens from here by itself (user decision 2026-12-30), on the login's film (2026-12-31). */
export function PendingScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  const logout = useLogout();
  useAskAgain();
  return (
    <FilmPage>
      <AuthHeading title={t('pending.title')}>{t('pending.body', { email: me.data?.email ?? '' })}</AuthHeading>
      <Button size="lg" className="w-full max-w-md" arrow={false} disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</Button>
      <OtherBrands className="self-start text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2" />
    </FilmPage>
  );
}
