import { Icon, Pill } from '@collabhub/ui';
import { isCreatorStatus, standingLine } from './format';

type Badge = { tier: string; label: string } | null | undefined;

/** The status crown: solid, in the accent for City Elite (user decision 2026-12-19). */
export function StatusCrown({ elite, size = 'sm', className }: { elite?: boolean; size?: 'sm' | 'md' | 'lg'; className?: string }) {
  return <Icon name="crown" size={size} fill="currentColor" className={`${elite ? 'text-accent' : ''} ${className ?? ''}`} />;
}

/**
 * A member's status beside their name, with the crown: every creator status
 * (City Elite in the accent, the rest on a muted white so they stand apart
 * from niche tags); brands only once they have earned a badge.
 */
export function StandingSeal({ badge, status }: { badge: Badge; status?: string | null }) {
  const creator = isCreatorStatus(status) ? status : isCreatorStatus(badge?.tier) ? badge?.tier : null;
  if (!badge && !creator) return null;
  const elite = creator === 'city_elite' || badge?.tier === 'gold';
  return (
    <Pill tone={elite ? 'accent' : 'muted'}>
      <Icon name="crown" size="sm" fill="currentColor" className="mr-1" />
      {standingLine(creator ?? badge?.tier, 10, creator)}
    </Pill>
  );
}
