import { t } from '@collabhub/i18n';
import { SwipeCards } from '@collabhub/ui';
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
      <SwipeCards>
        {others.map((inv) => (
          <li key={inv.id} className="min-w-0 snap-start"><InvitationCard shape="swipe" inv={inv} onOpen={() => onOpen(inv.code)} /></li>
        ))}
      </SwipeCards>
    </section>
  );
}
