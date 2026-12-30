import { t } from '@collabhub/i18n';
import { InvitationCard } from './InvitationCard';
import { useSimilar } from './queries';

/** Up to three others, where this one leads nowhere: declined, expired, full or by the brand's invitation alone (user decisions 2026-12-25 and 30). */
export function Similar({ code, onOpen }: { code: string; onOpen: (code: string) => void }) {
  const others = useSimilar(code).data ?? [];
  if (!others.length) return null;
  return (
    <section aria-labelledby="similar" className="flex flex-col gap-4">
      <h2 id="similar" className="font-display text-xl ch-head tracking-tight">
        {t('invitation.similar')}
      </h2>
      <div className="tap -mx-5 flex snap-x snap-mandatory scroll-px-5 gap-3 overflow-x-auto px-5 pb-2 md:mx-0 md:grid md:grid-cols-3 md:overflow-visible md:px-0">
        {others.map((inv) => (
          <InvitationCard key={inv.id} inv={inv} className="w-52 shrink-0 snap-start md:w-auto" onOpen={() => onOpen(inv.code)} />
        ))}
      </div>
    </section>
  );
}
