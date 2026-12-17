import { t } from '@collabhub/i18n';
import { Button, Icon } from '@collabhub/ui';
import { useEffect, useState } from 'react';
import { errorMessage } from '../errors';
import { formatCountdown } from '../format';
import { useIssuePass } from './queries';

/**
 * "Show PIN", next to "Show card" on a visit day: the fallback when the brand
 * cannot scan the card. A PIN is valid for a few minutes, counts down, and can
 * be renewed. Never shown on the card screen itself (user decision 2026-12-17).
 */
export function PinAction({ code, className }: { code: string; className?: string }) {
  const issue = useIssuePass(code);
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

  if (pin !== undefined && left > 0) {
    return (
      <div role="status" className={`flex grow items-center justify-between gap-4 rounded-control bg-surface px-4 py-2 ring-1 ring-border ${className ?? ''}`}>
        <p className="font-display text-3xl ch-head tracking-widest text-accent" aria-label={t('pass.pinIs', { pin: pin.pin.split('').join(' ') })}>
          {pin.pin}
        </p>
        <p className="text-xs text-fg-muted">{t('pass.expiresIn', { time: formatCountdown(left) })}</p>
      </div>
    );
  }

  return (
    <>
      <Button variant="secondary" className={className} onClick={() => issue.mutate()} disabled={issue.isPending}>
        <Icon name="lock" size="sm" />
        {pin ? t('pass.renew') : t('pass.showPin')}
      </Button>
      {issue.isError ? <p className="w-full text-sm text-negative">{errorMessage(issue.error)}</p> : null}
    </>
  );
}
