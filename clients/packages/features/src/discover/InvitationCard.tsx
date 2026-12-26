import { t } from '@collabhub/i18n';
import { PhotoCard } from '@collabhub/ui';
import type { ReactNode } from 'react';
import { nextDay } from '../format';
import { rewardsLine } from '../rewards';
import type { Invitation } from './queries';

const WEEK = 7 * 86400_000;

/** Still to be had today, booked at once. */
export const isTonight = (inv: Invitation) => inv.slots.some((s) => s.tonight && s.remaining > 0 && new Date(s.starts_at).getTime() > Date.now());

/** One word on the photo: what matters most about it. */
function tagOf(inv: Invitation, fresh: boolean): string | undefined {
  if (inv.eligibility && !inv.eligibility.eligible) return t(inv.eligibility.may_request ? 'discover.byRequest' : 'discover.ineligible');
  if (isTonight(inv)) return t('discover.tonightTag');
  if (inv.early) return t('discover.earlyTag');
  if (inv.slots.some((s) => s.instant_book && s.remaining > 0)) return t('discover.instantTag');
  return fresh && inv.created_at && Date.now() - new Date(inv.created_at).getTime() < WEEK ? t('discover.newBadge') : undefined;
}

/** An invitation as a creator meets it: Discover, Home and what else they might like. */
export function InvitationCard({ inv, onOpen, fresh = false, footer, className }: { inv: Invitation; onOpen: () => void; fresh?: boolean; footer?: ReactNode; className?: string }) {
  const ineligible = inv.eligibility ? !inv.eligibility.eligible : false;
  const next = nextDay(inv.slots);
  return (
    <PhotoCard
      className={className}
      images={inv.images}
      src={inv.cover_url}
      muted={ineligible}
      tag={tagOf(inv, fresh)}
      tagTone={ineligible ? 'neutral' : 'accent'}
      photoLabel={(n) => t('discover.photoN', { n })}
      title={inv.title}
      meta={
        <>
          <span className="text-accent">{rewardsLine(inv.rewards)}</span>
          {next ? <span>{next}</span> : null}
        </>
      }
      eyebrow={inv.brand.name}
      footer={footer}
      onClick={onOpen}
    />
  );
}
