import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useState, type ReactNode } from 'react';
import { useLogout, useMe } from '../session';
import { OtherBrands } from '../team/BrandSheet';
import { AuthHeading, AuthPage } from './AuthPage';
import { WriteToUs } from './WriteToUs';

/**
 * All that is left of the app for somebody we shut out, whatever address they
 * open (user decisions 2026-12-25): what happened in two words, Log out and
 * Get support, in that order. No Inbox: what they write is answered by email.
 * Once the team lets them in, the app opens by itself.
 */
function ShutScreen({ title, children, onLoggedOut }: { title: string; children: ReactNode; onLoggedOut: () => void }) {
  const qc = useQueryClient();
  const logout = useLogout();
  const [writing, setWriting] = useState(false);

  useEffect(() => {
    const id = window.setInterval(() => void qc.invalidateQueries({ queryKey: ['me'] }), 60_000);
    return () => window.clearInterval(id);
  }, [qc]);

  return (
    <AuthPage logo={false}>
      {writing ? (
        <WriteToUs onClose={() => setWriting(false)} />
      ) : (
        <div key="page" className="ch-step-in flex flex-col gap-8">
          <AuthHeading title={title}>{children}</AuthHeading>
          <div className="flex flex-col gap-3">
            <Button size="lg" disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</Button>
            <Button size="lg" variant="secondary" arrow={false} onClick={() => setWriting(true)}>{t('suspended.support')}</Button>
          </div>
          <OtherBrands className="self-start text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2" />
        </div>
      )}
    </AuthPage>
  );
}

/** "Card deactivated", or a brand's membership. */
export function SuspendedScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  return (
    <ShutScreen title={t(me.data?.account_type === 'brand' ? 'suspended.brand' : 'suspended.creator')} onLoggedOut={onLoggedOut}>
      {t('suspended.body')}
    </ShutScreen>
  );
}

/** A brand that registered and that we didn't take: the reason, in our words. */
export function DeclinedScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe();
  return (
    <ShutScreen title={t('declined.title')} onLoggedOut={onLoggedOut}>
      {[t('declined.body'), me.data?.declined].filter(Boolean).join(' ')}
    </ShutScreen>
  );
}
