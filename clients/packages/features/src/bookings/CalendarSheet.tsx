import { t } from '@collabhub/i18n';
import { Button, Card, Icon, ListRow, Sheet } from '@collabhub/ui';
import { useState } from 'react';
import type { useCollaboration } from './queries';

type Calendar = NonNullable<NonNullable<ReturnType<typeof useCollaboration>['data']>['calendar']>;

/** A confirmed visit into the member's own calendar: Apple's (and any other) as a file, Google's and Outlook's on their pages. */
export function CalendarButton({ calendar }: { calendar: Calendar }) {
  const [open, setOpen] = useState(false);
  const go = (url: string, away: boolean) => {
    setOpen(false);
    if (away) window.open(url, '_blank', 'noopener');
    else window.location.assign(url);
  };
  const arrow = <Icon name="arrowUpRight" size="sm" className="text-fg-muted" />;
  const file = <Icon name="download" size="sm" className="text-fg-muted" />;

  return (
    <>
      <Button size="sm" variant="secondary" className="gap-2" onClick={() => setOpen(true)}>
        <Icon name="calendar" size="sm" />
        {t('bookings.calendarShort')}
      </Button>
      <Sheet open={open} onOpenChange={setOpen} title={t('bookings.calendar')} description={t('bookings.calendarHint')} closeLabel={t('common.close')}>
        <Card tone="list" padding="none">
          <ListRow title={t('bookings.calendarApple')} trailing={file} onClick={() => go(calendar.file, false)} />
          <ListRow title={t('bookings.calendarGoogle')} trailing={arrow} onClick={() => go(calendar.google, true)} />
          <ListRow title={t('bookings.calendarOutlook')} trailing={arrow} onClick={() => go(calendar.outlook, true)} />
          <ListRow title={t('bookings.calendarOther')} trailing={file} onClick={() => go(calendar.file, false)} />
        </Card>
      </Sheet>
    </>
  );
}
