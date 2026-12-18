import { cx } from '../cx';

export type Tier = 'member' | 'insider' | 'club' | 'city_elite';

export interface TierBadgeProps {
  tier: Tier;
  /** Visible text, supplied by the caller so it can be translated. */
  label: string;
  /** Use `card` when the badge sits on the member card. */
  surface?: 'ground' | 'card';
  className?: string;
}

export function TierBadge({ tier, label, surface = 'ground', className }: TierBadgeProps) {
  return (
    <span
      data-tier={tier}
      className={cx(
        'inline-flex items-center gap-1.5 rounded-control px-3 py-1 text-xs font-bold',
        surface === 'card' ? 'bg-on-member-card text-member-card-edge' : 'bg-accent-soft text-accent',
        className,
      )}
    >
      <span aria-hidden="true" className="size-1.5 rounded-round bg-current" />
      {label}
    </span>
  );
}
