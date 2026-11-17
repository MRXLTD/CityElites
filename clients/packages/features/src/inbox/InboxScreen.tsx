import { t } from '@collabhub/i18n';
import { Avatar, Banner, Card, EmptyState, ListRow, PageHeader, Pill, Skeleton } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useInbox } from './queries';

export function InboxScreen({ onOpen }: { onOpen: (collaborationId: number) => void }) {
  const query = useInbox();
  const rows = query.data ?? [];

  return (
    <div className="mx-auto max-w-3xl pb-8">
      <PageHeader title={t('inbox.title')} />
      <div className="mt-5 px-5">
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {rows.length > 0 ? (
          <Card padding="none" className="divide-y divide-border">
            {rows.map((r) => (
              <ListRow
                key={r.collaboration_id}
                title={r.other.name}
                subtitle={`${r.title} · ${r.last_message ?? t('inbox.noMessages')}`}
                leading={<Avatar name={r.other.name} src={r.other.image_url ?? undefined} />}
                trailing={
                  <>
                    {r.unread > 0 ? <Pill tone="accent">{t('inbox.unread', { count: r.unread })}</Pill> : null}
                    <span className="text-xs text-fg-muted">{r.last_at ? formatDay(r.last_at) : ''}</span>
                  </>
                }
                onClick={() => onOpen(r.collaboration_id)}
              />
            ))}
          </Card>
        ) : null}
        {query.isSuccess && rows.length === 0 ? (
          <Card padding="none">
            <EmptyState icon="chat" title={t('inbox.emptyTitle')} body={t('inbox.emptyBody')} />
          </Card>
        ) : null}
      </div>
    </div>
  );
}
