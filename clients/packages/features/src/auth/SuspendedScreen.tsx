import { t } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { useState, type ReactNode } from 'react';
import { useAskAgain, useLogout, useMe } from '../session';
import { OtherBrands } from '../team/BrandSheet';
import { formatDay } from '../format';
import { AskAgainForm } from '../join/JoinScreen';
import { useAskAgainWith } from '../join/queries';
import { AuthHeading, AuthPage } from './AuthPage';
import { DoorPage } from './DoorPage';
import { WriteToUs } from './WriteToUs';

/**
 * All that is left of the app for somebody we shut out, whatever address they
 * open (user decisions 2026-12-25): what happened in two words, Log out and
 * Get support, in that order. No Inbox: what they write is answered by email.
 * Once the team lets them in, the app opens by itself.
 */
function ShutScreen({ title, children, onLoggedOut, first }: { title: string; children: ReactNode; onLoggedOut: () => void; /** What they can do before anything else. */ first?: ReactNode }) {
  useAskAgain();
  const logout = useLogout();
  const [writing, setWriting] = useState(false);

  if (writing) return <DoorPage><WriteToUs onClose={() => setWriting(false)} /></DoorPage>;
  return (
    <DoorPage title={title} body={children}>
      <div className="flex flex-col gap-3">
        {first}
        <Button size="lg" variant={first ? 'secondary' : 'primary'} arrow={false} disabled={logout.isPending} onClick={() => logout.mutate(undefined, { onSuccess: onLoggedOut })}>{t('auth.logout')}</Button>
        <Button size="lg" variant="secondary" arrow={false} onClick={() => setWriting(true)}>{t('suspended.support')}</Button>
      </div>
      <OtherBrands className="self-start text-sm text-fg-muted underline-offset-4 outline-focus hover:underline focus-visible:outline-2" />
    </DoorPage>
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

/** Somebody we couldn't take, kindly: the reason, and from when they may ask again (user decision 2026-12-30). */
export function DeclinedScreen({ onLoggedOut }: { onLoggedOut: () => void }) {
  const me = useMe().data;
  const again = useAskAgainWith();
  const [asking, setAsking] = useState(false);
  const from = me?.ask_again_at;
  if (asking) {
    return (
      <AuthPage long logo={false}>
        <div className="flex flex-col gap-8">
          <AuthHeading title={t('declined.formTitle')}>{t('declined.formBody')}</AuthHeading>
          <AskAgainForm onSent={() => setAsking(false)} />
          <Button size="lg" variant="secondary" arrow={false} onClick={() => setAsking(false)}>{t('declined.keep')}</Button>
        </div>
      </AuthPage>
    );
  }
  // A brand goes through its first setup again, with everything it said filled in.
  const ask = () => (me?.account_type === 'brand' ? again.mutate(null) : setAsking(true));
  return (
    <ShutScreen
      title={t('declined.title')}
      onLoggedOut={onLoggedOut}
      first={from ? undefined : (
        <>
          {again.error ? <Banner>{errorMessage(again.error)}</Banner> : null}
          <Button size="lg" arrow={false} disabled={again.isPending} onClick={ask}>{t('declined.again')}</Button>
        </>
      )}
    >
      {[t('declined.body'), me?.declined, from ? t('declined.from', { date: formatDay(from) }) : t('declined.now')].filter(Boolean).join(' ')}
    </ShutScreen>
  );
}
