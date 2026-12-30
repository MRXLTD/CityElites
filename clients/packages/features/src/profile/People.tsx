import { t } from '@collabhub/i18n';
import { PortraitCard, useToast } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { audienceLine, shortCount } from '../format';
import { useCollaborators, type Collaborators } from './queries';

/** Whom a member has worked with, as the Club shows creators: a brand's creators, a creator's brands, in one row to swipe (user decisions 2026-12-26 and 30). */
export function People({ username, first, onOpen }: { username: string; first: Collaborators; onOpen: (username: string) => void }) {
  const more = useCollaborators(username);
  const toast = useToast();
  const people = [...first.people, ...(more.data ?? [])];
  // The next ones come while the last ones are being reached.
  const follow = (el: HTMLElement) => {
    if (people.length >= first.total || more.isFetching || more.isError || (more.data && !more.hasNextPage)) return;
    if (el.scrollLeft + 2 * el.clientWidth >= el.scrollWidth) void more.fetchNextPage().then((r) => (r.error ? toast.show(errorMessage(r.error), 'error') : undefined));
  };
  return (
    <section className="flex min-w-0 flex-col gap-4">
      <h2 className="font-display text-2xl ch-head tracking-tight">{t('profile.collaborators')}</h2>
      <ul onScroll={(e) => follow(e.currentTarget)} className="tap no-scrollbar -mx-5 flex snap-x scroll-px-5 gap-3 overflow-x-auto overscroll-x-contain px-5 md:-mx-8 md:scroll-px-8 md:gap-4 md:px-8">
        {people.map((m) => (
          <li key={m.username} className="w-40 shrink-0 snap-start md:w-56">
            <PortraitCard
              name={m.name}
              src={m.image_url}
              status={m.status}
              rating={m.rating?.toString()}
              elite={m.elite}
              detail={
                m.audience === null ? m.city : (
                  <>
                    {m.city ? `${m.city} · ` : null}
                    <span aria-hidden="true">{shortCount(m.audience)}</span>
                    <span className="sr-only">{audienceLine(m.audience)}</span>
                  </>
                )
              }
              onClick={() => onOpen(m.username)}
            />
          </li>
        ))}
      </ul>
    </section>
  );
}
