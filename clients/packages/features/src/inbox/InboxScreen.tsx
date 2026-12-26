import { t } from '@collabhub/i18n';
import { Avatar, Banner, Card, EmptyState, ListRow, PageHeader, Pill, SegmentedControl, Skeleton } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { formatWhen } from '../format';
import { SupportAvatar } from '../support/SupportAvatar';
import { useInbox, useUnread } from './queries';
import { UpdatesTab } from './UpdatesTab';

export type InboxTab = 'messages' | 'updates';

/** Conversations (with our team too: user decision 2026-12-26), and what happened to your requests and bookings (user decision 2026-12-23: one place for both). */
export function InboxScreen({ tab, onTab, onOpen, onOpenUrl }: { tab: InboxTab; onTab: (tab: InboxTab) => void; onOpen: (code: string) => void; onOpenUrl: (url: string) => void }) {
  const unread = useUnread().data;
  return (
    <div className="mx-auto max-w-6xl pb-8">
      {/* The title follows the open tab (user decision 2026-12-23). */}
      <PageHeader
        eyebrow={t(`inbox.captions.${tab}`)}
        title={t(tab === 'updates' ? 'inbox.updates' : 'inbox.messages')}
        tabs={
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
        }
      />
      <div className="flex flex-col gap-5 px-5 pt-2 md:px-8">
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
                key={r.code}
                title={r.other.name}
                subtitle={r.title}
                detail={r.last_message ?? t('inbox.noMessages')}
                leading={r.kind === 'support' ? <SupportAvatar /> : <Avatar name={r.other.name} src={r.other.image_url ?? undefined} elite={r.other.elite} />}
                tag={r.kind === 'support' && r.status === 'closed' ? <Pill state="neutral">{t('support.closed')}</Pill> : r.last_at ? <span className="text-xs text-fg-muted">{formatWhen(r.last_at)}</span> : null}
                trailing={
                  r.unread > 0 ? (
                    // Phones show the number alone, so the name keeps its room.
                    <Pill tone="accent">
                      <span aria-hidden="true" className="md:hidden">{r.unread}</span>
                      <span className="max-md:sr-only">{t('inbox.unread', { count: r.unread })}</span>
                    </Pill>
                  ) : null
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
