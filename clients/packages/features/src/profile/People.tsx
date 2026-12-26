import { t } from '@collabhub/i18n';
import { Button, PortraitCard, useToast } from '@collabhub/ui';
import { errorMessage } from '../errors';
import { audienceLine, shortCount } from '../format';
import { useCollaborators, type Collaborators } from './queries';

/** Whom a member has worked with, as the Club shows creators: a brand's creators, a creator's brands (user decisions 2026-12-26). */
export function People({ username, first, onOpen }: { username: string; first: Collaborators; onOpen: (username: string) => void }) {
  const more = useCollaborators(username);
  const toast = useToast();
  const people = [...first.people, ...(more.data ?? [])];
  return (
    <section className="flex flex-col gap-4">
      <h2 className="font-display text-2xl ch-head tracking-tight">{t('profile.collaborators')}</h2>
      <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4 lg:grid-cols-4">
        {people.map((m) => (
          <li key={m.username}>
            <PortraitCard
              name={m.name}
              src={m.image_url}
              status={m.status}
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
      {people.length < first.total && (more.hasNextPage || !more.data) ? (
        <Button variant="secondary" className="self-center" disabled={more.isFetching} onClick={() => void more.fetchNextPage().then((r) => (r.error ? toast.show(errorMessage(r.error), 'error') : undefined))}>
          {t('profile.showMore')}
        </Button>
      ) : null}
    </section>
  );
}
