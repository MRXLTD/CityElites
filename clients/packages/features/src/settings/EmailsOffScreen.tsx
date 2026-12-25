import { t, type MessageKey } from '@collabhub/i18n';
import { Banner, Button } from '@collabhub/ui';
import { useMutation } from '@tanstack/react-query';
import { unwrap, useApi } from '../api';
import { AuthHeading, AuthPage } from '../auth/AuthPage';

const KINDS = ['requests', 'bookings', 'reminders', 'messages', 'invitations'] as const;

/**
 * Behind "Turn these emails off" at the foot of an email: no login, one tap.
 * Never by opening the page alone, or a mail scanner would do it.
 */
export function EmailsOffScreen({ member, kind, signature, onSettings }: { member: string; kind: string; signature: string; onSettings: () => void }) {
  const api = useApi();
  const off = useMutation({ mutationFn: async () => unwrap(await api.POST('/emails/off', { body: { member, kind, signature } })) });
  const known = (KINDS as readonly string[]).includes(kind) && member !== '' && signature !== '';
  const about = known ? t(`emailsOff.kinds.${kind}` as MessageKey) : '';

  if (!known || off.isError) {
    return (
      <AuthPage>
        <div className="flex flex-col gap-8">
          <AuthHeading title={t('emailsOff.title')} />
          <Banner>{t('emailsOff.invalid')}</Banner>
          <Button size="lg" onClick={onSettings}>{t('emailsOff.settings')}</Button>
        </div>
      </AuthPage>
    );
  }

  return (
    <AuthPage>
      <div className="flex flex-col gap-8">
        <AuthHeading title={t(off.isSuccess ? 'emailsOff.doneTitle' : 'emailsOff.title')}>
          {t(off.isSuccess ? 'emailsOff.doneBody' : 'emailsOff.body', { kind: about })}
        </AuthHeading>
        {off.isSuccess ? (
          <Button size="lg" variant="secondary" arrow={false} onClick={onSettings}>{t('emailsOff.settings')}</Button>
        ) : (
          <Button size="lg" disabled={off.isPending} onClick={() => off.mutate()}>{t('emailsOff.action')}</Button>
        )}
      </div>
    </AuthPage>
  );
}
