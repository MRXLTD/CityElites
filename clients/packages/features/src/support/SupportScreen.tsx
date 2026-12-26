import { t } from '@collabhub/i18n';
import { Avatar, Banner, BarButton, Card, EmptyState, ListRow, PageHeader, Pill, Skeleton } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useSupportTickets } from './queries';
import { useSupportName } from './name';

/**
 * Me → Member support (user decision 2026-12-18): the member's requests, each
 * a conversation with the team. A new one starts from the round button in the
 * bar (user decision 2026-12-24).
 */
export function SupportScreen({ onBack, onNew, onOpen }: { onBack: () => void; onNew: () => void; onOpen: (code: string) => void }) {
  const supportName = useSupportName();
  const query = useSupportTickets();
  const rows = query.data ?? [];

  return (
    <div className="mx-auto flex max-w-6xl flex-col pb-10">
      <PageHeader eyebrow={t('support.eyebrow')} title={supportName} onBack={onBack} backLabel={t('nav.settings')} actions={<BarButton accent icon="plus" label={t('support.new')} onClick={onNew} />} />
      <div className="flex flex-1 flex-col gap-5 px-5 md:px-8">
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {rows.length > 0 ? (
          <Card tone="list" padding="none">
              {rows.map((r) => (
                // Laid out like an Inbox row, the app's icon as the team's photo (user decision 2026-12-19).
                <ListRow
                  key={r.code}
                  title={supportName}
                  subtitle={r.subject}
                  detail={r.last_message ? `${r.last_from_support ? '' : `${t('support.you')}: `}${r.last_message}` : undefined}
                  leading={<Avatar name={supportName} src="/icon-192.png" />}
                  tag={<span className="text-xs text-fg-muted">{formatDay(r.last_at)}</span>}
                  trailing={
                    <>
                      {r.unread > 0 ? <Pill tone="accent">{t('support.unread', { count: r.unread })}</Pill> : null}
                      {!r.open ? <Pill tone="status">{t('support.closed')}</Pill> : null}
                    </>
                  }
                  onClick={() => onOpen(r.code)}
                />
              ))}
            </Card>
        ) : null}
        {query.isSuccess && rows.length === 0 ? (
          <div className="flex flex-col items-center justify-center py-16 md:py-28">
            <EmptyState icon="chat" title={t('support.emptyTitle')} body={t('support.emptyBody')} />
          </div>
        ) : null}
      </div>
    </div>
  );
}
