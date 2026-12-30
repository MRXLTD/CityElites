import { t } from '@collabhub/i18n';
import { Icon, Pill } from '@collabhub/ui';

/** What a member has earned; none on the first level. `label` is the server's: brand levels can be renamed in admin. */
export type Badge = { tier: string; label: string; top?: boolean } | null | undefined;

/** City Elite, or whatever a brand's highest level is called: the only one with the crown, the logo's own (user decision 2026-12-23). */
export const isTop = (badge: Badge) => Boolean(badge && (badge.top ?? badge.tier === 'city_elite'));

/**
 * A member's status beside their name: the highest in our own lime with the
 * crown, the rest as a word on a muted white so they stand apart from niche
 * tags. Without a badge it shows only where the list gives every status (the Club).
 */
export function StandingSeal({ badge, status }: { badge: Badge; status?: string | null }) {
  if (!badge && status !== 'member') return null;
  return (
    <Pill tone={isTop(badge) ? 'eliteQuiet' : 'muted'}>
      {isTop(badge) ? <Icon name="logo" size="sm" className="mr-1 text-brand" /> : null}
      {badge?.label ?? t('tier.member')}
    </Pill>
  );
}
