import { t } from '@collabhub/i18n';
import { Button } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { formatCountdown, formatSlot } from '../format';
import { useCollaborations, useIssuePass } from './queries';

type Booking = NonNullable<ReturnType<typeof useCollaborations>['data']>['data'][number];

/** One of today's bookings: a PIN on request, for when the card cannot be scanned. One PIN per check-in, valid a few minutes. */
function PinRow({ c }: { c: Booking }) {
  const issue = useIssuePass(c.code);
  const [left, setLeft] = useState(0);
  const pin = issue.data;

  useEffect(() => {
    if (!pin) return;
    const end = new Date(pin.expires_at).getTime();
    const tick = () => setLeft((end - Date.now()) / 1000);
    tick();
    const timer = window.setInterval(tick, 1000);
    return () => window.clearInterval(timer);
  }, [pin]);

  const live = pin !== undefined && left > 0;
  return (
    <div className="flex items-center justify-between gap-4 px-4 py-3">
      <div className="min-w-0">
        <p className="truncate font-display text-sm">{c.offer.title}</p>
        <p className="truncate text-xs text-fg-muted">
          {issue.isError ? errorMessage(issue.error) : live ? t('pass.expiresIn', { time: formatCountdown(left) }) : `${c.brand.name}${c.slot ? ` · ${formatSlot(c.slot.starts_at, c.slot.any_time)}` : ''}`}
        </p>
      </div>
      {live ? (
        <p className="font-display text-3xl ch-head tracking-widest text-accent" aria-label={t('pass.pinIs', { pin: pin.pin.split('').join(' ') })}>
          {pin.pin}
        </p>
      ) : (
        <Button size="sm" variant="secondary" onClick={() => issue.mutate()} disabled={issue.isPending}>
          {pin ? t('pass.renew') : t('pass.showPin')}
        </Button>
      )}
    </div>
  );
}

/**
 * Under the Member card on a visit day: today's bookings, each with a PIN on
 * request. The card itself is the pass (the brand scans it); the PIN is the
 * fallback. Nothing shows on other days.
 */
export function TodayPins() {
  const today = useCollaborations('today');
  const items = (today.data?.data ?? []).filter((c) => (c.available_actions as string[]).includes('pass'));
  if (items.length === 0) return null;
  return (
    <section aria-label={t('pass.todayLabel')} className="glass on-dark w-full max-w-md divide-y divide-border rounded-lg ring-1 ring-border">
      <p className="ch-caps px-4 pt-3 pb-2 text-2xs text-fg-muted">{t('pass.todayHint')}</p>
      {items.map((c) => (
        <PinRow key={c.id} c={c} />
      ))}
    </section>
  );
}
