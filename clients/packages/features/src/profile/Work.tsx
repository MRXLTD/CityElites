import { t } from '@collabhub/i18n';
import { Button, PhotoCard, useToast } from '@collabhub/ui';
import { useState } from 'react';
import { errorMessage } from '../errors';
import { formatDay } from '../format';
import { useMoreItems, type useProfile } from './queries';

type Item = NonNullable<ReturnType<typeof useProfile>['data']>['items'][number];

/** As many as show at first; the row after them fades out under Show more (user decision 2026-12-30). */
const FIRST = 6;

/** Past collaborations, or a brand's open invitations. */
export function Work({ username, title, items, pages, onOpen }: { username: string; title: string; items: Item[]; pages: number; onOpen?: (code: string) => void }) {
  const more = useMoreItems(username);
  const toast = useToast();
  const [open, setOpen] = useState(false);
  const all = [...items, ...(more.data ?? [])];
  const rest = all.slice(FIRST, FIRST + 3);
  const further = !open ? rest.length > 0 : pages > 1 && (more.hasNextPage || !more.data);
  const show = () => {
    // What has come already shows at once; from then on each tap brings the next page.
    if (!open && pages === 1) return setOpen(true);
    void more.fetchNextPage().then((r) => (r.error ? toast.show(errorMessage(r.error), 'error') : setOpen(true)));
  };
  const card = (it: Item) => (
    <PhotoCard
      key={`${it.id}-${it.date}`}
      shape="tall"
      src={it.cover_url}
      title={it.title}
      eyebrow={it.subtitle}
      facts={it.date ? [{ icon: 'calendar', text: formatDay(it.date, it.any_time) }] : []}
      onClick={onOpen ? () => onOpen(it.code) : undefined}
    />
  );
  const grid = 'grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4';
  return (
    <section className="flex flex-col gap-4">
      <h2 className="font-display text-2xl ch-head tracking-tight">{title}</h2>
      {all.length ? <div className={grid}>{(open ? all : all.slice(0, FIRST)).map(card)}</div> : <p className="text-sm text-fg-muted">{t('profile.empty')}</p>}
      {!open && rest.length ? (
        <div aria-hidden="true" inert className={`${grid} ch-peek md:-mb-1`}>
          {rest.map((it, i) => (
            <span key={`${it.id}-${it.date}`} className={i === 2 ? 'max-md:hidden' : undefined}>{card(it)}</span>
          ))}
        </div>
      ) : null}
      {further ? (
        <Button variant="secondary" className={open ? 'self-center' : 'relative -mt-10 self-center bg-bg'} disabled={more.isFetching} onClick={show}>
          {t('profile.showMore')}
        </Button>
      ) : null}
    </section>
  );
}
