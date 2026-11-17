import { t } from '@collabhub/i18n';
import { Banner, Button, Card, PageHeader, QrCode } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { formatCountdown } from '../format';
import { useCollaboration, useIssuePass } from './queries';

/** The creator's visit pass: a QR code, a PIN and a countdown. A new pass is one tap away. */
export function PassScreen({ id, onBack }: { id: number; onBack: () => void }) {
  const booking = useCollaboration(id);
  const issue = useIssuePass(id);
  const [left, setLeft] = useState(0);
  const pass = issue.data;

  useEffect(() => {
    if (!booking.data || issue.isPending || issue.data || issue.isError) return;
    if (booking.data.available_actions.includes('pass')) issue.mutate();
  }, [booking.data, issue]);

  useEffect(() => {
    if (!pass) return;
    const end = new Date(pass.expires_at).getTime();
    const tick = () => setLeft((end - Date.now()) / 1000);
    tick();
    const timer = window.setInterval(tick, 1000);
    return () => {
      window.clearInterval(timer);
    };
  }, [pass]);

  const expired = pass !== undefined && left <= 0;

  return (
    <div className="mx-auto max-w-md pb-10">
      <PageHeader title={t('pass.title')} subtitle={booking.data?.offer.title} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col items-center gap-5 px-5">
        {booking.data && !booking.data.available_actions.includes('pass') && !pass ? <Banner tone="accent">{t('pass.notToday')}</Banner> : null}
        {issue.isError ? <Banner className="w-full">{errorMessage(issue.error)}</Banner> : null}
        {pass ? (
          <Card tone="solid" padding="lg" className="flex w-full flex-col items-center gap-5 text-center">
            {!expired ? <QrCode value={pass.token} label={t('pass.qrLabel')} className="size-60 rounded-md p-2" /> : null}
            {!expired ? (
              <>
                <div>
                  <p className="text-xs font-semibold uppercase tracking-widest text-fg-muted">{t('pass.pin')}</p>
                  <p className="font-display text-5xl font-extrabold tracking-widest" aria-label={pass.pin.split('').join(' ')}>
                    {pass.pin}
                  </p>
                </div>
                <p className="text-sm text-fg-muted">{t('pass.expiresIn', { time: formatCountdown(left) })}</p>
                <p className="text-sm text-fg-muted">{t('pass.hint')}</p>
              </>
            ) : (
              <>
                <p className="text-sm font-semibold">{t('pass.expired')}</p>
                <Button onClick={() => issue.mutate()} disabled={issue.isPending}>
                  {t('pass.renew')}
                </Button>
              </>
            )}
          </Card>
        ) : null}
      </div>
    </div>
  );
}
