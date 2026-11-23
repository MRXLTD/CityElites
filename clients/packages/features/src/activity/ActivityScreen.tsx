import { t } from '@collabhub/i18n';
import { Button, PageHeader } from '@collabhub/ui';
import { useEffect } from 'react';
import { ActivityList } from './ActivityList';
import { useMarkAllRead, useNotifications } from './queries';

export function ActivityScreen({ onOpen, onBack }: { onOpen: (url: string) => void; onBack?: () => void }) {
  const q = useNotifications();
  const read = useMarkAllRead();
  const unread = q.data?.unread ?? 0;
  // Opening the list counts as seeing it, as in the original app.
  useEffect(() => {
    if (unread > 0) {
      const id = window.setTimeout(() => read.mutate(), 1500);
      return () => window.clearTimeout(id);
    }
  }, [unread, read]);

  return (
    <div className="mx-auto max-w-3xl pb-10">
      <PageHeader
        title={t('activity.title')}
        subtitle={t('activity.subtitle')}
        onBack={onBack}
        backLabel={onBack ? t('common.back') : undefined}
        actions={unread > 0 ? <Button size="bar" variant="secondary" onClick={() => read.mutate()}>{t('activity.markRead')}</Button> : undefined}
      />
      <div className="px-4 md:px-8">
        <ActivityList onOpen={onOpen} />
      </div>
    </div>
  );
}
