import { t } from '@collabhub/i18n';
import { Avatar, Banner, Button, Card, EmptyState, ListRow, PageHeader, Pill, Skeleton } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useSupportTickets } from './queries';

/**
 * Me → Support (user decision 2026-12-18): the member's requests, each a
 * conversation with the team. "New request" sits at the top once there is a
 * history, in the middle of the screen when there is none.
 */
export function SupportScreen({ onBack, onNew, onOpen }: { onBack: () => void; onNew: () => void; onOpen: (code: string) => void }) {
  const query = useSupportTickets();
  const rows = query.data ?? [];

  return (
    <div className="mx-auto flex max-w-6xl flex-col pb-10">
      <PageHeader title={t('support.title')} onBack={onBack} backLabel={t('nav.settings')} />
      <div className="flex flex-1 flex-col gap-5 px-4 md:px-8">
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {rows.length > 0 ? (
          <>
            <Button size="lg" onClick={onNew}>{t('support.new')}</Button>
            <Card tone="list" padding="none">
              {rows.map((r) => (
                // Laid out like an Inbox row, the app's icon as the team's photo (user decision 2026-12-19).
                <ListRow
                  key={r.code}
                  title={t('support.team')}
                  subtitle={r.subject}
                  detail={r.last_message ? `${r.last_from_support ? '' : `${t('support.you')}: `}${r.last_message}` : undefined}
                  leading={<Avatar name={t('support.team')} src="/icon-192.png" />}
                  tag={<span className="text-xs text-fg-muted">{formatDay(r.last_at)}</span>}
                  trailing={
                    <>
                      {r.unread > 0 ? <Pill tone="accent">{t('support.unread', { count: r.unread })}</Pill> : null}
                      {!r.open ? <Pill>{t('support.closed')}</Pill> : null}
                    </>
                  }
                  onClick={() => onOpen(r.code)}
                />
              ))}
            </Card>
          </>
        ) : null}
        {query.isSuccess && rows.length === 0 ? (
          <div className="flex flex-col items-center justify-center py-16 md:py-28">
            <EmptyState
              icon="chat"
              title={t('support.emptyTitle')}
              body={t('support.emptyBody')}
              action={<Button className="mt-3" size="lg" onClick={onNew}>{t('support.new')}</Button>}
            />
          </div>
        ) : null}
      </div>
    </div>
  );
}
