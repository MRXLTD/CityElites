import { t } from '@collabhub/i18n';
import { Banner, Button, Card, CodeInput, Icon, ListRow, PageHeader, TextArea, TextField, useToast } from '@collabhub/ui';
import { useState, type ReactNode } from 'react';
import { errorMessage } from '../errors';
import { formatSlot } from '../format';
import { useMe } from '../session';
import { useLeaveTeam } from '../team/queries';
import { useAccount, useDeleteAccount, useOpenBookings, usePauseAccount, useSendConfirmCode } from './queries';

/**
 * Leave (user decision 2026-12-18): Pause membership (the accent choice:
 * signing in again reactivates; after a year paused the card is cancelled,
 * with an email a week before) or, muted, Cancel my card (password or an
 * emailed code, optional reason). Both sign out.
 */
export function LeaveScreen(props: { onBack: () => void; /** Nobody is signed in any more, or somebody for another brand. */ onLeft: () => void; onOpenBooking: (code: string) => void }) {
  const me = useMe();
  return me.data?.main === false ? <LeaveTeam {...props} /> : <LeaveMembership {...props} />;
}

/** Everybody in a brand's team but whoever opened it (user decision 2026-12-25). */
function LeaveTeam({ onBack, onLeft }: { onBack: () => void; onLeft: () => void }) {
  const me = useMe();
  const leave = useLeaveTeam();
  const toast = useToast();
  // The name stays on the page while the answer changes who is signed in.
  const [brand] = useState(me.data?.display_name ?? '');
  const last = (me.data?.brands.length ?? 0) < 2;
  // Another brand may take this page away before a callback is called; a promise still answers.
  const go = () =>
    void leave.mutateAsync().then(
      () => {
        toast.show(t('team.left', { brand }));
        onLeft();
      },
      () => undefined,
    );
  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('team.eyebrow')} title={t('team.leaveTitle')} onBack={onBack} backLabel={t('common.back')} />
      <div className="px-5 md:px-8">
        <Card className="flex flex-col gap-4">
          <p className="text-fg-muted">{t('team.leaveBody', { brand })}{last ? ` ${t('team.leaveLast')}` : ''}</p>
          {leave.isError ? <Banner>{errorMessage(leave.error)}</Banner> : null}
          <Button size="lg" disabled={leave.isPending} onClick={go}>
            {t('team.leaveDo')}
          </Button>
        </Card>
      </div>
    </div>
  );
}

function LeaveMembership({ onBack, onLeft, onOpenBooking }: { onBack: () => void; onLeft: () => void; onOpenBooking: (code: string) => void }) {
  const me = useMe();
  const account = useAccount();
  const pause = usePauseAccount();
  const open = useOpenBookings();
  const remove = useDeleteAccount();
  const sendCode = useSendConfirmCode('leave');
  const [cancelling, setCancelling] = useState(false);
  const [password, setPassword] = useState('');
  const [code, setCode] = useState('');
  const [reason, setReason] = useState('');
  const hasPassword = account.data?.has_password ?? true;
  const email = me.data?.email ?? '';
  // Brands have no card, so theirs says membership.
  const brand = me.data?.account_type === 'brand';
  const cancelLabel = t(brand ? 'leave.cancelBrand' : 'leave.cancelNow');

  const cancel = (c?: string) =>
    void remove.mutateAsync({ ...(hasPassword ? { password } : { code: c ?? code }), reason: reason.trim() || undefined }).then(onLeft, () => setCode(''));

  return (
    <div className="mx-auto max-w-6xl pb-10">
      <PageHeader eyebrow={t('leave.eyebrow')} title={t('leave.title')} onBack={onBack} backLabel={t('common.back')} />
      <div className="flex flex-col gap-6 px-5 md:px-8">
        {/* Pause is open by default; opening one collapses the other into a button (user decision
            2026-12-18), sliding up and down like drawers, never fading (user decision 2026-12-19). */}
        <div>
          <Drawer open={!cancelling}>
            <Card className="flex flex-col gap-4">
              <p className="font-display text-2xl ch-head">{t('leave.pauseTitle')}</p>
              <ul className="flex list-disc flex-col gap-1 pl-5 text-fg-muted">
                <li>{t('leave.pause1')}</li>
                <li>{t(brand ? 'leave.pause2Brand' : 'leave.pause2')}</li>
                <li>{t(brand ? 'leave.pause3Brand' : 'leave.pause3')}</li>
              </ul>
              {open.data?.length ? (
                <div className="flex flex-col gap-2">
                  <p className="font-display">{t('leave.openTitle')}</p>
                  <p className="text-sm text-fg-muted">{t('leave.openBody')}</p>
                  {open.data.map((b) => (
                    <ListRow key={b.code} title={b.title} subtitle={b.other} detail={b.starts_at ? formatSlot(b.starts_at, b.any_time) : undefined} trailing={<Icon name="chevron" size="sm" className="text-fg-muted" />} onClick={() => onOpenBooking(b.code)} />
                  ))}
                </div>
              ) : null}
              {pause.isError ? <Banner>{errorMessage(pause.error)}</Banner> : null}
              <Button size="lg" disabled={pause.isPending || !open.isSuccess || open.data.length > 0} onClick={() => pause.mutate(undefined, { onSuccess: onLeft })}>
                {t('leave.pause')}
              </Button>
            </Card>
          </Drawer>
          <Drawer open={cancelling}>
            <Button size="lg" className="w-full" onClick={() => setCancelling(false)}>
              {t('leave.pause')}
            </Button>
          </Drawer>
        </div>
        <div>
          <Drawer open={cancelling}>
            <Card className="flex flex-col gap-4">
              <p className="font-display text-2xl ch-head">{cancelLabel}</p>
              <p className="text-fg-muted">{t(brand ? 'leave.cancelBodyBrand' : 'leave.cancelBody')}</p>
              <TextArea label={t('leave.reason')} value={reason} onChange={(e) => setReason(e.target.value)} rows={3} maxLength={2000} />
              {remove.isError && !hasPassword ? <Banner>{errorMessage(remove.error)}</Banner> : null}
              {hasPassword ? (
                <>
                  <TextField label={t('account.password')} icon="lock" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} error={remove.isError ? errorMessage(remove.error) : undefined} />
                  <Button size="lg" variant="secondary" disabled={!password || remove.isPending} onClick={() => cancel()}>
                    {cancelLabel}
                  </Button>
                </>
              ) : sendCode.isSuccess ? (
                <>
                  <p className="text-fg-muted">{t(brand ? 'leave.codeSentBrand' : 'leave.codeSent', { email })}</p>
                  <CodeInput label={t('leave.code')} value={code} onChange={setCode} onComplete={(c) => cancel(c)} disabled={remove.isPending} />
                </>
              ) : (
                <Button size="lg" variant="secondary" disabled={sendCode.isPending || !email} onClick={() => sendCode.mutate()}>
                  {t('leave.sendCode')}
                </Button>
              )}
            </Card>
          </Drawer>
          <Drawer open={!cancelling}>
            <Button size="lg" variant="secondary" arrow={false} className="w-full" onClick={() => setCancelling(true)}>
              {cancelLabel}
            </Button>
          </Drawer>
        </div>
      </div>
    </div>
  );
}

/** A block that slides open and shut by its height; closed, it is out of reach. */
function Drawer({ open, children }: { open: boolean; children: ReactNode }) {
  return (
    <div className="ch-drawer" data-open={open || undefined} inert={!open} aria-hidden={!open}>
      <div>{children}</div>
    </div>
  );
}
