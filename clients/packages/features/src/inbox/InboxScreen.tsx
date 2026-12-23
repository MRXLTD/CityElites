import { t } from '@collabhub/i18n';
import { Avatar, Banner, Card, EmptyState, ListRow, PageHeader, Pill, SegmentedControl, Skeleton } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useInbox, useUnread } from './queries';
import { UpdatesTab } from './UpdatesTab';

export type InboxTab = 'messages' | 'updates';

/** Conversations, and what happened to your requests and bookings (user decision 2026-12-23: one place for both). */
export function InboxScreen({ tab, onTab, onOpen, onOpenUrl }: { tab: InboxTab; onTab: (tab: InboxTab) => void; onOpen: (code: string) => void; onOpenUrl: (url: string) => void }) {
  const unread = useUnread().data;
  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* The title follows the open tab (user decision 2026-12-23). */}
      <PageHeader title={t(tab === 'updates' ? 'inbox.updates' : 'inbox.messages')} />
      <div className="flex flex-col gap-5 px-4 md:px-8">
        <SegmentedControl
          block
          label={t('inbox.title')}
          value={tab}
          onValueChange={onTab}
          options={[
            { value: 'messages', label: t('inbox.messages'), count: unread?.messages, countLabel: t('inbox.unread', { count: unread?.messages ?? 0 }) },
            { value: 'updates', label: t('inbox.updates'), count: unread?.updates, countLabel: t('inbox.unread', { count: unread?.updates ?? 0 }) },
          ]}
        />
        {tab === 'updates' ? <UpdatesTab onOpen={onOpenUrl} /> : <Conversations onOpen={onOpen} />}
      </div>
    </div>
  );
}

function Conversations({ onOpen }: { onOpen: (code: string) => void }) {
  const query = useInbox();
  const rows = query.data ?? [];

  return (
    <>
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {rows.length > 0 ? (
          <Card tone="list" padding="none">
            {rows.map((r) => (
              <ListRow
                key={r.collaboration_id}
                title={r.other.name}
                subtitle={`${r.title} · ${r.last_message ?? t('inbox.noMessages')}`}
                leading={<Avatar name={r.other.name} src={r.other.image_url ?? undefined} elite={r.other.elite} />}
                trailing={
                  <>
                    {r.unread > 0 ? <Pill tone="accent">{t('inbox.unread', { count: r.unread })}</Pill> : null}
                    <span className="text-xs text-fg-muted">{r.last_at ? formatDay(r.last_at) : ''}</span>
                  </>
                }
                onClick={() => onOpen(r.code)}
              />
            ))}
          </Card>
        ) : null}
        {query.isSuccess && rows.length === 0 ? (
          <Card padding="none">
            <EmptyState icon="chat" title={t('inbox.emptyTitle')} body={t('inbox.emptyBody')} />
          </Card>
        ) : null}
    </>
  );
}
