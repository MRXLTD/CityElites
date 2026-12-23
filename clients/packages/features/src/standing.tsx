import { t } from '@collabhub/i18n';
import { Icon, Pill } from '@collabhub/ui';

/** What a member has earned; none on the first level. `label` is the server's: brand levels can be renamed in admin. */
export type Badge = { tier: string; label: string; top?: boolean } | null | undefined;

/** City Elite, or whatever a brand's highest level is called: its crown is in the accent. */
export const isTop = (badge: Badge) => Boolean(badge && (badge.top ?? badge.tier === 'city_elite'));

/** The status crown: solid, in the accent for the highest status (user decision 2026-12-19). */
export function StatusCrown({ elite, size = 'sm', className }: { elite?: boolean; size?: 'sm' | 'md' | 'lg'; className?: string }) {
  return <Icon name="crown" size={size} fill="currentColor" className={`${elite ? 'text-accent' : ''} ${className ?? ''}`} />;
}

/**
 * A member's status beside their name, with the crown: the highest in the
 * accent, the rest on a muted white so they stand apart from niche tags.
 * Without a badge it shows only where the list gives every status (the Club).
 */
export function StandingSeal({ badge, status }: { badge: Badge; status?: string | null }) {
  if (!badge && status !== 'member') return null;
  return (
    <Pill tone={isTop(badge) ? 'accent' : 'muted'}>
      <Icon name="crown" size="sm" fill="currentColor" className="mr-1" />
      {badge?.label ?? t('tier.member')}
    </Pill>
  );
}
