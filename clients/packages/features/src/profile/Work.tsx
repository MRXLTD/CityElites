import { t } from '@collabhub/i18n';
import { PhotoCard, SwipeCards, useToast, useWide } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useMoreItems, type useProfile } from './queries';

export type WorkItem = NonNullable<ReturnType<typeof useProfile>['data']>['items'][number];

/** Past collaborations, or a brand's open invitations: two rows to swipe, like the collaborators below (user decision 2026-12-30). */
export function Work({ username, list, title, items, pages, onOpen }: { username: string; /** A brand has both. */ list?: 'items' | 'past'; title: string; items: WorkItem[]; pages: number; onOpen?: (item: WorkItem) => void }) {
  const more = useMoreItems(username, list);
  const toast = useToast();
  const wide = useWide();
  const all = [...items, ...(more.data ?? [])];
  // The next ones come while the last ones are being reached.
  const follow = (el: HTMLElement) => {
    if (pages <= 1 || more.isFetching || more.isError || (more.data && !more.hasNextPage)) return;
    if (el.scrollLeft + 2 * el.clientWidth >= el.scrollWidth) void more.fetchNextPage().then((r) => (r.error ? toast.show(errorMessage(r.error), 'error') : undefined));
  };
  return (
    <section className="flex min-w-0 flex-col gap-4">
      <h2 className="font-display text-2xl ch-head tracking-tight">{title}</h2>
      {all.length ? (
        // As many as fit side by side stand in one row.
        <SwipeCards two={all.length > (wide ? 4 : 2)} onScroll={follow}>
          {all.map((it) => (
            <li key={`${it.id}-${it.date}`} className="min-w-0 snap-start">
              <PhotoCard
                shape="large"
                src={it.cover_url}
                title={it.title}
                eyebrow={it.subtitle}
                facts={it.date ? [{ icon: 'calendar', text: formatDay(it.date, it.any_time) }] : []}
                onClick={onOpen ? () => onOpen(it) : undefined}
              />
            </li>
          ))}
        </SwipeCards>
      ) : <p className="text-sm text-fg-muted">{t('profile.empty')}</p>}
    </section>
  );
}
