import { t } from '@collabhub/i18n';
import { Button, Card, Icon, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { useMe } from '../session';
import { usePush } from './push';

/** Push belongs to this device, and so does having closed the card. */
const CLOSED = 'push-card-closed';
const read = () => {
  try {
    return window.localStorage.getItem(CLOSED) === '1';
  } catch {
    return false;
  }
};

/** Home and the Desk: turn on notifications for this device. Gone once they are on, or closed (user decision 2026-12-25). */
export function PushCard() {
  const me = useMe();
  const push = usePush(me.data?.push_key);
  const toast = useToast();
  const [closed, setClosed] = useState(read);
  const [asking, setAsking] = useState(false);
  if (closed || !(push.state === 'off' || asking)) return null;

  const close = () => {
    try {
      window.localStorage.setItem(CLOSED, '1');
    } catch {
      // A browser that keeps nothing asks again next time.
    }
    setClosed(true);
  };
  const enable = () => {
    setAsking(true);
    void push.enable().then((on) => {
      setAsking(false);
      if (on) toast.show(t('settings.pushOn'), 'info');
    });
  };

  return (
    <Card className="flex items-start gap-4">
      <span className="flex size-11 shrink-0 items-center justify-center rounded-round bg-accent-soft text-accent">
        <Icon name="bell" />
      </span>
      <div className="min-w-0 flex-1">
        <h2 className="font-display text-lg leading-tight">{t('pushCard.title')}</h2>
        <p className="mt-1 text-sm text-fg-muted">{t('pushCard.body')}</p>
        <div className="mt-3 flex flex-wrap gap-2">
          <Button size="sm" onClick={enable} disabled={asking}>
            {t('pushCard.action')}
          </Button>
          <Button size="sm" variant="quiet" onClick={close}>
            {t('pushCard.close')}
          </Button>
        </div>
      </div>
    </Card>
  );
}
