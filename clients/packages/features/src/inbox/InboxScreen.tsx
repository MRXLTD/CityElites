import { t } from '@collabhub/i18n';
import { Banner, Card, EmptyState, PageHeader, PhotoPair, RedCount, SegmentedControl, cx, SkeletonConversations, TabPager } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { eventLabel, formatWhen } from '../format';
import { useMe } from '../session';
import { useInbox } from './queries';

type Filter = 'all' | 'unread' | 'upcoming' | 'requests';
const FILTERS: Filter[] = ['all', 'unread', 'upcoming', 'requests'];

type Conversation = NonNullable<ReturnType<typeof useInbox>['data']>[number];

/** Every request and booking has its conversation, from the start (user decision 2026-12-31): only people (user decision 2026-12-30). What happened is behind the bell on Home, our own team under Settings → Support. */
export function InboxScreen({ onOpen }: { onOpen: (code: string) => void }) {
  const query = useInbox();
  const brand = useMe().data?.account_type === 'brand';
  const [filter, setFilter] = useState<Filter>('all');
  // What is over leaves a week after the last thing in it (user decisions 2026-12-30 and 31); its booking still opens it.
  const all = (query.data ?? []).filter((r) => r.group !== 'past' || r.unread > 0 || r.recent);
  const rowsOf = (f: Filter) => all.filter((r) => f === 'all' || (f === 'unread' ? r.unread > 0 : r.group === f));

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader
        eyebrow={t('inbox.caption')}
        title={t('inbox.title')}
        tabs={<SegmentedControl block label={t('inbox.filter')} value={filter} onValueChange={setFilter} options={FILTERS.map((f) => ({ value: f, label: t(`inbox.filters.${f}`) }))} />}
      />
      <TabPager tabs={FILTERS} value={filter} onValueChange={setFilter}>
        {(open) => {
          const rows = rowsOf(open);
          return (
      <div className="flex flex-col gap-3 px-5 pt-4 pb-1 md:px-8">
        {query.isPending ? <SkeletonConversations /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {rows.length ? (
          // One list on one surface (user decision 2026-12-30).
          <Card tone="list" padding="none">
            <ul className="divide-y divide-border">
              {rows.map((r) => (
                <li key={r.code} className="min-w-0">
                  <ConversationRow row={r} brand={brand} onOpen={() => onOpen(r.code)} />
                </li>
              ))}
            </ul>
          </Card>
        ) : query.isSuccess ? (
          <EmptyState icon="chat" title={t(all.length ? 'inbox.noneHere' : 'inbox.emptyTitle')} body={t(all.length ? 'inbox.noneHereBody' : 'inbox.emptyBody')} />
        ) : null}
      </div>
          );
        }}
      </TabPager>
    </div>
  );
}

/** A brand sees the creator with the invitation's photo at the corner, a creator the invitation with the brand's (user decision 2026-12-30); then who, what it is about and what was written last. */
function ConversationRow({ row: r, brand, onOpen }: { row: Conversation; brand: boolean; onOpen: () => void }) {
  const last = r.last_message ?? (r.last_event === 'invited' ? t('inbox.invitationSent') : r.last_event ? eventLabel(r.last_event) : t('inbox.noMessages'));
  const them = { name: r.other.name, src: r.other.image_url, elite: r.other.elite };
  const about = { name: r.title, src: r.image_url };
  return (
    <button type="button" onClick={onOpen} className="tap flex w-full items-center gap-5 p-3 pr-4 text-left outline-focus -outline-offset-2 transition-colors transition-base hover:bg-surface-raised focus-visible:outline-2">
      <PhotoPair large={brand ? them : about} small={brand ? about : them} />
      <span className="flex min-w-0 flex-1 flex-col gap-0.5">
        <span className="flex items-baseline gap-3">
          <span className="min-w-0 flex-1 truncate font-display text-base text-fg">{r.other.name}</span>
          {r.last_at ? <span className="shrink-0 text-xs text-fg-muted">{formatWhen(r.last_at)}</span> : null}
        </span>
        <span className="truncate text-sm text-fg-muted">{r.title}</span>
        <span className="flex h-5 items-center gap-3">
          <span className={cx('min-w-0 flex-1 truncate text-sm', r.unread ? 'font-medium text-fg' : 'text-fg-muted')}>{r.last_mine ? t('inbox.you', { message: last }) : last}</span>
          <RedCount count={r.unread} label={t('inbox.unread', { count: r.unread })} />
        </span>
      </span>
    </button>
  );
}
