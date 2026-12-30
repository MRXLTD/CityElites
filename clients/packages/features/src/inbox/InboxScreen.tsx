import { t } from '@collabhub/i18n';
import { Avatar, Banner, Card, EmptyState, FilterChips, PageHeader, RedCount, Skeleton, cx } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatWhen } from '../format';
import { useInbox } from './queries';

type Filter = 'all' | 'unread' | 'upcoming' | 'requests' | 'past';
const FILTERS: Filter[] = ['all', 'unread', 'upcoming', 'requests', 'past'];

type Conversation = NonNullable<ReturnType<typeof useInbox>['data']>[number];

/** Whatever somebody has written: only people (user decision 2026-12-30). What happened is behind the bell on Home, our own team under Settings → Support. */
export function InboxScreen({ onOpen }: { onOpen: (code: string) => void }) {
  const query = useInbox();
  const [filter, setFilter] = useState<Filter>('all');
  const all = query.data ?? [];
  const rows = all.filter((r) => filter === 'all' || (filter === 'unread' ? r.unread > 0 : r.group === filter));

  return (
    <div className="mx-auto max-w-6xl pb-8">
      <PageHeader
        eyebrow={t('inbox.caption')}
        title={t('inbox.title')}
        tabs={all.length ? <FilterChips label={t('inbox.filter')} value={filter} onValueChange={setFilter} options={FILTERS.map((f) => ({ value: f, label: t(`inbox.filters.${f}`) }))} /> : undefined}
      />
      <div className="flex flex-col gap-3 px-5 pt-4 md:px-8">
        {query.isPending ? <Skeleton className="h-24 rounded-lg" /> : null}
        {query.isError ? <Banner>{errorMessage(query.error)}</Banner> : null}
        {rows.length ? (
          <ul className="grid gap-3 lg:grid-cols-2 lg:gap-4">
            {rows.map((r) => (
              <li key={r.code} className="min-w-0">
                <ConversationCard row={r} onOpen={() => onOpen(r.code)} />
              </li>
            ))}
          </ul>
        ) : query.isSuccess ? (
          <Card padding="none">
            <EmptyState icon="chat" title={t(all.length ? 'inbox.noneHere' : 'inbox.emptyTitle')} body={t(all.length ? 'inbox.noneHereBody' : 'inbox.emptyBody')} />
          </Card>
        ) : null}
      </div>
    </div>
  );
}

/** The invitation's photo with the other side on it, then who, what it is about and what was written last. */
function ConversationCard({ row: r, onOpen }: { row: Conversation; onOpen: () => void }) {
  const last = r.last_message ?? t('inbox.noMessages');
  return (
    <button type="button" onClick={onOpen} className="tap flex w-full items-center gap-5 rounded-lg bg-surface p-3 pr-4 text-left ring-1 ring-border outline-focus transition-transform transition-base active:scale-98 focus-visible:outline-2">
      <span className="relative size-20 shrink-0">
        {r.image_url ? <img src={r.image_url} alt="" loading="lazy" className="size-full rounded-md object-cover" /> : <span className="block size-full rounded-md bg-surface-raised" />}
        <span className="absolute -bottom-1.5 -right-2.5 flex rounded-round bg-surface p-0.5">
          <Avatar size="chat" name={r.other.name} src={r.other.image_url ?? undefined} elite={r.other.elite} />
        </span>
      </span>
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
